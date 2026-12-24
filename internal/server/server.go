// Package server implements the local v1 decision protocol.
package server

import (
	"crypto/sha256"
	"crypto/subtle"
	"encoding/json"
	"errors"
	"io"
	"log"
	"log/slog"
	"net/http"
	"regexp"
	"time"

	"github.com/aminex123/tenantguard/engine"
)

type checker interface {
	Check(engine.Request) engine.Decision
}

func New(addr, token string, e engine.Engine, audit *slog.Logger) (*http.Server, error) {
	if !regexp.MustCompile("^[a-zA-Z0-9_-]{32,128}$").MatchString(token) {
		return nil, errors.New("invalid service token")
	}
	return &http.Server{
		Addr:              addr,
		Handler:           handler{sha256.Sum256([]byte("Bearer " + token)), e, audit},
		ReadHeaderTimeout: 2 * time.Second,
		ReadTimeout:       4 * time.Second,
		WriteTimeout:      5 * time.Second,
		IdleTimeout:       30 * time.Second,
		MaxHeaderBytes:    8192,
		// Avoid net/http diagnostics containing untrusted wire data.
		ErrorLog: log.New(io.Discard, "", 0),
	}, nil
}

type handler struct {
	auth   [32]byte
	engine checker
	audit  *slog.Logger
}

func (h handler) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("Cache-Control", "no-store")
	fail := func(code int, msg string) {
		w.WriteHeader(code)
		_ = json.NewEncoder(w).Encode(map[string]string{"error": msg})
	}
	defer func() {
		if recover() != nil {
			fail(500, "internal_error")
		}
	}()
	method := "GET"
	switch r.URL.Path {
	case "/healthz", "/readyz":
	case "/v1/check":
		method = "POST"
	default:
		fail(404, "not_found")
		return
	}
	if r.Method != method {
		w.Header().Set("Allow", method)
		fail(405, "wrong_method")
		return
	}
	if method == "GET" {
		_, _ = io.WriteString(w, "{\"ok\":true}\n")
		return
	}
	sum := sha256.Sum256([]byte(r.Header.Get("Authorization")))
	if len(r.Header.Values("Authorization")) != 1 || subtle.ConstantTimeCompare(sum[:], h.auth[:]) != 1 {
		w.Header().Set("WWW-Authenticate", "Bearer")
		fail(401, "unauthorized")
		return
	}
	if r.Header.Get("Content-Type") != "application/json" || len(r.Header.Values("Content-Type")) != 1 || r.Header.Get("Content-Encoding") != "" {
		fail(415, "unsupported_media")
		return
	}
	b, err := io.ReadAll(http.MaxBytesReader(w, r.Body, engine.MaxRequest))
	var large *http.MaxBytesError
	if errors.As(err, &large) {
		fail(413, "too_large")
		return
	}
	req, parseErr := engine.ParseRequest(b)
	if err != nil || parseErr != nil {
		fail(400, "invalid_request")
		return
	}
	start := time.Now()
	d := h.engine.Check(req)
	h.audit.Info("decision", "allowed", d.Allowed, "reason", d.Reason, "policy", d.Policy, "duration_ns", time.Since(start).Nanoseconds())
	_ = json.NewEncoder(w).Encode(d)
}
