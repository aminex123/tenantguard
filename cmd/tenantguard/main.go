package main

import (
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"

	"github.com/aminex123/tenantguard/engine"
	"github.com/aminex123/tenantguard/internal/server"
)

func main() { os.Exit(run(os.Args[1:])) }

func fail(msg string) int { fmt.Fprintln(os.Stderr, msg); return 2 }

func read(path string, limit int) ([]byte, error) {
	f, err := os.Open(path)
	if err != nil {
		return nil, err
	}
	defer f.Close()
	b, err := io.ReadAll(io.LimitReader(f, int64(limit)+1))
	if len(b) > limit {
		return nil, errors.New("file too large")
	}
	return b, err
}

func run(args []string) int {
	if len(args) == 0 {
		return fail("see tenantguard help")
	}
	cmd := args[0]
	if len(args) == 1 {
		switch cmd {
		case "version", "--version":
			fmt.Println("v0.1.1-rc.1")
			return 0
		case "help", "--help", "-h":
			fmt.Println("tenantguard version | help | serve --config FILE | validate --config FILE | check --config FILE --input FILE")
			return 0
		}
	}
	if cmd != "serve" && cmd != "validate" && cmd != "check" {
		return fail("invalid command")
	}
	fs := flag.NewFlagSet(cmd, flag.ContinueOnError)
	fs.SetOutput(io.Discard)
	config := fs.String("config", "", "JSON policy")
	var input string
	if cmd == "check" {
		fs.StringVar(&input, "input", "", "JSON decision request")
	}
	if fs.Parse(args[1:]) != nil || fs.NArg() != 0 || *config == "" {
		return fail("invalid options; see tenantguard help")
	}
	b, err := read(*config, engine.MaxPolicy)
	if err != nil {
		return fail("cannot read configuration")
	}
	e, err := engine.Compile(b)
	if err != nil {
		return fail("invalid policy")
	}
	switch cmd {
	case "validate":
		fmt.Println(`{"valid":true}`)
		return 0
	case "check":
		b, err = read(input, engine.MaxRequest)
		if err != nil {
			return fail("cannot read input")
		}
		r, err := engine.ParseRequest(b)
		if err != nil {
			return fail("invalid request")
		}
		d := e.Check(r)
		if json.NewEncoder(os.Stdout).Encode(d) != nil {
			return 2
		}
		if !d.Allowed {
			return 1
		}
		return 0
	default:
		return serve(e)
	}
}

func serve(e engine.Engine) int {
	token := os.Getenv("TENANTGUARD_TOKEN")
	if file := os.Getenv("TENANTGUARD_TOKEN_FILE"); file != "" {
		b, err := read(file, 130)
		if err != nil || token != "" {
			return fail("invalid token configuration")
		}
		token = strings.TrimRight(string(b), "\r\n")
	}
	addr := os.Getenv("TENANTGUARD_ADDR")
	if addr == "" {
		addr = "127.0.0.1:8787"
	}
	srv, err := server.New(addr, token, e, slog.New(slog.NewJSONHandler(os.Stderr, nil)))
	if err != nil {
		return fail("invalid service configuration")
	}
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	done := make(chan error, 1)
	go func() { done <- srv.ListenAndServe() }()
	select {
	case <-done:
		return fail("listener failed")
	case <-ctx.Done():
		limit, cancel := context.WithTimeout(context.Background(), 6*time.Second)
		defer cancel()
		if srv.Shutdown(limit) != nil || !errors.Is(<-done, http.ErrServerClosed) {
			return fail("shutdown failed")
		}
		return 0
	}
}
