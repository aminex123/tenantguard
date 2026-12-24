package main

import "testing"

func TestExitCodes(t *testing.T) {
	const policy = "../../examples/policies/policy.json"
	for _, tc := range []struct {
		args []string
		want int
	}{
		{[]string{"help"}, 0},
		{[]string{"version"}, 0},
		{[]string{"validate", "--config", policy}, 0},
		{[]string{"validate", "--config", "../../examples/policies/invalid.json"}, 2},
		{[]string{"check", "--config", policy, "--input", "../../examples/requests/allow.json"}, 0},
		{[]string{"check", "--config", policy, "--input", "../../examples/requests/deny.json"}, 1},
		{[]string{"check", "--config", policy, "--input", policy}, 2},
	} {
		if got := run(tc.args); got != tc.want {
			t.Errorf("%v: exit %d", tc.args, got)
		}
	}
}
