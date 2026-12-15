<?php

declare(strict_types=1);

/**
 * Contrôle des clés d'environnement. N'affiche jamais une valeur : seuls des noms de variables sortent.
 *
 * Bloque (code de sortie 1) quand :
 *   1. l'application (config/, src/, public/, bin/console, tests/bootstrap.php) lit une variable absente de app/.env.example ;
 *   2. app/.env ou app/.env.local contient une clé absente de app/.env.example (clé non documentée) ;
 *   3. une clé active de app/.env.example n'est définie ni dans app/.env ni dans app/.env.local ;
 *   4. une variable annotée dans app/.env.example n'a pas de valeur utilisable, une fois .env, .env.local,
 *      .env.dev et .env.dev.local fusionnés comme le fait Symfony en développement. Annotation, sur la ligne
 *      au-dessus de la clé (Symfony refuse un commentaire en fin de ligne après `CLE=`) :
 *        # @requis [si VAR=valeur]        la valeur ne doit pas être vide ;
 *        # @à-remplacer [si VAR=valeur]   ni vide, ni identique à la valeur fictive de l'exemple (jetons, clés).
 *      Les valeurs ne sont lues que pour savoir si elles sont vides, fictives ou égales à la condition.
 *      Une clé annotée doit être active (non commentée) dans l'exemple.
 *
 * Les fichiers .env et .env.local sont ignorés par Git : absents (CI), leurs contrôles sont sautés.
 * Une clé « documentée » est une ligne `CLE=` active ou en commentaire (`# CLE=`).
 */

const ROOT = __DIR__ . '/..';

/** Variables lues par Symfony ou le système, pas par l'application : inutile de les déclarer. */
const FRAMEWORK_PREFIXES = ['SYMFONY_'];
/** TEST_TOKEN : suffixe de base de données de Doctrine pour des tests en parallèle (facultatif). */
const SYSTEM_VARIABLES = ['HOME', 'PATH', 'USER', 'TEST_TOKEN'];

/**
 * @return array{active: list<string>, documented: list<string>}|null null si le fichier n'existe pas
 */
function keysOf(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }

    $active = [];
    $documented = [];

    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=/', $line, $m) === 1) {
            $active[] = $documented[] = $m[1];
        } elseif (preg_match('/^\s*#\s*([A-Z][A-Z0-9_]*)=/', $line, $m) === 1) {
            $documented[] = $m[1];
        }
    }

    return ['active' => array_values(array_unique($active)), 'documented' => array_values(array_unique($documented))];
}

/**
 * Valeurs actives d'un fichier dotenv (guillemets et commentaire de fin retirés). Usage interne : jamais affichées.
 *
 * @return array<string, string>
 */
function valuesOf(string $file): array
{
    if (!is_file($file)) {
        return [];
    }

    $values = [];

    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=(.*)$/', $line, $m) !== 1) {
            continue;
        }

        $raw = trim($m[2]);

        if ($raw !== '' && ($raw[0] === '"' || $raw[0] === "'")) {
            $end = strpos($raw, $raw[0], 1);
            $values[$m[1]] = $end === false ? substr($raw, 1) : substr($raw, 1, $end - 1);
        } else {
            $values[$m[1]] = trim((string) preg_replace('/\s+#.*$/', '', $raw));
        }
    }

    return $values;
}

/**
 * Annotations `# @requis` et `# @à-remplacer` de l'exemple, rattachées à la clé de la ligne suivante.
 *
 * @return array{rules: array<string, array{kind: string, if: array{string, string}|null}>, orphans: list<int>, commented: list<string>}
 */
function requirementsOf(string $file): array
{
    $rules = [];
    $orphans = [];
    $commented = [];
    $pending = null;

    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
        if (preg_match('/^\s*#\s*@(requis|à-remplacer)(?:\s+si\s+([A-Z][A-Z0-9_]*)=(\S+))?\s*$/u', $line, $m) === 1) {
            if ($pending !== null) {
                $orphans[] = $pending['line'];
            }

            $pending = ['line' => $index + 1, 'kind' => $m[1], 'if' => isset($m[2]) && $m[2] !== '' ? [$m[2], $m[3]] : null];

            continue;
        }

        if ($pending === null) {
            continue;
        }

        if (preg_match('/^\s*(#?)\s*(?:export\s+)?([A-Z][A-Z0-9_]*)=/', $line, $k) === 1) {
            $rules[$k[2]] = ['kind' => $pending['kind'], 'if' => $pending['if']];

            if ($k[1] === '#') {
                $commented[] = $k[2];
            }
        } else {
            $orphans[] = $pending['line'];
        }

        $pending = null;
    }

    if ($pending !== null) {
        $orphans[] = $pending['line'];
    }

    return ['rules' => $rules, 'orphans' => $orphans, 'commented' => $commented];
}

