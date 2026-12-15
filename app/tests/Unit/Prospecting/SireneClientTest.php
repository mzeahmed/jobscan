<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Prospecting\Sirene\GeoApiClient;
use App\Prospecting\Sirene\SireneClient;
use App\Prospecting\Sirene\SireneException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Réponses simulées : rien n'est appelé sur Internet. */
final class SireneClientTest extends TestCase
{
    /** @param list<mixed> $pages */
    private function search(MockHttpClient $http, array &$pages, array $communes = ['13055']): int
    {
        return new SireneClient($http, 'cle', 0, 0)->search(
            static fn (array $c): string => SireneClient::nafQuery(['62.01Z'], $c),
            $communes,
            static function (array $page) use (&$pages): void {
                $pages[] = $page;
            },
        );
    }

    private static function page(array $items, int $total, string $next = 'fin'): MockResponse
    {
        return new MockResponse((string) json_encode(['header' => ['total' => $total, 'curseurSuivant' => $next], 'etablissements' => $items]));
    }

    public function testPagesAreFollowedWithTheKeyInAHeaderAndNoRedirect(): void
    {
        $seen = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen[] = [$url, $options['max_redirects'], implode(' ', $options['headers'])];

            return self::page([['siret' => (string) \count($seen)]], 2, 'c' . \count($seen));
        });
        $pages = [];

        $this->search($http, $pages);

        self::assertCount(2, $pages);
        self::assertSame(0, $seen[0][1]);
        self::assertStringContainsString('X-INSEE-Api-Key-Integration: cle', $seen[0][2]);
        self::assertStringNotContainsString('cle', $seen[0][0]);
    }

    public function testNoResultIsNotAnError(): void
    {
        $pages = [];

        self::assertSame(0, $this->search(new MockHttpClient(new MockResponse('', ['http_code' => 404])), $pages));
        self::assertSame([], $pages);
    }

    public function testARateLimitIsRetried(): void
    {
        $pages = [];

        $this->search(new MockHttpClient([new MockResponse('', ['http_code' => 429]), self::page([['siret' => '1']], 1)]), $pages);

        self::assertCount(1, $pages);
    }

    public function testARefusedBatchIsSplitAndTheFaultyCommuneIsCounted(): void
    {
        $http = new MockHttpClient(static fn (string $method, string $url): MockResponse => str_contains($url, '99999')
            ? new MockResponse('', ['http_code' => 400])
            : self::page([['siret' => '1']], 1));
        $pages = [];

        self::assertSame(1, $this->search($http, $pages, ['13055', '99999']));
        self::assertCount(1, $pages);
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function failures(): iterable
    {
        yield 'clé refusée' => [new MockResponse('', ['http_code' => 401]), 'INSEE_TOKEN'];
        yield 'panne' => [new MockResponse('', ['http_code' => 503]), 'erreur 503'];
        yield 'réseau' => [new MockResponse('', ['error' => 'https://api.insee.fr/?secret=SECRET refused']), 'injoignable'];
        yield 'réponse illisible' => [new MockResponse('<html>'), 'illisible'];
    }

    #[DataProvider('failures')]
    public function testFailuresHaveAReadableMessageWithoutTechnicalDetail(MockResponse $response, string $expected): void
    {
        $pages = [];

        try {
            $this->search(new MockHttpClient($response), $pages);
            self::fail('Une erreur était attendue.');
        } catch (SireneException $e) {
            self::assertStringContainsString($expected, $e->getMessage());
            self::assertStringNotContainsString('SECRET', $e->getMessage());
        }
    }

    public function testOnlyCommunesInsideTheRadiusWithAWellFormedCodeAreKept(): void
    {
        $commune = static fn (string $code, float $lat): array => ['code' => $code, 'nom' => 'C' . $code, 'centre' => ['coordinates' => [5.0, $lat]]];
        $http = new MockHttpClient([
            new MockResponse((string) json_encode([$commune('13001', 43.0)])),
            new MockResponse((string) json_encode([$commune('13001', 43.0), $commune('13002', 44.0), $commune('1 OR *', 43.0), $commune('2A004', 43.05)])),
        ]);

        $communes = new GeoApiClient($http)->communesWithinRadius('C13001', 20, ['13']);

        self::assertSame(['13001', '2A004'], array_map(strval(...), array_keys($communes)));
    }
}
