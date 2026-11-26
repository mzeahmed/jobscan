<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Entity\CompanyContact;
use App\Prospecting\CompanyNature;
use App\Entity\OutreachStatusChange;
use App\Prospecting\Contact\ContactData;
use App\Prospecting\Contact\ContactSource;
use App\Tests\Integration\WebTestCaseBase;
use App\Prospecting\Contact\ContactPrivacy;

final class ProspectingOutreachApiTest extends WebTestCaseBase
{
    private string $token = '';
    private string $directory = '';
    private int $company = 0;
    private int $contact = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/jobscan-outreach-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory . '/prospecting.yaml', <<<'YAML'
            search: {point_reference: Marseille, departments: ["13"]}
            templates:
              subject: "Candidature {poste}"
              body: "{salutation},\n\n{accroche}\n\n{denomination}\n{mon_nom}"
            YAML);
        $this->restartWithEnvironment('JOBSCAN_PROFILE_DIR', $this->directory);
        $this->restartWithEnvironment('PROSPECTING_ENABLED', 'true');
        $this->client->request('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(['username' => 'admin', 'password' => self::PASSWORD]));
        $this->token = $this->json()['data']['access_token'];
        $this->client->getCookieJar()->clear();

        $company = new Company('12345678900012', '123456789', 'Alpha', CompanyNature::Company, new \DateTimeImmutable());
        $contact = new CompanyContact($company, new ContactData('Camille', 'Dupont', null, 'camille@exemple.fr'), ContactSource::Manual, new \DateTimeImmutable('-2 years'));
        $this->entityManager->persist($company);
        $this->entityManager->persist($contact);
        $this->entityManager->flush();
        $this->company = (int) $company->getId();
        $this->contact = (int) $contact->getId();
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/prospecting.yaml');
        rmdir($this->directory);
        parent::tearDown();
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

    private function draft(?int $contact = null): int
    {
        self::assertSame(201, $this->send('POST', '/companies/' . $this->company . '/outreach', ['role' => 'Développeur', 'contact_id' => $contact]), (string) $this->client->getResponse()->getContent());

        return (int) $this->json()['data']['outreach']['id'];
    }

    private function total(string $class): int
    {
        return $this->entityManager->getRepository($class)->count([]);
    }

    public function testEveryRouteRequiresAToken(): void
    {
        foreach ([['GET', '/outreach'], ['GET', '/outreach/1'], ['PATCH', '/outreach/1'], ['DELETE', '/outreach/1'], ['POST', '/outreach/1/status'], ['POST', '/companies/1/outreach'], ['POST', '/companies/1/hook']] as [$method, $path]) {
            self::assertSame(401, $this->send($method, $path, [], authenticated: false), $method . ' ' . $path);
        }
    }

    public function testADraftRendersTheTemplatesAndSendsNothing(): void
    {
        $this->draft($this->contact);
        $outreach = $this->json()['data']['outreach'];

        self::assertSame(['Candidature Développeur', "Bonjour Camille,\n\nAlpha\n[Votre nom]\n", 'draft', true], [$outreach['subject'], $outreach['body'], $outreach['status']['value'], $outreach['editable']]);
        self::assertSame(['draft'], array_column(array_column($outreach['history'], 'to'), 'value'));
        self::assertSame(409, $this->send('POST', '/companies/' . $this->company . '/outreach', ['role' => 'Autre', 'contact_id' => $this->contact]));
        self::assertSame(422, $this->send('POST', '/companies/' . $this->company . '/outreach', ['role' => '']));
        self::assertSame(422, $this->send('POST', '/companies/' . $this->company . '/outreach', ['role' => 'x', 'contact_id' => 999]));
    }

    public function testADraftIsEditedOrRegeneratedThenFrozenOnceDeclaredSent(): void
    {
        $id = $this->draft($this->contact);

        self::assertSame(200, $this->send('PATCH', '/outreach/' . $id, ['body' => "Mon texte\n", 'channel' => 'email', 'notes' => 'n']));
        self::assertSame("Mon texte\n", $this->json()['data']['outreach']['body']);
        self::assertSame(200, $this->send('PATCH', '/outreach/' . $id, ['hook' => 'Une accroche.', 'regenerate' => true]));
        self::assertStringContainsString('Une accroche.', $this->json()['data']['outreach']['body']);
        self::assertSame(422, $this->send('PATCH', '/outreach/' . $id, ['subject' => '']));
        self::assertSame(422, $this->send('PATCH', '/outreach/' . $id, ['cv' => 'inconnu', 'status' => 'applied']));

        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/status', ['status' => 'interview']));
        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/status', ['status' => 'applied', 'at' => '2999-01-01']));
        $day = new \DateTimeImmutable('-3 days')->format('Y-m-d');
        self::assertSame(200, $this->send('POST', '/outreach/' . $id . '/status', ['status' => 'applied', 'at' => $day, 'note' => 'Depuis ma messagerie']));
        $sent = $this->json()['data']['outreach'];

        self::assertSame([$day, false, 'Depuis ma messagerie'], [substr((string) $sent['sent_at'], 0, 10), $sent['editable'], $sent['history'][1]['note']]);
        self::assertSame(409, $this->send('PATCH', '/outreach/' . $id, ['body' => 'Réécrit']));
        self::assertSame(409, $this->send('DELETE', '/outreach/' . $id));
        self::assertSame(200, $this->send('PATCH', '/outreach/' . $id, ['notes' => 'Après coup']));
    }

    public function testAFollowUpIsProposedThenPlannedCompletedOrCancelledByYou(): void
    {
        $id = $this->draft($this->contact);
        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'plan', 'at' => '2999-01-01']), 'Pas avant l\'envoi déclaré.');
        $this->send('POST', '/outreach/' . $id . '/status', ['status' => 'applied']);
        $sent = $this->json()['data']['outreach'];

        self::assertSame([null, 0, 2, null], [$sent['follow_up_at'], $sent['follow_up']['count'], $sent['follow_up']['max'], $sent['follow_up']['blocked_reason']]);
        self::assertSame(new \DateTimeImmutable('+5 days')->format('Y-m-d'), $sent['follow_up']['proposed']);
        self::assertSame('Relance — Développeur', $sent['follow_up']['message']['subject']);
        self::assertStringContainsString('Bonjour Camille', $sent['follow_up']['message']['body']);

        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'plan', 'at' => 'demain']));
        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'plan', 'at' => '2000-01-01']));
        self::assertSame(422, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'envoyer']));
        self::assertSame(409, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'done']));

        self::assertSame(200, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'plan', 'at' => '2999-01-01']));
        self::assertSame('2999-01-01', $this->json()['data']['outreach']['follow_up_at']);
        self::assertSame(200, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'cancel']));
        self::assertNull($this->json()['data']['outreach']['follow_up_at']);
        $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'plan', 'at' => '2999-01-01']);
        self::assertSame(200, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'done']));
        self::assertSame(1, $this->json()['data']['outreach']['follow_up']['count']);
        self::assertSame(401, $this->send('POST', '/outreach/' . $id . '/follow-up', ['action' => 'done'], authenticated: false));
    }

    public function testADraftCanBeDeletedWithItsHistory(): void
    {
        $id = $this->draft();

        self::assertSame(200, $this->send('DELETE', '/outreach/' . $id));

        self::assertSame([0, 0], [$this->total(Outreach::class), $this->total(OutreachStatusChange::class)]);
    }

    public function testErasingAContactDropsItsDraftsAndKeepsSentLettersWithoutTheLink(): void
    {
        $sent = $this->draft($this->contact);
        $this->send('POST', '/outreach/' . $sent . '/status', ['status' => 'applied']);
        $this->draft($this->contact);

        $this->send('GET', '');
        self::getContainer()->get(ContactPrivacy::class)->erase('camille@exemple.fr');
        $this->entityManager->clear();

        self::assertSame(1, $this->total(Outreach::class));
        self::assertNull($this->entityManager->find(Outreach::class, $sent)?->getContact());
        self::assertSame(0, $this->total(CompanyContact::class));
    }

    public function testAContactYouWroteToIsNotPurgedAutomatically(): void
    {
        $sent = $this->draft($this->contact);
        $privacy = self::getContainer()->get(ContactPrivacy::class);
        self::assertSame(1, $privacy->purge(365, true), 'Un brouillon ne protège pas.');

        $this->send('POST', '/outreach/' . $sent . '/status', ['status' => 'applied']);

        self::assertSame(0, $privacy->purge(365, true));
    }

    public function testForgettingAnEstablishmentRemovesItsOutreach(): void
    {
        $this->draft($this->contact);

        self::getContainer()->get(ContactPrivacy::class)->forgetEstablishment('12345678900012');

        self::assertSame([0, 0, 0], [$this->total(Outreach::class), $this->total(OutreachStatusChange::class), $this->total(Company::class)]);
    }

    public function testMissingTemplatesAreReportedInReadableWords(): void
    {
        unlink($this->directory . '/prospecting.yaml');

        self::assertSame(422, $this->send('POST', '/companies/' . $this->company . '/outreach', ['role' => 'x']));
        self::assertStringContainsString('prospecting.yaml', $this->json()['data']['message']);
        touch($this->directory . '/prospecting.yaml');
    }
}
