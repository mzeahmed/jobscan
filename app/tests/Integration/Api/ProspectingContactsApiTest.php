<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Entity\Company;
use App\Entity\CompanyContact;
use App\Entity\ContactOpposition;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Tests\Integration\WebTestCaseBase;
use App\Prospecting\Contact\ContactPrivacy;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;

final class ProspectingContactsApiTest extends WebTestCaseBase
{
    private string $token = '';
    private int $company = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWithEnvironment('PROSPECTING_ENABLED', 'true');
        $this->client->request('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['username' => 'admin', 'password' => self::PASSWORD]));
        $this->token = $this->json()['data']['access_token'];
        $this->client->getCookieJar()->clear();

        $company = new Company('12345678900012', '123456789', 'Alpha', CompanyNature::Company, new \DateTimeImmutable());
        $this->entityManager->persist($company);
        $this->entityManager->flush();
        $this->company = (int) $company->getId();
    }

    /** @return array<mixed> */
    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function send(string $method, string $path, mixed $body = null, bool $authenticated = true): int
    {
        $server = ['CONTENT_TYPE' => 'application/json'] + ($authenticated ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token] : []);
        $this->client->request($method, '/api/v1/prospecting/companies/' . $this->company . $path, server: $server, content: $body === null ? null : (string) json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function add(array $body): int
    {
        self::assertSame(201, $this->send('POST', '/contacts', $body), (string) $this->client->getResponse()->getContent());
        $contacts = $this->json()['data']['contacts'];

        return (int) end($contacts)['id'];
    }

    private function total(string $class): int
    {
        return $this->entityManager->getRepository($class)->count([]);
    }

    public function testEveryContactRouteRequiresAToken(): void
    {
        foreach ([['POST', '/contacts'], ['PATCH', '/contacts/1'], ['DELETE', '/contacts/1'], ['POST', '/contacts/1/opposition'], ['GET', '/officers']] as [$method, $path]) {
            self::assertSame(401, $this->send($method, $path, [], authenticated: false), $method . ' ' . $path);
        }
    }

    public function testAContactIsAddedWithItsSourceAndAQualityThatFollowsTheWebsite(): void
    {
        $this->add(['first_name' => 'Camille', 'last_name' => 'Dupont', 'email' => 'camille@autre.fr']);

        $this->send('GET', '');
        $contact = $this->json()['data']['company']['contacts'][0];
        self::assertSame(['Saisi par vous', 'ok'], [$contact['source'], $contact['email_quality']['level']]);

        $this->send('PATCH', '', ['website' => 'https://alpha.example']);
        self::assertSame('warn', $this->json()['data']['company']['contacts'][0]['email_quality']['level']);
    }

    public function testInvalidOrDuplicatedContactsAreRefused(): void
    {
        $id = $this->add(['email' => 'camille@exemple.fr']);

        self::assertSame(422, $this->send('POST', '/contacts', ['role' => 'DRH']));
        self::assertSame(422, $this->send('POST', '/contacts', ['email' => 'CAMILLE+x@exemple.fr']));
        self::assertSame(422, $this->send('POST', '/contacts', ['email' => 'faux', 'linkedin_url' => 'javascript:alert(1)', 'admin' => 'x']));
        self::assertSame(['admin', 'email', 'linkedin_url'], array_keys($this->json()['data']['errors']));
        self::assertSame(422, $this->send('POST', '/contacts', ['last_name' => 'X', 'source' => 'inventée']));
        self::assertSame(1, $this->total(CompanyContact::class));

        self::assertSame(200, $this->send('PATCH', '/contacts/' . $id, ['role' => 'DRH']));
        self::assertSame(['camille@exemple.fr', 'DRH'], [$this->json()['data']['contacts'][0]['email'], $this->json()['data']['contacts'][0]['role']]);
        self::assertSame(200, $this->send('DELETE', '/contacts/' . $id));
        self::assertSame(404, $this->send('DELETE', '/contacts/' . $id));
    }

    public function testAnOpposedPersonIsErasedAndCanNeverBeAddedAgain(): void
    {
        $id = $this->add(['first_name' => 'Camille', 'last_name' => 'Dupont', 'email' => 'camille@exemple.fr']);
        $this->add(['last_name' => 'Autre', 'email' => 'autre@exemple.fr']);

        self::assertSame(200, $this->send('POST', '/contacts/' . $id . '/opposition'));

        self::assertSame(['autre@exemple.fr'], array_column($this->json()['data']['contacts'], 'email'));
        self::assertSame(422, $this->send('POST', '/contacts', ['email' => 'Camille+cv@exemple.fr']));
        self::assertArrayHasKey('email', $this->json()['data']['errors']);
        self::assertSame(422, $this->send('POST', '/contacts', ['first_name' => 'CAMILLE', 'last_name' => 'DUPONT']));
        // Ni par la modification d'une autre fiche.
        $other = (int) $this->entityManager->getRepository(CompanyContact::class)->findOneBy([])?->getId();
        self::assertSame(422, $this->send('PATCH', '/contacts/' . $other, ['email' => 'camille@exemple.fr']));
    }

    public function testTheOppositionListKeepsNoPersonalData(): void
    {
        $id = $this->add(['first_name' => 'Camille', 'last_name' => 'Dupont', 'email' => 'camille@exemple.fr']);
        $this->send('POST', '/contacts/' . $id . '/opposition');

        $rows = $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM contact_opposition');

        self::assertCount(2, $rows);
        self::assertStringNotContainsString('camille', strtolower((string) json_encode($rows)));
    }

    public function testThePrivacyCommandExportsErasesAndPurges(): void
    {
        $this->add(['last_name' => 'Dupont', 'email' => 'camille@exemple.fr']);
        $company = $this->entityManager->find(Company::class, $this->company);
        self::assertNotNull($company);
        $company->annotate(CompanyStatus::Ready, null, 'Écrire à camille@exemple.fr', new \DateTimeImmutable());
        $this->entityManager->flush();
        $tester = new CommandTester(new Application(self::$kernel)->find('app:prospecting:privacy'));

        $tester->execute(['action' => 'export', 'subject' => 'camille@exemple.fr']);
        $export = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['Dupont', 'Alpha'], [$export['contacts'][0]['last_name'], $export['company_notes'][0]['company']]);

        self::assertSame(1, self::getContainer()->get(ContactPrivacy::class)->purge(30, true, new \DateTimeImmutable('+31 days')));
        self::assertSame(0, self::getContainer()->get(ContactPrivacy::class)->purge(30, true));
        self::assertSame(Command::INVALID, $tester->execute(['action' => 'purge', '--days' => '5']));

        self::assertSame(Command::FAILURE, $tester->execute(['action' => 'erase', 'subject' => 'camille@exemple.fr'], ['interactive' => false]));
        self::assertSame(1, $this->total(CompanyContact::class), 'Sans confirmation, rien n\'est effacé.');
        self::assertSame(Command::SUCCESS, $tester->execute(['action' => 'oppose', 'subject' => 'camille@exemple.fr', '--force' => true]));
        self::assertSame(0, $this->total(CompanyContact::class));
        self::assertGreaterThan(0, $this->total(ContactOpposition::class));
        self::assertSame(422, $this->send('POST', '/contacts', ['email' => 'camille@exemple.fr']));
    }

    public function testForgettingAnEstablishmentRemovesItsContactsToo(): void
    {
        $this->add(['email' => 'camille@exemple.fr']);

        self::getContainer()->get(ContactPrivacy::class)->forgetEstablishment('12345678900012');

        self::assertSame([0, 0], [$this->total(Company::class), $this->total(CompanyContact::class)]);
    }
}
