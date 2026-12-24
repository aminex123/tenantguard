package engine

import (
	"bytes"
	"encoding/json"
	"io"
	"strings"
)

// All schema keys are lowercase. DisallowUnknownFields alone also accepts
// case variants and encoding/json normally merges repeated keys.
func decode(b []byte, out any) bool {
	d := json.NewDecoder(bytes.NewReader(b))
	if !scan(d, 0) {
		return false
	}
	if _, err := d.Token(); err != io.EOF {
		return false
	}
	d = json.NewDecoder(bytes.NewReader(b))
	d.DisallowUnknownFields()
	return d.Decode(out) == nil
}

func scan(d *json.Decoder, depth int) bool {
	if depth > 5 {
		return false
	}
	t, err := d.Token()
	if err != nil || t == nil {
		return false
	}
	switch t {
	case json.Delim('{'):
		seen := map[string]bool{}
		for d.More() {
			k, err := d.Token()
			s, ok := k.(string)
			if err != nil || !ok || seen[s] || strings.Trim(s, "abcdefghijklmnopqrstuvwxyz_") != "" {
				return false
			}
			seen[s] = true
			if !scan(d, depth+1) {
				return false
			}
		}
	case json.Delim('['):
		for d.More() {
			if !scan(d, depth+1) {
				return false
			}
		}
	default:
		return true
	}
	_, err = d.Token()
	return err == nil
}