/**
 * @return array<string, string> variable => premier fichier qui la lit
 */
function keysUsedByCode(): array
{
    $patterns = [
        // %env(default:app.x:NOM)%, %env(json:NOM)%, env('NOM')
        '/env\((?:[A-Za-z0-9_.]*:)*([A-Z][A-Z0-9_]*)\)/',
        '/getenv\([\'"]([A-Z][A-Z0-9_]*)[\'"]\)/',
        '/\$_(?:ENV|SERVER)\[[\'"]([A-Z][A-Z0-9_]*)[\'"]\]/',
        // Runtime Symfony : $context['APP_ENV'] dans public/index.php et bin/console
        '/\$context\[[\'"]([A-Z][A-Z0-9_]*)[\'"]\]/',
    ];
    $used = [];

    $files = [ROOT . '/app/bin/console', ROOT . '/app/tests/bootstrap.php'];

    foreach (['app/config', 'app/src', 'app/public'] as $directory) {
        if (!is_dir(ROOT . '/' . $directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/' . $directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['yaml', 'yml', 'php'], true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    foreach ($files as $path) {
        if (!is_file($path)) {
            continue;
        }

        $contents = (string) file_get_contents($path);

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $contents, $matches);

            foreach ($matches[1] as $name) {
                $used[$name] ??= substr($path, strlen(ROOT) + 1);
            }
        }
    }

    ksort($used);

    return $used;
}

function isFrameworkOrSystem(string $name): bool
{
    if (in_array($name, SYSTEM_VARIABLES, true)) {
        return true;
    }

    foreach (FRAMEWORK_PREFIXES as $prefix) {
        if (str_starts_with($name, $prefix)) {
            return true;
        }
    }

    return false;
}

/**
 * Couleurs ANSI : dans un terminal, sous pre-commit (qui recopie la sortie telle quelle) ou en CI GitHub.
 * NO_COLOR (https://no-color.org) les coupe toujours ; FORCE_COLOR les impose.
 */
function useColors(): bool
{
    if (getenv('NO_COLOR') !== false && getenv('NO_COLOR') !== '') {
        return false;
    }

    if (getenv('PRE_COMMIT_COLOR') === 'never') {
        return false;
    }

    return getenv('FORCE_COLOR') !== false
           || getenv('PRE_COMMIT') === '1'
           || getenv('GITHUB_ACTIONS') === 'true'
           || (function_exists('stream_isatty') && stream_isatty(STDERR));
}

function paint(string $text, string $style): string
{
    static $colors = null;
    $colors ??= useColors();

    $codes = [
        'bold' => '1',
        'dim' => '2',
        'red' => '31',
        'green' => '32',
        'yellow' => '33',
        'cyan' => '36',
        'red-bold' => '1;31',
        'green-bold' => '1;32'
    ];

    return $colors ? "\033[" . $codes[$style] . 'm' . $text . "\033[0m" : $text;
}

$example = keysOf(ROOT . '/app/.env.example');

if ($example === null) {
    fwrite(STDERR, paint('✗ app/.env.example introuvable.', 'red-bold') . "\n");
    exit(1);
}

/** @var list<array{string, string}> $errors [constat, consigne] */
$errors = [];

foreach (keysUsedByCode() as $name => $where) {
    if (!isFrameworkOrSystem($name) && !in_array($name, $example['documented'], true)) {
        $errors[] = [
            sprintf('%s est lue par le code (%s) mais absente de %s.', paint($name, 'bold'), paint($where, 'cyan'),
                paint('app/.env.example', 'cyan')),
            'Ajoutez-la à l\'exemple, au besoin en commentaire.',
        ];
    }
}

$skipped = [];
$defined = [];

