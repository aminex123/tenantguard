package server

import (
	"bytes"
	"io"
	"log/slog"
	"net/http/httptest"
	"os"
	"strings"
	"testing"

	"github.com/aminex123/tenantguard/engine"
)

type broken struct{}

func (broken) Check(engine.Request) engine.Decision { panic("sensitive") }

func setup(t testing.TB) (handler, string, string, *bytes.Buffer) {
	b, err := os.ReadFile("../../examples/policies/policy.json")
	if err != nil {
		t.Fatal(err)
	}
	e, err := engine.Compile(b)
	if err != nil {
		t.Fatal(err)
	}
	token := strings.Repeat("x", 32)
	logs := new(bytes.Buffer)
	s, err := New("", token, e, slog.New(slog.NewJSONHandler(logs, nil)))
	if err != nil {
		t.Fatal(err)
	}
	b, err = os.ReadFile("../../examples/requests/allow.json")
	if err != nil {
		t.Fatal(err)
	}
	return s.Handler.(handler), "Bearer " + token, string(b), logs
}

func call(h handler, m, path, auth, body string) *httptest.ResponseRecorder {
	r := httptest.NewRequest(m, path, strings.NewReader(body))
	if auth != "" {
		r.Header.Set("Authorization", auth)
	}
	r.Header.Set("Content-Type", "application/json")
	w := httptest.NewRecorder()
	h.ServeHTTP(w, r)
	return w
}

func TestHTTP(t *testing.T) {
	h, a, b, logs := setup(t)
	for _, c := range []struct {
		auth, body string
		code       int
		want       string
	}{
		{a, b, 200, `"allowed":true`},
		{a, strings.Replace(b, "100", "200", 1), 200, `"allowed":false`},
		{"", b, 401, "unauthorized"},
		{"Bearer wrong", b, 401, "unauthorized"},
		{a, "{", 400, "invalid_request"},
		{a, "{}", 400, "invalid_request"},
		{a, b + b, 400, "invalid_request"},
		{a, strings.Repeat(" ", 4097), 413, "too_large"},
		{a, strings.Replace(b, "{", `{"trusted":true,`, 1), 400, "invalid_request"},
		{a, strings.Replace(b, "{", `{"tenant_id":"a",`, 1), 400, "invalid_request"},
		{a, strings.Replace(b, "tenant_id", "Tenant_id", 1), 400, "invalid_request"},
	} {
		w := call(h, "POST", "/v1/check", c.auth, c.body)
		if w.Code != c.code || !strings.Contains(w.Body.String(), c.want) {
			t.Error(w.Code, w.Body)
		}
	}
	for path, code := range map[string]int{"/healthz": 200, "/readyz": 200, "/v1/check": 405, "/": 404} {
		if call(h, "GET", path, "", "").Code != code {
			t.Error(path)
		}
	}
	if strings.Contains(logs.String(), "org_") || strings.Contains(logs.String(), "xxxxxxxx") {
		t.Fatal("log leak")
	}
	h.engine = broken{}
	w := call(h, "POST", "/v1/check", a, b)
	if w.Code != 500 || strings.Contains(w.Body.String(), "sensitive") {
		t.Fatal(w.Body)
	}
}

func BenchmarkHTTP(b *testing.B) {
	h, a, body, _ := setup(b)
	h.audit = slog.New(slog.NewJSONHandler(io.Discard, nil))
	for b.Loop() {
		call(h, "POST", "/v1/check", a, body)
	}
}

func TestWireFormat(t *testing.T) {
	h, auth, body, _ := setup(t)
	w := call(h, "POST", "/v1/check", auth, body)
	const expected = `{"allowed":true,"reason":"tenant_match","policy":"invoice_isolation"}` + "\n"
	if w.Body.String() != expected || w.Header().Get("Content-Type") != "application/json" {
		t.Fatal("v1 client compatibility changed")
	}
}

func TestHeaders(t *testing.T) {
	h, auth, body, _ := setup(t)
	for _, tc := range []struct {
		media     string
		duplicate bool
		status    int
	}{
		{"text/plain", false, 415},
		{"application/json", true, 401},
	} {
		r := httptest.NewRequest("POST", "/v1/check", strings.NewReader(body))
		r.Header.Set("Authorization", auth)
		if tc.duplicate {
			r.Header.Add("Authorization", auth)
		}
		r.Header.Set("Content-Type", tc.media)
		w := httptest.NewRecorder()
		h.ServeHTTP(w, r)
		if w.Code != tc.status {
			t.Error(w.Code)
		}
	}
}
