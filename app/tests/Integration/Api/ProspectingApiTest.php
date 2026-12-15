<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Entity\Company;
use App\Entity\ProspectingRun;
use App\Prospecting\CompanyNature;
use App\Tests\Integration\WebTestCaseBase;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\WebsiteDiscovery\SearchClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ProspectingApiTest extends WebTestCaseBase
{
    private string $token = '';

    private function enable(string $enabled = 'true'): void
    {
        $this->restartWithEnvironment('PROSPECTING_ENABLED', $enabled);
        $this->client->request('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['username' => 'admin', 'password' => self::PASSWORD]));
        $this->token = $this->json()['data']['access_token'];
        $this->client->getCookieJar()->clear();
    }

    /** @return array<mixed> */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function send(string $method, string $path, mixed $body = null, bool $authenticated = true): int
    {
        $server = ['CONTENT_TYPE' => 'application/json'] + ($authenticated ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token] : []);
        $this->client->request($method, '/api/v1/prospecting' . $path, server: $server, content: $body === null ? null : (string) json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function company(string $siret, string $name, string $commune = 'Marseille'): int
    {
        $company = new Company($siret, substr($siret, 0, 9), $name, CompanyNature::Company, new \DateTimeImmutable(), commune: $commune, nafCode: '62.01Z');
        $this->entityManager->persist($company);
        $this->entityManager->flush();

        return (int) $company->getId();
    }

    public function testEveryRouteRequiresAToken(): void
    {
        $this->enable();

        foreach (['', '/companies', '/companies/1', '/runs'] as $path) {
            self::assertSame(401, $this->send('GET', $path, authenticated: false), $path);
        }

        self::assertSame(401, $this->send('POST', '/runs', ['type' => 'scan'], authenticated: false));
    }

    public function testADisabledModuleOnlySaysSo(): void
    {
        $this->enable('false');

        self::assertSame(200, $this->send('GET', ''));
        self::assertFalse($this->json()['data']['enabled']);
        self::assertSame(404, $this->send('GET', '/companies'));
        self::assertSame(404, $this->send('POST', '/runs', ['type' => 'scan']));
        self::assertSame(0, $this->entityManager->getRepository(ProspectingRun::class)->count([]));
    }

    public function testCompaniesAreFilteredAndInvalidFiltersRefused(): void
    {
        $this->enable();
        $this->company('11111111100011', 'Alpha 100% web');
        $this->company('22222222200022', 'Bêta', 'Aubagne');

        $this->send('GET', '/companies?q=100%25');
        self::assertSame(['Alpha 100% web'], array_column($this->json()['data']['items'], 'name'));

        $this->send('GET', '/companies?commune=Aubagne&page=9');
        $data = $this->json()['data'];
        self::assertSame(['Bêta'], array_column($data['items'], 'name'));
        self::assertSame(1, $data['pagination']['page']);
        self::assertSame(['Aubagne', 'Marseille'], $data['communes']);

        self::assertSame(422, $this->send('GET', '/companies?status=nimporte&sort=x'));
        self::assertSame(['status', 'sort'], array_keys($this->json()['data']['errors']));
    }

    public function testTheEmployeeFilterNeverCountsAnUnknownSizeAsLargeEnough(): void
    {
        $this->enable();
        foreach (['Inconnu' => null, 'Micro' => '01', 'Petite' => '03', 'Moyenne' => '12', 'Grande' => '41'] as $name => $range) {
            $siret = str_pad((string) crc32($name), 14, '0', STR_PAD_LEFT);
            $this->entityManager->persist(new Company($siret, substr($siret, 0, 9), $name, CompanyNature::Company, new \DateTimeImmutable(), employeeRange: $range));
        }

        $this->entityManager->flush();
        $names = function (string $employees): array {
            self::assertSame(200, $this->send('GET', '/companies?employees=' . $employees));

            return array_column($this->json()['data']['items'], 'name');
        };

        self::assertSame(['Grande', 'Moyenne', 'Petite'], $names('3'));
        self::assertSame(['Grande', 'Moyenne'], $names('10'));
        self::assertSame(['Grande'], $names('250'));
        self::assertSame(['Inconnu'], $names('unknown'));
        self::assertSame(422, $this->send('GET', '/companies?employees=7'));
    }

    public function testAQualificationRunTakesOnlyKnownBoundedParameters(): void
    {
        $this->enable();

        foreach ([['limit' => 0], ['limit' => 101], ['limit' => '10'], ['only_unqualified' => 'oui'], ['ids' => [1]]] as $invalid) {
            self::assertSame(422, $this->send('POST', '/runs', ['type' => 'qualification', ...$invalid]), (string) json_encode($invalid));
        }

        self::assertSame(401, $this->send('POST', '/runs', ['type' => 'qualification'], authenticated: false));
        self::assertSame(202, $this->send('POST', '/runs', ['type' => 'qualification', 'limit' => 10]));
        $id = $this->json()['data']['run']['id'];
        self::assertSame(409, $this->send('POST', '/runs', ['type' => 'qualification']));
        self::assertSame(200, $this->send('GET', '/runs/' . $id));
        self::assertSame('qualification', $this->json()['data']['run']['type']);
        $run = $this->entityManager->getRepository(ProspectingRun::class)->find($id);
        self::assertSame(['limit' => 10, 'only_unqualified' => true], $run?->getParameters());
    }

    public function testADisabledModuleStartsNoQualification(): void
    {
        $this->enable('false');

        self::assertSame(404, $this->send('POST', '/runs', ['type' => 'qualification']));
        self::assertSame(404, $this->send('POST', '/companies/1/qualification'));
    }

    /** @var list<string> */
    private array $searched = [];

    private function searchEngine(string $body, int $status = 200): void
    {
        $http = new MockHttpClient(function (string $method, string $url) use ($body, $status): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $this->searched[] = (string) $query['q'];

            return new MockResponse($body, ['http_code' => $status]);
        });
        static::getContainer()->set(SearchClient::class, new SearchClient($http, 'http://searx.test'));
    }

    public function testFindingAWebsiteSendsOnlyNameAndTownAndSavesNothing(): void
    {
        $this->enable();
        $id = $this->company('11111111100011', 'Alpha SAS');
        $this->send('PATCH', '/companies/' . $id, ['notes' => 'note privée', 'website' => 'https://deja-saisi.fr']);
        $this->searchEngine((string) json_encode(['results' => [['url' => 'https://alpha.fr/', 'title' => 'Alpha', 'content' => 'Marseille']]]));

        self::assertSame(200, $this->send('POST', '/companies/' . $id . '/website-candidates'));
        self::assertSame(['https://alpha.fr/'], array_column($this->json()['data']['candidates'], 'url'));
        self::assertSame(['"Alpha" Marseille'], $this->searched);

        $this->send('GET', '/companies/' . $id);
        self::assertSame('https://deja-saisi.fr', $this->json()['data']['company']['website']);
    }

    public function testTheNameOfASoleTraderIsOnlySearchedAfterConfirmation(): void
    {
        $this->enable();
        $company = new Company('22222222200022', '222222222', 'Camille Martin', CompanyNature::Company, new \DateTimeImmutable(), legalCategory: '1000');
        $this->entityManager->persist($company);
        $this->entityManager->flush();
        $path = '/companies/' . $company->getId() . '/website-candidates';

        // Le même moteur simulé doit servir les deux requêtes.
        $this->client->disableReboot();
        $this->searchEngine('{"results": []}');
        self::assertSame(422, $this->send('POST', $path));
        self::assertSame([], $this->searched);

        self::assertSame(200, $this->send('POST', $path, ['confirm_personal_name' => true]));
        self::assertSame([], $this->json()['data']['candidates']);
    }

    public function testAFailedSearchLeavesTheCompanyUsable(): void
    {
        $this->enable();
        $id = $this->company('11111111100011', 'Alpha');
        $this->searchEngine('', 500);

        self::assertSame(502, $this->send('POST', '/companies/' . $id . '/website-candidates'));
        self::assertSame(200, $this->send('PATCH', '/companies/' . $id, ['website' => 'https://alpha.fr']));
        self::assertSame(422, $this->send('PATCH', '/companies/' . $id, ['website' => 'https://user:mdp@alpha.fr']));
    }

    public function testADisabledModuleNeverCallsTheSearchEngine(): void
    {
        $this->enable('false');
        $this->searchEngine('{"results": []}');

        self::assertSame(404, $this->send('POST', '/companies/1/website-candidates'));
        self::assertSame([], $this->searched);
    }

    public function testOnlyYourOwnFieldsCanBeChanged(): void
    {
        $this->enable();
        $id = $this->company('11111111100011', 'Alpha');

        self::assertSame(200, $this->send('PATCH', '/companies/' . $id, ['status' => 'ready', 'website' => 'https://alpha.example', 'notes' => 'À voir']));
        self::assertSame(['ready', 'https://alpha.example', 'À voir'], [$this->json()['data']['company']['status']['value'], $this->json()['data']['company']['website'], $this->json()['data']['company']['notes']]);

        self::assertSame(422, $this->send('PATCH', '/companies/' . $id, ['website' => 'javascript:alert(1)', 'name' => 'Pirate']));
        self::assertSame(['name', 'website'], array_keys($this->json()['data']['errors']));
        $this->send('GET', '/companies/' . $id);
        self::assertSame(['Alpha', 'https://alpha.example'], [$this->json()['data']['company']['name'], $this->json()['data']['company']['website']]);

        self::assertSame(404, $this->send('GET', '/companies/999'));
    }

    public function testAScanIsQueuedOnlyOnce(): void
    {
        $this->enable();

        self::assertSame(202, $this->send('POST', '/runs', ['type' => 'scan']));
        $id = $this->json()['data']['run']['id'];
        self::assertSame(409, $this->send('POST', '/runs', ['type' => 'scan']));
        self::assertSame(422, $this->send('POST', '/runs', ['type' => 'autre']));

        $this->send('GET', '/runs');
        self::assertSame([['queued', $id]], array_map(static fn (array $r): array => [$r['status'], $r['id']], $this->json()['data']['items']));
        self::assertSame(200, $this->send('GET', '/runs/' . $id));
    }
}
