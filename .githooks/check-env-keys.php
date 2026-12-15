<?php

declare(strict_types=1);

/**
 * Contrôle des clés d'environnement. Ne lit et n'affiche QUE des noms de variables, jamais une valeur.
 *
 * Bloque (code de sortie 1) quand :
 *   1. l'application (config/, src/, public/, bin/console, tests/bootstrap.php) lit une variable absente de app/.env.example ;
 *   2. app/.env ou app/.env.local contient une clé absente de app/.env.example (clé non documentée) ;
 *   3. app/.env n'a pas une clé active de app/.env.example (.env doit rester une copie à jour de l'exemple,
 *      Symfony ne charge pas .env.local en environnement de test).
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

    $codes = ['bold' => '1', 'dim' => '2', 'red' => '31', 'green' => '32', 'yellow' => '33', 'cyan' => '36', 'red-bold' => '1;31', 'green-bold' => '1;32'];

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
            sprintf('%s est lue par le code (%s) mais absente de %s.', paint($name, 'bold'), paint($where, 'cyan'), paint('app/.env.example', 'cyan')),
            'Ajoutez-la à l\'exemple, au besoin en commentaire.',
        ];
    }
}

$skipped = [];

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

    if ($relative === 'app/.env') {
        foreach (array_diff($example['active'], $keys['active']) as $name) {
            $errors[] = [
                sprintf('%s n\'a pas %s, présente dans %s.', paint('app/.env', 'cyan'), paint($name, 'bold'), paint('app/.env.example', 'cyan')),
                'Recopiez l\'exemple : cp app/.env.example app/.env',
            ];
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, paint(sprintf('✗ Clés d\'environnement : %d incohérence%s', count($errors), count($errors) > 1 ? 's' : ''), 'red-bold') . ' ' . paint('(aucune valeur n\'est affichée)', 'dim') . "\n");

    foreach ($errors as [$finding, $hint]) {
        fwrite(STDERR, '  ' . paint('•', 'red') . ' ' . $finding . "\n");
        fwrite(STDERR, '    ' . paint('→ ' . $hint, 'yellow') . "\n");
    }

    exit(1);
}

echo paint('✓ Clés d\'environnement : OK', 'green-bold');
echo $skipped === [] ? "\n" : ' ' . paint('(non vérifiés, absents : ' . implode(', ', $skipped) . ')', 'dim') . "\n";
