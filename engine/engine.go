// Package engine checks trusted tenant ownership against immutable rules.
package engine

import (
	"errors"
	"regexp"
)

type Resource struct {
	Type   string `json:"type"`
	Tenant string `json:"tenant_id"`
}

type Request struct {
	Tenant   string   `json:"tenant_id"`
	Resource Resource `json:"resource"`
	Action   string   `json:"action"`
}

type Decision struct {
	Allowed bool   `json:"allowed"`
	Reason  string `json:"reason"`
	Policy  string `json:"policy"`
}

type key struct{ resource, action string }

// Engine holds immutable ownership rules. Its zero value denies every operation.
type Engine struct{ rules map[key]string }

var name = regexp.MustCompile("^[a-z][a-z0-9_]{0,63}$")
var identifier = regexp.MustCompile("^[A-Za-z0-9_.:-]{1,128}$")

func supported(a string) bool {
	switch a {
	case "read", "create", "update", "delete", "export":
		return true
	}
	return false
}

// Check performs exact, case-sensitive comparisons without retaining input.
func (e Engine) Check(r Request) Decision {
	deny := func(reason string) Decision { return Decision{Reason: reason} }
	switch {
	case r.Tenant == "":
		return deny("missing_tenant")
	case r.Resource.Tenant == "":
		return deny("missing_owner")
	case !identifier.MatchString(r.Tenant) || !identifier.MatchString(r.Resource.Tenant) || !name.MatchString(r.Resource.Type):
		return deny("invalid_context")
	case !supported(r.Action):
		return deny("unsupported_action")
	}
	p, ok := e.rules[key{r.Resource.Type, r.Action}]
	if !ok {
		return deny("no_policy")
	}
	if r.Tenant != r.Resource.Tenant {
		return Decision{false, "tenant_mismatch", p}
	}
	return Decision{true, "tenant_match", p}
}

const MaxRequest = 4096
const MaxPolicy = 1 << 20

var invalid = errors.New("invalid JSON or schema")

// ParseRequest checks wire syntax. Unknown operations remain evaluable denials.
func ParseRequest(b []byte) (Request, error) {
	var r Request
	if len(b) > MaxRequest || !decode(b, &r) || !identifier.MatchString(r.Tenant) || !identifier.MatchString(r.Resource.Tenant) || !name.MatchString(r.Resource.Type) || !name.MatchString(r.Action) {
		return Request{}, invalid
	}
	return r, nil
}

type rule struct {
	Name     string   `json:"name"`
	Resource string   `json:"resource"`
	Actions  []string `json:"actions"`
	Match    bool     `json:"require_tenant_match"`
}

// Compile rejects the entire configuration on any ambiguous grant.
func Compile(b []byte) (Engine, error) {
	var cfg struct {
		Version  int    `json:"version"`
		Policies []rule `json:"policies"`
	}
	if len(b) > MaxPolicy || !decode(b, &cfg) || cfg.Version != 1 || len(cfg.Policies) == 0 {
		return Engine{}, invalid
	}
	names := map[string]bool{}
	rules := map[key]string{}
	for _, p := range cfg.Policies {
		if !name.MatchString(p.Name) || names[p.Name] || !name.MatchString(p.Resource) || !p.Match || len(p.Actions) == 0 {
			return Engine{}, invalid
		}
		names[p.Name] = true
		for _, a := range p.Actions {
			k := key{p.Resource, a}
			if !supported(a) || rules[k] != "" {
				return Engine{}, invalid
			}
			rules[k] = p.Name
		}
	}
	return Engine{rules}, nil
}
