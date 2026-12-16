package main

import (
	"bytes"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// repo crée un faux dépôt : app/.env.example, une configuration qui lit des variables, et des fichiers facultatifs.
func repo(t *testing.T, example string, files map[string]string) string {
	t.Helper()

	root := t.TempDir()
	write := func(relative, content string) {
		path := filepath.Join(root, filepath.FromSlash(relative))
		if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
			t.Fatal(err)
		}

		if err := os.WriteFile(path, []byte(content), 0o644); err != nil {
			t.Fatal(err)
		}
	}

	write("app/.env.example", example)
	write("app/config/services.yaml", "parameters:\n    token: '%env(TOKEN)%'\n    zone: '%env(default:app.empty:ZONE)%'\n")

	for relative, content := range files {
		write(relative, content)
	}

	return root
}

func findings(t *testing.T, root string) []string {
	t.Helper()

	r, err := check(root, newPainter(false))
	if err != nil {
		t.Fatal(err)
	}

	out := make([]string, 0, len(r.findings))
	for _, f := range r.findings {
		out = append(out, f.finding)
	}

	return out
}

func assertFindings(t *testing.T, got []string, want ...string) {
	t.Helper()

	if len(got) != len(want) {
		t.Fatalf("constats : %d, attendus %d\n%s", len(got), len(want), strings.Join(got, "\n"))
	}

	for i := range want {
		if !strings.Contains(got[i], want[i]) {
			t.Errorf("constat %d : %q ne contient pas %q", i, got[i], want[i])
		}
	}
}

// withoutColors neutralise les couleurs, que la CI (GITHUB_ACTIONS) ou un terminal activeraient.
func withoutColors(t *testing.T) {
	t.Helper()
	t.Setenv("NO_COLOR", "1")
}

const baseExample = "# @à-remplacer\nTOKEN=fictif\n# @requis si ENABLED=true\nZONE=\n#ENABLED=false\n"

func TestAConsistentRepositoryPasses(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/.env":       "TOKEN=fictif\nZONE=\n",
		"app/.env.local": "TOKEN=vrai\nENABLED=true\nZONE=Paris\n",
	})

	assertFindings(t, findings(t, root))
}

func TestAVariableReadByTheCodeMustBeDocumented(t *testing.T) {
	root := repo(t, "# @à-remplacer\nTOKEN=fictif\n", nil)

	assertFindings(t, findings(t, root), "ZONE est lue par le code (app/config/services.yaml)")
}

func TestFrameworkAndSystemVariablesAreIgnored(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/config/framework.php": "<?php // %env(default::SYMFONY_IDE)% getenv('HOME') %env(default::TEST_TOKEN)%",
	})

	assertFindings(t, findings(t, root))
}

func TestRuntimeContextVariablesAreRead(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/public/index.php": "<?php new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);",
	})

	assertFindings(t, findings(t, root), "APP_DEBUG est lue", "APP_ENV est lue")
}

func TestLocalFilesMayOnlyHoldDocumentedKeys(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/.env":       "TOKEN=fictif\nZONE=\nINTRUS=1\n",
		"app/.env.local": "TOKEN=vrai\nAUTRE=1\n#COMMENTEE=1\n",
	})

	assertFindings(t, findings(t, root), "app/.env contient INTRUS", "app/.env.local contient AUTRE")
}

func TestAnActiveExampleKeyMayBeDefinedInEnvLocal(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/.env":       "TOKEN=fictif\n",
		"app/.env.local": "TOKEN=vrai\nZONE=\n",
	})

	assertFindings(t, findings(t, root))
}

func TestAnActiveExampleKeyMissingEverywhereIsReported(t *testing.T) {
	root := repo(t, baseExample, map[string]string{"app/.env": "TOKEN=vrai\n"})

	assertFindings(t, findings(t, root), "ZONE est dans app/.env.example mais n'est définie ni dans app/.env ni dans app/.env.local")
}

func TestAFictiveValueMustBeReplaced(t *testing.T) {
	root := repo(t, baseExample, map[string]string{"app/.env": "TOKEN=fictif\nZONE=\n"})

	assertFindings(t, findings(t, root), "TOKEN garde la valeur fictive")
}

func TestARequiredValueOnlyCountsWhenItsConditionHolds(t *testing.T) {
	off := repo(t, baseExample, map[string]string{"app/.env": "TOKEN=fictif\nZONE=\n", "app/.env.local": "TOKEN=vrai\n"})
	assertFindings(t, findings(t, off))

	on := repo(t, baseExample, map[string]string{"app/.env": "TOKEN=fictif\nZONE=\n", "app/.env.local": "TOKEN=vrai\nENABLED=TRUE\n"})
	assertFindings(t, findings(t, on), "ZONE est requise (car ENABLED=true) mais vide ou absente")
}

func TestEnvironmentSpecificFilesOverrideLocalOnes(t *testing.T) {
	root := repo(t, baseExample, map[string]string{
		"app/.env":           "TOKEN=fictif\nZONE=\nAPP_ENV=dev\n",
		"app/.env.local":     "TOKEN=vrai\n",
		"app/.env.dev.local": "TOKEN=fictif\n",
	})

	got := findings(t, root)
	assertFindings(t, got[len(got)-1:], "TOKEN garde la valeur fictive")
}

