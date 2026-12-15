<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scoring;

use App\Scoring\KeywordMatcher;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class KeywordMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'go en mot entier' => ['développeur go senior', 'go', true];
        yield 'go entre ponctuation' => ['stack : php, go.', 'go', true];
        yield 'go en début et fin' => ['go', 'go', true];
        yield 'go dans google' => ['expérience google cloud', 'go', false];
        yield 'go dans gouvernance' => ['gouvernance des données', 'go', false];
        yield 'go dans django' => ['développeur django', 'go', false];
        yield 'golang reste une sous-chaîne' => ['ingénieur golang', 'golang', true];
        yield 'php reste une sous-chaîne' => ['php8 et phpunit', 'php', true];
        yield 'symfony6' => ['symfony6', 'symfony', true];
        yield 'mot-clé vide' => ['php', '', false];
    }

    #[DataProvider('cases')]
    public function testMatches(string $text, string $keyword, bool $expected): void
    {
        self::assertSame($expected, KeywordMatcher::contains($text, $keyword));
    }
}
