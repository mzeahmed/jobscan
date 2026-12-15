package main

import (
	"errors"
	"fmt"
	"path/filepath"
	"strings"
)

type finding struct {
	finding string // constat
	hint    string // consigne
}

type report struct {
	findings []finding
	skipped  []string // fichiers locaux absents, donc non vérifiés
}

func check(root string, p painter) (report, error) {
	examplePath := filepath.Join(root, "app", ".env.example")

	example, exists, err := keysOf(examplePath)
	if err != nil {
		return report{}, err
	}

	if !exists {
		return report{}, errors.New("app/.env.example introuvable.")
	}

	var r report

	exampleName := p.text("app/.env.example", styleCyan)

	// Règle 1 : toute variable lue par l'application est documentée dans l'exemple.
	used, err := keysUsedByCode(root)
	if err != nil {
		return report{}, err
	}

	for _, u := range used {
		if !isFrameworkOrSystem(u.name) && !example.isDocumented(u.name) {
			r.add(fmt.Sprintf("%s est lue par le code (%s) mais absente de %s.", p.text(u.name, styleBold), p.text(u.where, styleCyan), exampleName),
				"Ajoutez-la à l'exemple, au besoin en commentaire.")
		}
	}

	// Règle 2 : .env et .env.local ne contiennent que des clés documentées.
	var defined []string

	for _, relative := range []string{"app/.env", "app/.env.local"} {
		local, exists, err := keysOf(filepath.Join(root, filepath.FromSlash(relative)))
		if err != nil {
			return report{}, err
		}

		if !exists {
			r.skipped = append(r.skipped, relative)

			continue
		}

		for _, name := range local.active {
			if !example.isDocumented(name) {
				r.add(fmt.Sprintf("%s contient %s, absente de %s.", p.text(relative, styleCyan), p.text(name, styleBold), exampleName),
					"Ajoutez-la à l'exemple si le code la lit, sinon supprimez-la ou commentez-la.")
			}
		}

		defined = append(defined, local.active...)
	}

	// Règle 3 : une clé active de l'exemple est définie dans .env ou dans .env.local.
	if len(r.skipped) < 2 {
		for _, name := range example.active {
			if !contains(defined, name) {
				r.add(fmt.Sprintf("%s est dans %s mais n'est définie ni dans %s ni dans %s.", p.text(name, styleBold), exampleName,
					p.text("app/.env", styleCyan), p.text("app/.env.local", styleCyan)),
					"Ajoutez-la à app/.env.local, ou recopiez l'exemple : cp app/.env.example app/.env")
			}
		}
	}

	// Règle 4 : variables requises, sur la configuration effective.
	req, err := requirementsOf(examplePath)
	if err != nil {
		return report{}, err
	}

	for _, line := range req.orphans {
		r.add(fmt.Sprintf("%s, ligne %d : annotation sans clé juste en dessous.", exampleName, line),
			"Placez « # @requis » ou « # @à-remplacer » sur la ligne au-dessus de la clé visée.")
	}

	for _, name := range req.commented {
		r.add(fmt.Sprintf("%s est annotée comme requise mais commentée dans %s.", p.text(name, styleBold), exampleName),
			"Une clé qui doit être définie reste active dans l'exemple (CLE= sans #), même vide.")
	}

	if len(r.skipped) < 2 {
		effective, err := effectiveValues(root)
		if err != nil {
			return report{}, err
		}

		exampleValues, err := valuesOf(examplePath)
		if err != nil {
			return report{}, err
		}

		for _, rule := range req.rules {
			condition := ""

			if rule.condition != nil {
				variable, expected := rule.condition[0], rule.condition[1]
				if !strings.EqualFold(effective[variable], expected) {
					continue
				}

				condition = fmt.Sprintf(" (car %s=%s)", variable, expected)
			}

			value := effective[rule.name]
			fictive, hasExample := exampleValues[rule.name]

			switch {
			case value == "":
				r.add(fmt.Sprintf("%s est requise%s mais vide ou absente.", p.text(rule.name, styleBold), condition),
					"Renseignez-la dans app/.env.local.")
			case rule.kind == "à-remplacer" && hasExample && value == fictive:
				r.add(fmt.Sprintf("%s garde la valeur fictive de %s%s.", p.text(rule.name, styleBold), exampleName, condition),
					"Mettez la vraie valeur dans app/.env.local.")
			}
		}
	}

	return r, nil
}

// effectiveValues fusionne .env, .env.local, .env.<APP_ENV> et .env.<APP_ENV>.local, dans l'ordre de Symfony.
func effectiveValues(root string) (map[string]string, error) {
	effective := map[string]string{}

	merge := func(name string) error {
		values, err := valuesOf(filepath.Join(root, "app", name))
		if err != nil {
			return err
		}

		for k, v := range values {
			effective[k] = v
		}

		return nil
	}

	for _, name := range []string{".env", ".env.local"} {
		if err := merge(name); err != nil {
			return nil, err
		}
	}

	environment := effective["APP_ENV"]
	if environment == "" {
		environment = "dev"
	}

	for _, name := range []string{".env." + environment, ".env." + environment + ".local"} {
		if err := merge(name); err != nil {
			return nil, err
		}
	}

	return effective, nil
}

func (r *report) add(f, hint string) {
	r.findings = append(r.findings, finding{finding: f, hint: hint})
}
