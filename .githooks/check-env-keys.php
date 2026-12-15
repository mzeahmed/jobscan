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

$example = keysOf(ROOT . '/app/.env.example');

if ($example === null) {
    fwrite(STDERR, "app/.env.example introuvable.\n");
    exit(1);
}

$errors = [];

foreach (keysUsedByCode() as $name => $where) {
    if (!isFrameworkOrSystem($name) && !in_array($name, $example['documented'], true)) {
        $errors[] = sprintf('%s est lue par le code (%s) mais absente de app/.env.example.', $name, $where);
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
        $errors[] = sprintf('%s contient %s, absente de app/.env.example : ajoutez-la à l\'exemple si le code la lit, sinon supprimez-la.', $relative, $name);
    }

    if ($relative === 'app/.env') {
        foreach (array_diff($example['active'], $keys['active']) as $name) {
            $errors[] = sprintf('app/.env n\'a pas %s, présente dans app/.env.example : recopiez-la (cp app/.env.example app/.env).', $name);
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Clés d'environnement : incohérences (aucune valeur n'est affichée).\n");

    foreach ($errors as $error) {
        fwrite(STDERR, '  - ' . $error . "\n");
    }

    exit(1);
}

echo "Clés d'environnement : OK";
echo $skipped === [] ? "\n" : ' (non vérifiés, absents : ' . implode(', ', $skipped) . ")\n";
