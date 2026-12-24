package engine

import (
	"fmt"
	"os"
	"strings"
	"sync"
	"testing"
)

func fixture(t testing.TB) Engine {
	t.Helper()
	b, err := os.ReadFile("../examples/policies/policy.json")
	if err != nil {
		t.Fatal(err)
	}
	e, err := Compile(b)
	if err != nil {
		t.Fatal(err)
	}
	return e
}

func TestCheck(t *testing.T) {
	e := fixture(t)
	for _, c := range []struct{ tenant, owner, resource, action, reason string }{
		{"A", "A", "invoice", "read", "tenant_match"},
		{"01", "1", "invoice", "read", "tenant_mismatch"},
		{"A", "a", "invoice", "update", "tenant_mismatch"},
		{"", "B", "invoice", "read", "missing_tenant"},
		{"A", "", "invoice", "read", "missing_owner"},
		{" ", " ", "invoice", "read", "invalid_context"},
		{"A", "A", "project", "read", "no_policy"},
		{"A", "A", "document", "export", "no_policy"},
		{"A", "A", "invoice", "share", "unsupported_action"},
	} {
		d := e.Check(Request{c.tenant, Resource{c.resource, c.owner}, c.action})
		if d.Reason != c.reason || d.Allowed != (c.reason == "tenant_match") {
			t.Error(c, d)
		}
	}
	if (Engine{}).Check(Request{"A", Resource{"invoice", "A"}, "read"}).Allowed {
		t.Fatal("empty engine")
	}
}

func TestConcurrent(t *testing.T) {
	e := fixture(t)
	var wg sync.WaitGroup
	for i := range 1000 {
		wg.Go(func() {
			id := fmt.Sprint(i % 2)
			if e.Check(Request{id, Resource{"invoice", "0"}, "read"}).Allowed != (id == "0") {
				t.Error(i)
			}
		})
	}
	wg.Wait()
}

const ruleJSON = `{"name":"a","resource":"invoice","actions":["read"],"require_tenant_match":true}`

func config(r string) string { return `{"version":1,"policies":[` + r + `]}` }

func TestInvalid(t *testing.T) {
	valid := config(ruleJSON)
	if _, err := Compile([]byte(valid)); err != nil {
		t.Fatal(err)
	}
	for _, pair := range [][2]string{
		{"true", "false"},
		{"true", "null"},
		{"invoice", "Bad"},
		{"read", "share"},
		{`"read"`, `"read","read"`},
		{"1", "2"},
		{"version", "Version"},
		{`"version":1`, `"version":1,"versi\u006fn":1`},
		{"name", "unknown"},
		{ruleJSON, ""},
		{ruleJSON, "{}"},
		{ruleJSON, ruleJSON + "," + strings.Replace(ruleJSON, "read", "create", 1)},
		{ruleJSON, ruleJSON + "," + strings.Replace(ruleJSON, `"a"`, `"b"`, 1)},
	} {
		if _, err := Compile([]byte(strings.Replace(valid, pair[0], pair[1], 1))); err == nil {
			t.Error(pair)
		}
	}
}

func FuzzPolicy(f *testing.F) {
	f.Add([]byte(config(ruleJSON)))
	f.Fuzz(func(t *testing.T, b []byte) {
		e, _ := Compile(b)
		if e.Check(Request{"a", Resource{"invoice", "b"}, "read"}).Allowed {
			t.Fatal("mismatch")
		}
	})
}

func FuzzRequest(f *testing.F) {
	f.Add([]byte(`{"tenant_id":"A","resource":{"type":"invoice","tenant_id":"B"},"action":"read"}`))
	f.Fuzz(func(t *testing.T, b []byte) {
		r, err := ParseRequest(b)
		if err == nil && (r.Tenant == "" || r.Resource.Tenant == "") {
			t.Fatal("missing context")
		}
	})
}

func BenchmarkCheck(b *testing.B) {
	e := fixture(b)
	r := Request{"A", Resource{"invoice", "A"}, "read"}
	for label, q := range map[string]Request{"allow": r, "deny": {"B", r.Resource, "read"}, "invalid": {}, "unknown": {"A", Resource{"project", "A"}, "read"}} {
		b.Run(label, func(b *testing.B) {
			for b.Loop() {
				e.Check(q)
			}
		})
	}
	b.Run("parallel", func(b *testing.B) {
		b.RunParallel(func(pb *testing.PB) {
			for pb.Next() {
				e.Check(r)
			}
		})
	})
	rules := []string{ruleJSON}
	for i := 1; i < 4096; i++ {
		rules = append(rules, strings.NewReplacer(`"a"`, fmt.Sprintf(`"a%d"`, i), "invoice", fmt.Sprintf("invoice%d", i)).Replace(ruleJSON))
	}
	large, err := Compile([]byte(config(strings.Join(rules, ","))))
	if err != nil {
		b.Fatal(err)
	}
	b.Run("4096", func(b *testing.B) {
		for b.Loop() {
			large.Check(r)
		}
	})
}
