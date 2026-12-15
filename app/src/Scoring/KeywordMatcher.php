<?php

declare(strict_types=1);

namespace App\Scoring;

/**
 * Recherche d'un mot-clé dans un texte déjà passé en minuscules.
 *
 * Les mots-clés d'une ou deux lettres (« go ») ne comptent que comme mot entier : en sous-chaîne,
 * « go » correspondrait à « google », « gouvernance » ou « django ». Les autres restent des sous-chaînes
 * (« symfony » reconnaît « symfony6 »).
 */
final class KeywordMatcher
{
    private const int WHOLE_WORD_MAX_LENGTH = 2;

    public static function contains(string $text, string $keyword): bool
    {
        if ($keyword === '') {
            return false;
        }

        if (mb_strlen($keyword) > self::WHOLE_WORD_MAX_LENGTH) {
            return str_contains($text, $keyword);
        }

        return preg_match('/(?<![\p{L}\p{N}])' . preg_quote($keyword, '/') . '(?![\p{L}\p{N}])/u', $text) === 1;
    }
}
