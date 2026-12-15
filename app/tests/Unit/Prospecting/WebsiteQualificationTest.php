<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Provider\CollectionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\Qualification\WebsiteInspector;
use App\Prospecting\Qualification\QualificationScorer;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Les adresses publiques littérales évitent toute résolution DNS : rien n'est appelé sur Internet. */
final class WebsiteQualificationTest extends TestCase
{
    private const string SITE = 'https://93.184.216.34';

    /** @var list<string> */
    private array $requested = [];

    private function inspector(array $pages, array $blocked = []): WebsiteInspector
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($pages): MockResponse {
            $this->requested[] = $url;
            $body = $pages[$url] ?? null;

            return $body === null
                ? new MockResponse('', ['http_code' => 404])
                : new MockResponse($body, ['response_headers' => ['content-type: text/html; charset=utf-8']]);
        });

        return new WebsiteInspector($http, new CollectionPolicy($blocked));
    }

    public function testTheHomePageAndCareerPagesOfTheSameHostAreRead(): void
    {
        $pages = $this->inspector([
            self::SITE . '/' => '<body><script>secret()</script><p>Notre équipe de développement</p><a href="/recrutement">Jobs</a><a href="https://93.184.216.35/jobs">ailleurs</a><a href="mailto:x@y.fr">mail</a></body>',
            self::SITE . '/recrutement' => '<body>Nous cherchons un développeur PHP.</body>',
        ])->pages(self::SITE . '/');

        self::assertSame([self::SITE . '/', self::SITE . '/recrutement'], array_column($pages, 'url'));
        self::assertStringNotContainsString('secret', $pages[0]['text']);
        self::assertNotContains('https://93.184.216.35/jobs', $this->requested);
    }

    /** @return iterable<string, array{string}> */
    public static function forbidden(): iterable
    {
        yield 'boucle locale' => ['http://127.0.0.1/'];
        yield 'réseau privé' => ['http://192.168.1.10/'];
        yield 'métadonnées du nuage' => ['http://169.254.169.254/latest/'];
        yield 'IPv6 locale' => ['http://[::1]/'];
        yield 'autre port' => ['https://93.184.216.34:8443/'];
        yield 'identifiants dans l\'adresse' => ['https://user:mdp@93.184.216.34/'];
        yield 'autre protocole' => ['file:///etc/passwd'];
        yield 'domaine exclu de la collecte' => ['https://www.linkedin.com/company/x'];
    }

    #[DataProvider('forbidden')]
    public function testAForbiddenAddressIsNeverRequested(string $url): void
    {
        self::assertSame([], $this->inspector([], ['linkedin.com'])->pages($url));
        self::assertSame([], $this->requested);
    }

    public function testAHugeOrNonHtmlPageIsIgnored(): void
    {
        self::assertSame([], $this->inspector([self::SITE . '/' => str_repeat('a', 1_100_000)])->pages(self::SITE . '/'));
        $json = new WebsiteInspector(new MockHttpClient(new MockResponse('{}', ['response_headers' => ['content-type: application/json']])), new CollectionPolicy());
        self::assertSame([], $json->pages(self::SITE . '/'));
    }

    /** @return iterable<string, array{string}> */
    public static function hostileRedirects(): iterable
    {
        yield 'domaine exclu' => ['https://www.linkedin.com/company/x'];
        yield 'adresse privée' => ['http://127.0.0.1/admin'];
        yield 'nom local' => ['http://localhost/admin'];
        yield 'autre port' => ['https://93.184.216.34:8443/'];
        yield 'identifiants' => ['https://user:mdp@93.184.216.34/'];
        yield 'autre protocole' => ['file:///etc/passwd'];
    }

    #[DataProvider('hostileRedirects')]
    public function testEveryRedirectDestinationIsChecked(string $location): void
    {
        $requested = [];
        $http = new MockHttpClient(static function (string $method, string $url) use ($location, &$requested): MockResponse {
            $requested[] = $url;

            return count($requested) === 1
                ? new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: ' . $location]])
                : new MockResponse('<body>secret</body>', ['response_headers' => ['content-type: text/html']]);
        });

        self::assertSame([], new WebsiteInspector($http, new CollectionPolicy(['linkedin.com']))->pages(self::SITE . '/'));
        self::assertSame([self::SITE . '/'], $requested);
    }

    public function testTheEffectiveHostAfterARedirectDecidesWhichCareerPagesAreRead(): void
    {
        $moved = 'https://93.184.216.35';
        $http = new MockHttpClient(function (string $method, string $url) use ($moved): MockResponse {
            $this->requested[] = $url;
            $html = static fn (string $body): MockResponse => new MockResponse($body, ['response_headers' => ['content-type: text/html']]);
            $redirect = static fn (string $to): MockResponse => new MockResponse('', ['http_code' => 301, 'response_headers' => ['location: ' . $to]]);

            return match ($url) {
                self::SITE . '/' => $redirect($moved . '/'),
                $moved . '/' => $html('<body><a href="/jobs">Jobs</a><a href="/careers">Carrières</a></body>'),
                $moved . '/jobs' => $html('<body>Offres</body>'),
                // Une page carrière renvoyée vers un autre site n'est pas attribuée à l'entreprise.
                $moved . '/careers' => $redirect('https://93.184.216.36/entreprise'),
                default => $html('<body>ailleurs</body>'),
            };
        });

        $pages = new WebsiteInspector($http, new CollectionPolicy())->pages(self::SITE . '/');

        self::assertSame([$moved . '/', $moved . '/jobs'], array_column($pages, 'url'));
    }

    public function testTheScoreIsExplainedAndWeakCluesAloneStayBelowEight(): void
    {
        $scorer = new QualificationScorer();

        $strong = $scorer->score([['url' => self::SITE . '/recrutement', 'text' => 'Notre équipe de développement recrute un développeur Symfony.']], ['Symfony', 'Go'], null);
        self::assertSame(10, $strong->score);
        self::assertSame([], $strong->unknown);
        self::assertStringContainsString('Symfony', $strong->signals[array_key_last($strong->signals)]['evidence']);

        $weak = $scorer->score([['url' => self::SITE . '/', 'text' => 'DSI, intégrations, portail client, outils internes, nous rejoindre. Google.']], ['Go'], '32');
        self::assertLessThanOrEqual(7, $weak->score);
        self::assertContains('Technologie que vous maîtrisez', $weak->unknown, '« Google » ne cite pas Go.');
    }
}
