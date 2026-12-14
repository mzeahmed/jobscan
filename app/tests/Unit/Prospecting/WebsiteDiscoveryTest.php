<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Provider\CollectionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\WebsiteDiscovery\SearchClient;
use App\Prospecting\WebsiteDiscovery\CandidateRanker;
use App\Prospecting\WebsiteDiscovery\SearchException;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WebsiteDiscoveryTest extends TestCase
{
    /** @return array{url: string, title: string, content: string} */
    private static function hit(string $url, string $title, string $content = ''): array
    {
        return ['url' => $url, 'title' => $title, 'content' => $content];
    }

    private function ranker(): CandidateRanker
    {
        return new CandidateRanker(new CollectionPolicy(['interdit.fr']), ['exclu.fr']);
    }

    public function testHomonymsAreAllProposedAndOnlyTheRightTownIsFlagged(): void
    {
        $candidates = $this->ranker()->rank('Égérie SAS', 'Aix-en-Provence', [
            self::hit('https://www.egerie.com/contact', 'Égérie', 'Paris'),
            self::hit('https://egerie-conseil.fr/', 'Egerie Conseil', 'Installée à Aix en Provence'),
            self::hit('https://www.egerie.com/', 'Égérie, accueil'),
        ]);

        self::assertSame(['https://egerie-conseil.fr/', 'https://www.egerie.com/'], array_column($candidates, 'url'), 'Un seul candidat par domaine.');
        self::assertSame(['high', 'medium'], array_column($candidates, 'confidence'));
        self::assertNotContains('commune', $candidates[1]['reasons']);
        self::assertContains('commune', $candidates[0]['reasons']);
    }

    public function testDirectoriesNetworksTrapsAndUnrelatedPagesAreDropped(): void
    {
        $urls = [
            'https://www.societe.com/societe/alpha', 'https://fr.linkedin.com/company/alpha', 'https://www.indeed.fr/cmp/alpha',
            'https://alpha.interdit.fr/', 'https://alpha.exclu.fr/', 'https://user:mdp@alpha.fr/', 'https://alpha.fr:8443/',
            'javascript:alert(1)', 'http://127.0.0.1/alpha', 'https://localhost/alpha', 'ftp://alpha.fr/',
        ];
        $results = array_map(static fn (string $url): array => self::hit($url, 'Alpha'), $urls);
        $results[] = self::hit('https://recettes.example/', 'Gâteau au yaourt');

        self::assertSame([], $this->ranker()->rank('Alpha', 'Marseille', $results));
        self::assertSame([], $this->ranker()->rank('Alpha', 'Marseille', []));
    }

    public function testAThirdPartyPageNeverComesBeforeADomainCarryingTheName(): void
    {
        $candidates = $this->ranker()->rank('Alpha Informatique', 'Aubagne', [
            self::hit('https://media.example/', 'Alpha Informatique', 'à Aubagne'),
            self::hit('https://www.alpha.fr/metiers', 'Nos métiers'),
            self::hit('https://www.alpha.fr/equipe', 'Alpha Informatique'),
        ]);

        self::assertSame(['https://www.alpha.fr/', 'https://media.example/'], array_column($candidates, 'url'));
        self::assertSame(['medium', 'low'], array_column($candidates, 'confidence'));
    }

    public function testARecruitmentSubdomainPointsToTheMainSite(): void
    {
        $candidates = $this->ranker()->rank('Alpha', null, [self::hit('https://jobs.alpha.com/', 'Alpha'), self::hit('https://cvcatcher.alpha.com/x', 'Alpha')]);

        self::assertSame(['https://alpha.com/'], array_column($candidates, 'url'));
        self::assertNotContains('homepage', $candidates[0]['reasons']);
    }

    public function testTheSearchSendsOnlyTheQueryToYourInstance(): void
    {
        $response = new MockResponse((string) json_encode(['results' => [['url' => 'https://alpha.fr/', 'title' => 'Alpha'], ['title' => 'sans adresse']]]));
        $results = new SearchClient(new MockHttpClient($response), 'http://searx.test/')->search('"Alpha" Marseille');

        self::assertSame([self::hit('https://alpha.fr/', 'Alpha')], $results);
        self::assertStringStartsWith('http://searx.test/search?q=', $response->getRequestUrl());
        self::assertArrayNotHasKey('body', array_filter($response->getRequestOptions()));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failures(): iterable
    {
        yield 'erreur' => [new MockResponse('', ['http_code' => 429])];
        yield 'injoignable' => [new MockResponse('', ['error' => 'connexion refusée'])];
        yield 'illisible' => [new MockResponse('<html>')];
        yield 'moteurs muets' => [new MockResponse('{"results": [], "unresponsive_engines": [["qwant", "CAPTCHA"]]}')];
    }

    #[DataProvider('failures')]
    public function testAFailureIsNeverPresentedAsNoResult(MockResponse $response): void
    {
        $this->expectException(SearchException::class);

        new SearchClient(new MockHttpClient($response), 'http://searx.test')->search('Alpha');
    }
}
