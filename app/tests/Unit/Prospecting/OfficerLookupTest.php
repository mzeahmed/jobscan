<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Prospecting\Sirene\OfficerLookup;
use App\Prospecting\Sirene\SireneException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OfficerLookupTest extends TestCase
{
    public function testOnlyTheSirenIsSentAndOnlyUsefulPeopleAreReturnedInOrder(): void
    {
        $sent = null;
        $person = static fn (string $first, string $last, string $role): array => ['type_dirigeant' => 'personne physique', 'prenoms' => $first, 'nom' => $last, 'qualite' => $role];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$sent, $person): MockResponse {
            $sent = $url;

            return new MockResponse((string) json_encode(['results' => [['siren' => '123456789', 'dirigeants' => [
                $person('CLAUDE', 'MARTIN', 'Directeur'),
                $person('ALIX', 'AUDIT', 'Commissaire aux comptes titulaire'),
                $person('CAMILLE ANNE', 'DUPONT (DUPONT)', 'Président'),
                ['type_dirigeant' => 'personne morale', 'denomination' => 'Holding'],
            ]]]]));
        });

        $officers = new OfficerLookup($http)->find('123456789');

        self::assertStringContainsString('q=123456789&per_page=1', (string) $sent);
        self::assertSame(['Camille Dupont', 'Claude Martin'], array_map(static fn ($o): string => $o->firstName . ' ' . $o->lastName, $officers));
    }

    public function testAnotherCompanyInTheAnswerIsIgnored(): void
    {
        $http = new MockHttpClient(new MockResponse((string) json_encode(['results' => [['siren' => '999999999', 'dirigeants' => []]]])));

        self::assertSame([], new OfficerLookup($http)->find('123456789'));
    }

    public function testAFailureIsReadable(): void
    {
        $this->expectException(SireneException::class);
        $this->expectExceptionMessage('erreur 500');

        new OfficerLookup(new MockHttpClient(new MockResponse('', ['http_code' => 500])))->find('123456789');
    }
}
