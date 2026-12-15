<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Health\HealthService;
use App\Entity\ProspectingRun;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Analytics\AnalyticsService;
use App\Tracking\ApplicationStatus;
use App\Entity\OutreachStatusChange;
use App\Repository\CompanyRepository;
use App\Prospecting\Sirene\RegistrySearch;
use App\Tests\Integration\WebTestCaseBase;
use App\Prospecting\Contact\ContactPrivacy;
use App\Prospecting\Qualification\Qualification;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ProspectingConfortTest extends WebTestCaseBase
{
    private string $token = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWithEnvironment('PROSPECTING_ENABLED', 'true');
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

    private function registry(): void
    {
        $result = ['nom_complet' => 'ALPHA CONSEIL', 'etat_administratif' => 'A', 'nature_juridique' => '5710', 'tranche_effectif_salarie' => '12', 'date_creation' => '2018-02-01',
            'siege' => ['siret' => '12345678900012', 'adresse' => '10 RUE X 13001 MARSEILLE', 'code_postal' => '13001', 'libelle_commune' => 'MARSEILLE', 'activite_principale' => '62.01Z']];
        $closed = ['nom_complet' => 'FERMÉE', 'etat_administratif' => 'C', 'siege' => ['siret' => '99999999900011']];
        self::getContainer()->set(RegistrySearch::class, new RegistrySearch(new MockHttpClient(static fn (): MockResponse => new MockResponse((string) json_encode(['results' => [$result, $closed]])))));
    }

    private function company(string $siret, CompanyNature $nature = CompanyNature::Company, ?string $range = null, ?string $notes = null): Company
    {
        $company = new Company($siret, substr($siret, 0, 9), 'C' . $siret, $nature, new \DateTimeImmutable(), employeeRange: $range);
        if ($notes !== null) {
            $company->annotate(CompanyStatus::ToContact, null, $notes, new \DateTimeImmutable());
        }

        $this->entityManager->persist($company);
        $this->entityManager->flush();

        return $company;
    }

    public function testAnEntrepriseIsAddedFromTheRegistryAfterYourChoiceAndOnlyOnce(): void
    {
        $this->registry();

        self::assertSame(422, $this->send('GET', '/registry?q=al'));
        self::assertSame(200, $this->send('GET', '/registry?q=alpha'));
        self::assertSame([['12345678900012', null]], array_map(static fn (array $i): array => [$i['siret'], $i['company_id']], $this->json()['data']['items']));
        self::assertSame(0, $this->entityManager->getRepository(Company::class)->count([]), 'La recherche n\'enregistre rien.');

        self::assertSame(201, $this->send('POST', '/companies', ['siret' => '12345678900012', 'name' => 'ignoré']));
        $company = $this->entityManager->getRepository(Company::class)->findOneBy(['siret' => '12345678900012']);
        self::assertSame(['ALPHA CONSEIL', '10 RUE X', '12'], [$company?->getName(), $company?->getAddress(), $company?->getEmployeeRange()]);
        self::assertSame(200, $this->send('POST', '/companies', ['siret' => '12345678900012']));
        self::assertSame(404, $this->send('POST', '/companies', ['siret' => '00000000000000']));
        self::assertSame(401, $this->send('GET', '/registry?q=alpha', authenticated: false));
    }

    public function testAForgottenEstablishmentCannotComeBackThroughTheRegistry(): void
    {
        $this->registry();
        self::getContainer()->get(ContactPrivacy::class)->forgetEstablishment('12345678900012');

        $this->send('GET', '/registry?q=alpha');
        self::assertSame([], $this->json()['data']['items']);
        self::assertSame(409, $this->send('POST', '/companies', ['siret' => '12345678900012']));
    }

    public function testQualificationNeedsAWebsiteAndChangingItClearsTheScore(): void
    {
        $company = $this->company('11111111100011');
        $id = (int) $company->getId();

        self::assertSame(422, $this->send('POST', '/companies/' . $id . '/qualification'));
        $this->send('PATCH', '/companies/' . $id, ['website' => 'http://127.0.0.1/']);
        self::assertSame(502, $this->send('POST', '/companies/' . $id . '/qualification'), 'Une adresse locale n\'est jamais lue.');

        $this->entityManager->find(Company::class, $id)?->qualify(new Qualification(6, [], [], 1), new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->send('PATCH', '/companies/' . $id, ['website' => 'https://autre.example']);
        self::assertNull($this->json()['data']['company']['qualification']);
    }

    public function testCleaningOnlyMarksSmallUntouchedStructuresAndDeletesNothing(): void
    {
        $small = $this->company('11111111100011', range: '01');
        $this->company('22222222200022', range: '12');
        $this->company('33333333300033');
        $this->company('44444444400044', range: '00', notes: 'suivie');
        $this->company('55555555500055', CompanyNature::TownHall, '00');
        $this->company('66666666600066', CompanyNature::Association, '01');
        $repository = self::getContainer()->get(CompanyRepository::class);

        self::assertSame(1, $repository->markTooSmall(true, new \DateTimeImmutable()));
        self::assertSame(1, $repository->markTooSmall(false, new \DateTimeImmutable()));
        $this->entityManager->clear();

        self::assertSame(CompanyStatus::OutOfScope, $this->entityManager->find(Company::class, $small->getId())?->getStatus());
        self::assertSame(1, $repository->count(['status' => CompanyStatus::OutOfScope]));
        self::assertSame(6, $repository->count([]));
    }

    public function testSpontaneousApplicationsAreASourceInAnalytics(): void
    {
        $company = $this->company('11111111100011');
        $now = new \DateTimeImmutable();
        $outreach = new Outreach($company, null, 'Développeur', 'o', 'b', null, $now->modify('-10 days'));
        $this->entityManager->persist($outreach);
        $this->entityManager->persist($outreach->transitionTo(ApplicationStatus::Applied, $now->modify('-9 days')));
        $this->entityManager->persist($outreach->transitionTo(ApplicationStatus::Interview, $now->modify('-1 day')));
        $this->entityManager->flush();

        $report = self::getContainer()->get(AnalyticsService::class)->report(null, $now);

        self::assertSame([1, 1, 1], [$report->funnel->sent, $report->funnel->responded, $report->funnel->interviews]);
        self::assertSame('candidature spontanée', $report->breakdowns['source'][0]->label);
        self::assertSame(1, $this->entityManager->getRepository(OutreachStatusChange::class)->count(['toStatus' => 'interview']));
    }

    public function testHealthWarnsWhenProspectingTasksAreNotPickedUp(): void
    {
        $this->entityManager->persist(new ProspectingRun('scan', [], new \DateTimeImmutable('-2 hours')));
        $this->entityManager->flush();

        $report = self::getContainer()->get(HealthService::class)->run(new \DateTimeImmutable());
        $check = array_find($report->checks, static fn ($c): bool => $c->name === 'prospection');

        self::assertStringContainsString('app:prospecting:work', $check->message ?? '');
    }
}