func TestARequiredKeyMustStayActiveInTheExample(t *testing.T) {
	root := repo(t, "# @à-remplacer\nTOKEN=fictif\n# @requis\n#ZONE=\n", map[string]string{"app/.env.local": "TOKEN=vrai\nZONE=x\n"})

	assertFindings(t, findings(t, root), "ZONE est annotée comme requise mais commentée")
}

func TestOrphanAnnotationsAreReported(t *testing.T) {
	root := repo(t, baseExample+"# @requis\n\n# @requis\n# @requis\nZ=1\n# @requis\n", map[string]string{"app/.env.local": "TOKEN=vrai\nZONE=\nZ=1\n"})

	assertFindings(t, findings(t, root), "ligne 6 : annotation", "ligne 8 : annotation", "ligne 11 : annotation")
}

func TestLocalChecksAreSkippedWithoutLocalFiles(t *testing.T) {
	root := repo(t, baseExample, nil)

	r, err := check(root, newPainter(false))
	if err != nil {
		t.Fatal(err)
	}

	if len(r.findings) != 0 || strings.Join(r.skipped, ",") != "app/.env,app/.env.local" {
		t.Fatalf("attendu : aucun constat, deux fichiers sautés ; obtenu %v / %v", r.findings, r.skipped)
	}
}

func TestNoValueIsEverPrinted(t *testing.T) {
	root := repo(t, baseExample+"SECRETE=\n", map[string]string{
		"app/.env":       "TOKEN=fictif\nZONE=\nINTRUS=valeur-intruse\n",
		"app/.env.local": "TOKEN='fictif'\nENABLED=true\nZONE=  # commentaire\nAUTRE=SuperSecret123\n",
	})

	withoutColors(t)

	var stdout, stderr bytes.Buffer
	if code := run([]string{"-root", root}, &stdout, &stderr); code != 1 {
		t.Fatalf("code de sortie %d, attendu 1", code)
	}

	output := stdout.String() + stderr.String()
	for _, secret := range []string{"fictif", "valeur-intruse", "SuperSecret123", "commentaire"} {
		if strings.Contains(output, secret) {
			t.Errorf("la sortie contient une valeur : %q", secret)
		}
	}

	for _, expected := range []string{"TOKEN garde la valeur fictive", "ZONE est requise", "SECRETE est dans"} {
		if !strings.Contains(output, expected) {
			t.Errorf("la sortie ne contient pas %q :\n%s", expected, output)
		}
	}
}

func TestValuesOfStripsQuotesAndComments(t *testing.T) {
	path := filepath.Join(t.TempDir(), ".env")
	content := "A='simple'\nB=\"double\" # c\nC=nu # commentaire\nexport D=exporté\nE=\n#F=commentée\nG=a#b\n"
	if err := os.WriteFile(path, []byte(content), 0o644); err != nil {
		t.Fatal(err)
	}

	values, err := valuesOf(path)
	if err != nil {
		t.Fatal(err)
	}

	want := map[string]string{"A": "simple", "B": "double", "C": "nu", "D": "exporté", "E": "", "G": "a#b"}
	if len(values) != len(want) {
		t.Fatalf("valeurs : %d, attendues %d", len(values), len(want))
	}

	for k, v := range want {
		if values[k] != v {
			t.Errorf("%s : %q, attendu %q", k, values[k], v)
		}
	}
}

func TestRunPrintsOkOnStdout(t *testing.T) {
	root := repo(t, baseExample, map[string]string{"app/.env.local": "TOKEN=vrai\nZONE=\n"})
	withoutColors(t)

	var stdout, stderr bytes.Buffer
	if code := run([]string{"-root", root}, &stdout, &stderr); code != 0 {
		t.Fatalf("code de sortie %d :\n%s", code, stderr.String())
	}

	if !strings.Contains(stdout.String(), "✓ Clés d'environnement : OK (non vérifiés, absents : app/.env)") {
		t.Fatalf("sortie inattendue : %q", stdout.String())
	}
}

func TestColoredOutputStillHidesValues(t *testing.T) {
	root := repo(t, baseExample, map[string]string{"app/.env.local": "TOKEN=fictif\nZONE=\nAUTRE=SuperSecret123\n"})
	t.Setenv("NO_COLOR", "")
	t.Setenv("FORCE_COLOR", "1")

	var stdout, stderr bytes.Buffer
	if code := run([]string{"-root", root}, &stdout, &stderr); code != 1 {
		t.Fatalf("code de sortie %d, attendu 1", code)
	}

	output := stderr.String()
	if !strings.Contains(output, "\033[1;31m✗") {
		t.Errorf("en-tête attendu en rouge :\n%q", output)
	}

	for _, secret := range []string{"fictif", "SuperSecret123"} {
		if strings.Contains(output, secret) {
			t.Errorf("la sortie colorée contient une valeur : %q", secret)
		}
	}
}

func TestNoColorWinsOverForcedColors(t *testing.T) {
	t.Setenv("NO_COLOR", "1")
	t.Setenv("FORCE_COLOR", "1")

	if colorsWanted() {
		t.Fatal("NO_COLOR doit couper les couleurs même avec FORCE_COLOR")
	}
}
