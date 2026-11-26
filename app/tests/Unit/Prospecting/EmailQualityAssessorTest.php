<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Prospecting\Contact\Fingerprint;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Prospecting\Contact\EmailQualityAssessor;

final class EmailQualityAssessorTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string}> */
    public static function addresses(): iterable
    {
        yield 'même domaine que le site' => ['camille@exemple.fr', 'https://www.exemple.fr', 'ok'];
        yield 'site inconnu' => ['camille@exemple.fr', null, 'ok'];
        yield 'autre domaine' => ['camille@autre.fr', 'https://exemple.fr', 'warn'];
        yield 'boîte personnelle' => ['camille@gmail.com', null, 'warn'];
        yield 'boîte générique' => ['contact@exemple.fr', null, 'warn'];
        yield 'sans réponse' => ['no-reply@exemple.fr', null, 'bad'];
        yield 'mal formée' => ['camille@', null, 'bad'];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsRatedFromItsFormAndTheWebsite(string $email, ?string $website, string $level): void
    {
        self::assertSame($level, new EmailQualityAssessor()->assess($email, $website)->level);
    }

    public function testFingerprintsIgnoreCaseAndTagsButNotTheMailbox(): void
    {
        self::assertSame(Fingerprint::email('camille@exemple.fr'), Fingerprint::email(' Camille+jobs@Exemple.FR '));
        self::assertNotSame(Fingerprint::email('camille@exemple.fr'), Fingerprint::email('c.amille@exemple.fr'));
        self::assertSame(Fingerprint::person('123456789', 'Jean-Marc', 'Dupont'), Fingerprint::person('123456789', 'JEAN MARC', 'DUPONT'));
        self::assertNotSame(Fingerprint::person('123456789', 'Jean', 'Dupont'), Fingerprint::person('987654321', 'Jean', 'Dupont'));
    }
}
