package main

import (
	"errors"
	"io/fs"
	"os"
	"regexp"
	"strings"
)

var (
	activeKey     = regexp.MustCompile(`^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=`)
	commentedKey  = regexp.MustCompile(`^\s*#\s*([A-Z][A-Z0-9_]*)=`)
	activeValue   = regexp.MustCompile(`^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=(.*)$`)
	inlineComment = regexp.MustCompile(`\s+#.*$`)
	annotation    = regexp.MustCompile(`^\s*#\s*@(requis|à-remplacer)(?:\s+si\s+([A-Z][A-Z0-9_]*)=(\S+))?\s*$`)
	annotatedKey  = regexp.MustCompile(`^\s*(#?)\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=`)
)

// keys : clés actives (`CLE=`) et documentées (actives ou `# CLE=`), dans l'ordre du fichier, sans doublon.
type keys struct {
	active     []string
	documented []string
}

func (k keys) isDocumented(name string) bool { return contains(k.documented, name) }

// readLines lit un fichier ligne par ligne ; exists vaut false si le fichier n'existe pas.
func readLines(path string) (lines []string, exists bool, err error) {
	data, err := os.ReadFile(path)
	if errors.Is(err, fs.ErrNotExist) {
		return nil, false, nil
	}

	if err != nil {
		return nil, false, err
	}

	text := strings.TrimSuffix(string(data), "\n")
	if text == "" {
		return []string{}, true, nil
	}

	lines = strings.Split(text, "\n")
	for i, line := range lines {
		lines[i] = strings.TrimSuffix(line, "\r")
	}

	return lines, true, nil
}

func keysOf(path string) (keys, bool, error) {
	lines, exists, err := readLines(path)
	if err != nil || !exists {
		return keys{}, exists, err
	}

	var k keys

	for _, line := range lines {
		if m := activeKey.FindStringSubmatch(line); m != nil {
			k.active = appendUnique(k.active, m[1])
			k.documented = appendUnique(k.documented, m[1])
		} else if m := commentedKey.FindStringSubmatch(line); m != nil {
			k.documented = appendUnique(k.documented, m[1])
		}
	}

	return k, true, nil
}

// valuesOf : valeurs actives d'un fichier dotenv (guillemets et commentaire de fin retirés). Usage interne : jamais affichées.
func valuesOf(path string) (map[string]string, error) {
	lines, _, err := readLines(path)
	if err != nil {
		return nil, err
	}

	values := map[string]string{}

	for _, line := range lines {
		m := activeValue.FindStringSubmatch(line)
		if m == nil {
			continue
		}

		raw := strings.TrimSpace(m[2])

		if raw != "" && (raw[0] == '"' || raw[0] == '\'') {
			if end := strings.IndexByte(raw[1:], raw[0]); end >= 0 {
				values[m[1]] = raw[1 : end+1]
			} else {
				values[m[1]] = raw[1:]
			}

			continue
		}

		// Le commentaire de fin se repère avant de couper les espaces : « CLE=  # note » est une valeur vide.
		values[m[1]] = strings.TrimSpace(inlineComment.ReplaceAllString(m[2], ""))
	}

	return values, nil
}

type requirement struct {
	name      string
	kind      string // "requis" ou "à-remplacer"
	condition *[2]string
}

type requirements struct {
	rules     []requirement // dans l'ordre de l'exemple
	orphans   []int         // lignes d'annotations sans clé juste en dessous
	commented []string      // clés annotées mais commentées
}

// requirementsOf lit les annotations `# @requis` et `# @à-remplacer`, rattachées à la clé de la ligne suivante.
func requirementsOf(path string) (requirements, error) {
	lines, _, err := readLines(path)
	if err != nil {
		return requirements{}, err
	}

	var (
		req     requirements
		pending *requirement
		line    int
	)

	for index, text := range lines {
		if m := annotation.FindStringSubmatch(text); m != nil {
			if pending != nil {
				req.orphans = append(req.orphans, line)
			}

			pending = &requirement{kind: m[1]}
			if m[2] != "" {
				pending.condition = &[2]string{m[2], m[3]}
			}

			line = index + 1

			continue
		}

		if pending == nil {
			continue
		}

		if m := annotatedKey.FindStringSubmatch(text); m != nil {
			pending.name = m[2]
			req.rules = upsert(req.rules, *pending)

			if m[1] == "#" {
				req.commented = append(req.commented, m[2])
			}
		} else {
			req.orphans = append(req.orphans, line)
		}

		pending = nil
	}

	if pending != nil {
		req.orphans = append(req.orphans, line)
	}

	return req, nil
}

func upsert(rules []requirement, r requirement) []requirement {
	for i := range rules {
		if rules[i].name == r.name {
			rules[i] = r

			return rules
		}
	}

	return append(rules, r)
}

func appendUnique(list []string, item string) []string {
	if contains(list, item) {
		return list
	}

	return append(list, item)
}

func contains(list []string, item string) bool {
	for _, existing := range list {
		if existing == item {
			return true
		}
	}

	return false
}
