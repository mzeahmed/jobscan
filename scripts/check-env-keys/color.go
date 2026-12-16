package main

import "os"

type style string

const (
	styleBold      style = "1"
	styleDim       style = "2"
	styleRed       style = "31"
	styleYellow    style = "33"
	styleCyan      style = "36"
	styleRedBold   style = "1;31"
	styleGreenBold style = "1;32"
)

type painter struct{ enabled bool }

func newPainter(enabled bool) painter { return painter{enabled: enabled} }

func (p painter) text(s string, st style) string {
	if !p.enabled {
		return s
	}

	return "\033[" + string(st) + "m" + s + "\033[0m"
}

// colorsWanted : couleurs dans un terminal, sous pre-commit (qui recopie la sortie telle quelle) ou en CI GitHub.
// NO_COLOR (https://no-color.org) les coupe toujours ; FORCE_COLOR les impose.
func colorsWanted() bool {
	if os.Getenv("NO_COLOR") != "" || os.Getenv("PRE_COMMIT_COLOR") == "never" {
		return false
	}

	if _, forced := os.LookupEnv("FORCE_COLOR"); forced {
		return true
	}

	if os.Getenv("PRE_COMMIT") == "1" || os.Getenv("GITHUB_ACTIONS") == "true" {
		return true
	}

	info, err := os.Stderr.Stat()

	return err == nil && info.Mode()&os.ModeCharDevice != 0
}