foreach (['app/.env', 'app/.env.local'] as $relative) {
    $keys = keysOf(ROOT . '/' . $relative);

    if ($keys === null) {
        $skipped[] = $relative;

        continue;
    }

    foreach (array_diff($keys['active'], $example['documented']) as $name) {
        $errors[] = [
            sprintf('%s contient %s, absente de %s.', paint($relative, 'cyan'), paint($name, 'bold'), paint('app/.env.example', 'cyan')),
            'Ajoutez-la à l\'exemple si le code la lit, sinon supprimez-la ou commentez-la.',
        ];
    }

    $defined = [...$defined, ...$keys['active']];
}

// Règle 3 : une clé active de l'exemple doit être définie dans .env ou dans .env.local.
if (count($skipped) < 2) {
    foreach (array_diff($example['active'], $defined) as $name) {
        $errors[] = [
            sprintf('%s est dans %s mais n\'est définie ni dans %s ni dans %s.', paint($name, 'bold'), paint('app/.env.example', 'cyan'),
                paint('app/.env', 'cyan'), paint('app/.env.local', 'cyan')),
            'Ajoutez-la à app/.env.local, ou recopiez l\'exemple : cp app/.env.example app/.env',
        ];
    }
}

// Règle 4 : variables requises, sur la configuration effective de développement.
$requirements = requirementsOf(ROOT . '/app/.env.example');

foreach ($requirements['orphans'] as $line) {
    $errors[] = [
        sprintf('%s, ligne %d : annotation sans clé juste en dessous.', paint('app/.env.example', 'cyan'), $line),
        'Placez « # @requis » ou « # @à-remplacer » sur la ligne au-dessus de la clé visée.',
    ];
}

foreach ($requirements['commented'] as $name) {
    $errors[] = [
        sprintf('%s est annotée comme requise mais commentée dans %s.', paint($name, 'bold'), paint('app/.env.example', 'cyan')),
        'Une clé qui doit être définie reste active dans l\'exemple (CLE= sans #), même vide.',
    ];
}

if (is_file(ROOT . '/app/.env') || is_file(ROOT . '/app/.env.local')) {
    $exampleValues = valuesOf(ROOT . '/app/.env.example');
    $effective = valuesOf(ROOT . '/app/.env');
    $effective = valuesOf(ROOT . '/app/.env.local') + $effective;
    $environment = $effective['APP_ENV'] ?? 'dev';
    $effective = valuesOf(ROOT . '/app/.env.' . $environment) + $effective;
    $effective = valuesOf(ROOT . '/app/.env.' . $environment . '.local') + $effective;

    foreach ($requirements['rules'] as $name => $rule) {
        $condition = '';

        if ($rule['if'] !== null) {
            [$variable, $expected] = $rule['if'];

            if (strcasecmp($effective[$variable] ?? '', $expected) !== 0) {
                continue;
            }

            $condition = sprintf(' (car %s=%s)', $variable, $expected);
        }

        $value = $effective[$name] ?? '';

        if ($value === '') {
            $errors[] = [
                sprintf('%s est requise%s mais vide ou absente.', paint($name, 'bold'), $condition),
                'Renseignez-la dans app/.env.local.',
            ];
        } elseif ($rule['kind'] === 'à-remplacer' && $value === ($exampleValues[$name] ?? null)) {
            $errors[] = [
                sprintf('%s garde la valeur fictive de %s%s.', paint($name, 'bold'), paint('app/.env.example', 'cyan'), $condition),
                'Mettez la vraie valeur dans app/.env.local.',
            ];
        }
    }
}

if ($errors !== []) {
    fwrite(
        STDERR, paint(sprintf('✗ Clés d\'environnement : %d incohérence%s', count($errors), count($errors) > 1 ? 's' : ''),
            'red-bold') . ' ' . paint('(aucune valeur n\'est affichée)', 'dim') . "\n");

    foreach ($errors as [$finding, $hint]) {
        fwrite(STDERR, '  ' . paint('•', 'red') . ' ' . $finding . "\n");
        fwrite(STDERR, '    ' . paint('→ ' . $hint, 'yellow') . "\n");
    }

    exit(1);
}

echo paint('✓ Clés d\'environnement : OK', 'green-bold');
echo $skipped === [] ? "\n" : ' ' . paint('(non vérifiés, absents : ' . implode(', ', $skipped) . ')', 'dim') . "\n";
