package main

import (
	"io/fs"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
)

// Lectures de variables d'environnement par l'application.
var codePatterns = []*regexp.Regexp{
	// %env(default:app.x:NOM)%, %env(json:NOM)%, env('NOM')
	regexp.MustCompile(`env\((?:[A-Za-z0-9_.]*:)*([A-Z][A-Z0-9_]*)\)`),
	regexp.MustCompile(`getenv\(['"]([A-Z][A-Z0-9_]*)['"]\)`),
	regexp.MustCompile(`\$_(?:ENV|SERVER)\[['"]([A-Z][A-Z0-9_]*)['"]\]`),
	// Runtime Symfony : $context['APP_ENV'] dans public/index.php et bin/console
	regexp.MustCompile(`\$context\[['"]([A-Z][A-Z0-9_]*)['"]\]`),
}

// Variables lues par Symfony ou le système, pas par l'application : inutile de les déclarer.
var (
	frameworkPrefixes = []string{"SYMFONY_"}
	// TEST_TOKEN : suffixe de base de données de Doctrine pour des tests en parallèle (facultatif).
	systemVariables = []string{"HOME", "PATH", "USER", "TEST_TOKEN"}
)

type usage struct {
	name  string
	where string // premier fichier qui la lit, relatif à la racine
}

// keysUsedByCode : variables lues dans config/, src/, public/, bin/console et tests/bootstrap.php, triées par nom.
func keysUsedByCode(root string) ([]usage, error) {
	files := []string{filepath.Join(root, "app", "bin", "console"), filepath.Join(root, "app", "tests", "bootstrap.php")}

	for _, dir := range []string{"config", "src", "public"} {
		base := filepath.Join(root, "app", dir)
		if _, err := os.Stat(base); err != nil {
			continue
		}

		err := filepath.WalkDir(base, func(path string, entry fs.DirEntry, err error) error {
			if err != nil {
				return err
			}

			switch filepath.Ext(path) {
			case ".yaml", ".yml", ".php":
				if !entry.IsDir() {
					files = append(files, path)
				}
			}

			return nil
		})
		if err != nil {
			return nil, err
		}
	}

	seen := map[string]string{}

	for _, path := range files {
		data, err := os.ReadFile(path)
		if err != nil {
			if os.IsNotExist(err) {
				continue
			}

			return nil, err
		}

		relative, _ := filepath.Rel(root, path)

		for _, pattern := range codePatterns {
			for _, m := range pattern.FindAllStringSubmatch(string(data), -1) {
				if _, known := seen[m[1]]; !known {
					seen[m[1]] = filepath.ToSlash(relative)
				}
			}
		}
	}

	used := make([]usage, 0, len(seen))
	for name, where := range seen {
		used = append(used, usage{name: name, where: where})
	}

	sort.Slice(used, func(i, j int) bool { return used[i].name < used[j].name })

	return used, nil
}

func isFrameworkOrSystem(name string) bool {
	if contains(systemVariables, name) {
		return true
	}

	for _, prefix := range frameworkPrefixes {
		if strings.HasPrefix(name, prefix) {
			return true
		}
	}

	return false
}
