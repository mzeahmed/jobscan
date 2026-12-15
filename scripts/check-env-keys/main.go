// Contrôle des clés d'environnement de Jobscan. N'affiche jamais une valeur : seuls des noms de variables sortent.
//
// Bloque (code de sortie 1) quand :
//  1. l'application (config/, src/, public/, bin/console, tests/bootstrap.php) lit une variable absente de app/.env.example ;
//  2. app/.env ou app/.env.local contient une clé absente de app/.env.example (clé non documentée) ;
//  3. une clé active de app/.env.example n'est définie ni dans app/.env ni dans app/.env.local ;
//  4. une variable annotée dans app/.env.example n'a pas de valeur utilisable, une fois .env, .env.local,
//     .env.<APP_ENV> et .env.<APP_ENV>.local fusionnés comme le fait Symfony. Annotation, sur la ligne
//     au-dessus de la clé (Symfony refuse un commentaire en fin de ligne après `CLE=`) :
//     # @requis [si VAR=valeur]        la valeur ne doit pas être vide ;
//     # @à-remplacer [si VAR=valeur]   ni vide, ni identique à la valeur fictive de l'exemple (jetons, clés).
//     Les valeurs ne sont lues que pour savoir si elles sont vides, fictives ou égales à la condition.
//     Une clé annotée doit être active (non commentée) dans l'exemple.
//
// Les fichiers .env et .env.local sont ignorés par Git : absents (CI), leurs contrôles sont sautés.
// Une clé « documentée » est une ligne `CLE=` active ou en commentaire (`# CLE=`).
//
// Compilation : `make env-check-build` (binaire dans .githooks/check-env-keys). Lancement : `make env-check`.
package main

import (
	"errors"
	"flag"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"
)

func main() {
	os.Exit(run(os.Args[1:], os.Stdout, os.Stderr))
}

func run(args []string, stdout, stderr io.Writer) int {
	flags := flag.NewFlagSet("check-env-keys", flag.ContinueOnError)
	flags.SetOutput(stderr)
	root := flags.String("root", "", "racine du dépôt (par défaut : premier dossier parent qui contient app/.env.example)")

	if err := flags.Parse(args); err != nil {
		return 2
	}

	paint := newPainter(colorsWanted())

	if *root == "" {
		found, err := findRoot()
		if err != nil {
			fmt.Fprintln(stderr, paint.text("✗ "+err.Error(), styleRedBold))

			return 1
		}

		*root = found
	}

	report, err := check(*root, paint)
	if err != nil {
		fmt.Fprintln(stderr, paint.text("✗ "+err.Error(), styleRedBold))

		return 1
	}

	if len(report.findings) > 0 {
		plural := ""
		if len(report.findings) > 1 {
			plural = "s"
		}

		fmt.Fprintf(stderr, "%s %s\n",
			paint.text(fmt.Sprintf("✗ Clés d'environnement : %d incohérence%s", len(report.findings), plural), styleRedBold),
			paint.text("(aucune valeur n'est affichée)", styleDim))

		for _, f := range report.findings {
			fmt.Fprintf(stderr, "  %s %s\n", paint.text("•", styleRed), f.finding)
			fmt.Fprintf(stderr, "    %s\n", paint.text("→ "+f.hint, styleYellow))
		}

		return 1
	}

	fmt.Fprint(stdout, paint.text("✓ Clés d'environnement : OK", styleGreenBold))

	if len(report.skipped) > 0 {
		fmt.Fprint(stdout, " "+paint.text(fmt.Sprintf("(non vérifiés, absents : %s)", strings.Join(report.skipped, ", ")), styleDim))
	}

	fmt.Fprintln(stdout)

	return 0
}

// findRoot remonte depuis le dossier courant jusqu'au premier dossier qui contient app/.env.example.
func findRoot() (string, error) {
	dir, err := os.Getwd()
	if err != nil {
		return "", err
	}

	for {
		if _, err := os.Stat(filepath.Join(dir, "app", ".env.example")); err == nil {
			return dir, nil
		}

		parent := filepath.Dir(dir)
		if parent == dir {
			return "", errors.New("app/.env.example introuvable (lancez depuis le dépôt ou passez -root).")
		}

		dir = parent
	}
}
