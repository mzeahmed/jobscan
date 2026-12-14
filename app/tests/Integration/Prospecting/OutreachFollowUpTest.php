<?php

declare(strict_types=1);

namespace App\Tests\Integration\Prospecting;

use App\Entity\Company;
use Psr\Log\NullLogger;
use App\Entity\Outreach;
use App\Telegram\TelegramBot;
use App\Entity\CompanyContact;
use App\Telegram\UpdateHandler;
use App\Repository\JobRepository;
use App\Prospecting\CompanyNature;
use App\Reminder\OutreachReminder;
use App\Telegram\UpdateAuthorizer;
use Doctrine\ORM\Tools\SchemaTool;
use App\Tracking\ApplicationStatus;
use App\Tracking\ApplicationManager;
use App\Notification\TelegramNotifier;
use App\Repository\JobMatchRepository;
use App\Repository\OutreachRepository;
use App\Prospecting\Contact\ContactData;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ApplicationRepository;
use App\Prospecting\Contact\ContactSource;
use App\Prospecting\Contact\ContactPrivacy;
use App\Prospecting\Outreach\FollowUpPolicy;
use App\Tracking\InvalidApplicationException;
use App\Notification\TelegramMessageFormatter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OutreachFollowUpTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private \DateTimeImmutable $now;
    /** @var list<array<string, mixed>> */
    private array $telegram = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->now = new \DateTimeImmutable('2026-03-10 09:00:00');
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);
    }

    private function client(): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->telegram[] = json_decode((string) $options['body'], true, flags: JSON_THROW_ON_ERROR);

            return new MockResponse('{"ok":true}');
        });
    }

    private function reminder(bool $enabled = true): OutreachReminder
    {
        return new OutreachReminder(self::getContainer()->get(OutreachRepository::class), new TelegramNotifier($this->client(), new NullLogger(), 'token', '4242', 1, 0), new NullLogger(), $enabled);
    }

    private function policy(): FollowUpPolicy
    {
        return self::getContainer()->get(FollowUpPolicy::class);
    }

    private function sent(CompanyNature $nature = CompanyNature::Company, string $siret = '12345678900012'): Outreach
    {
        $company = new Company($siret, substr($siret, 0, 9), 'Alpha', $nature, $this->now);
        $contact = new CompanyContact($company, new ContactData('Camille', 'Dupont', null, 'camille@exemple.fr'), ContactSource::Manual, $this->now);
        $outreach = new Outreach($company, $contact, 'Développeur', 'Objet', 'Corps', null, $this->now->modify('-10 days'));
        $this->entityManager->persist($company);
        $this->entityManager->persist($contact);
        $this->entityManager->persist($outreach);
        $this->entityManager->persist($outreach->transitionTo(ApplicationStatus::Applied, $this->now->modify('-8 days')));
        $this->entityManager->flush();

        return $outreach;
    }

    public function testNothingIsPlannedUntilYouSayIt(): void
    {
        $outreach = $this->sent();

        self::assertNull($outreach->getFollowUpAt());
        self::assertSame('2026-03-10', $this->policy()->proposedDate($outreach, $this->now)?->format('Y-m-d'), 'J+5 est passé : aujourd\'hui.');
        self::assertSame(0, $this->reminder()->send($this->now->modify('+30 days'))->due);
    }

    public function testADueFollowUpIsRemindedOnceWithoutAnyContactData(): void
    {
        $outreach = $this->sent();
        $this->policy()->plan($outreach, $this->now->modify('-1 day'), $this->now);
        $this->entityManager->flush();

        self::assertSame(0, $this->reminder(enabled: false)->send($this->now)->due);
        self::assertSame(1, $this->reminder()->send($this->now)->sent);
        $this->entityManager->flush();
        self::assertSame(0, $this->reminder()->send($this->now->modify('+1 day'))->due);

        self::assertCount(1, $this->telegram);
        self::assertStringContainsString('Alpha', $this->telegram[0]['text']);
        self::assertStringNotContainsString('Camille', $this->telegram[0]['text']);
        self::assertStringNotContainsString('exemple.fr', $this->telegram[0]['text']);
        $id = (int) $outreach->getId();
        self::assertSame(['R' . $id, 'P' . $id, 'Q' . $id], array_column($this->telegram[0]['reply_markup']['inline_keyboard'][0], 'callback_data'));
    }

    public function testASoleTraderIsNotNamedInTelegram(): void
    {
        $outreach = $this->sent();
        $company = new Company('55555555500011', '555555555', 'Jeanne Petit', CompanyNature::Company, $this->now, legalCategory: '1000');
        $solo = new Outreach($company, null, 'Développeur', 'Objet', 'Corps', null, $this->now->modify('-10 days'));
        $this->entityManager->persist($company);
        $this->entityManager->persist($solo);
        $this->entityManager->persist($solo->transitionTo(ApplicationStatus::Applied, $this->now->modify('-8 days')));
        $this->policy()->plan($solo, $this->now, $this->now);
        $this->entityManager->flush();

        self::assertSame(1, $this->reminder()->send($this->now)->sent);

        self::assertStringNotContainsString('Jeanne', $this->telegram[0]['text']);
        self::assertStringContainsString('Entrepreneur individuel (démarche n° ' . $solo->getId() . ')', $this->telegram[0]['text']);
        self::assertNull($outreach->getFollowUpRemindedAt());
    }

    public function testAFailedReminderIsNotMarkedAndIsRetried(): void
    {
        $outreach = $this->sent();
        $this->policy()->plan($outreach, $this->now, $this->now);
        $this->entityManager->flush();
        $down = new OutreachReminder(self::getContainer()->get(OutreachRepository::class), new TelegramNotifier(new MockHttpClient(new MockResponse('', ['http_code' => 500])), new NullLogger(), 'token', '4242', 1, 0), new NullLogger(), true);

        self::assertSame(0, $down->send($this->now)->sent);
        self::assertNull($outreach->getFollowUpRemindedAt());
        self::assertSame(1, $this->reminder()->send($this->now)->sent);
    }

    public function testARecordedResponseStopsTheFollowUps(): void
    {
        $outreach = $this->sent();
        $this->policy()->plan($outreach, $this->now, $this->now);
        $this->entityManager->persist($outreach->transitionTo(ApplicationStatus::Interview, $this->now));
        $this->entityManager->flush();

        self::assertNull($outreach->getFollowUpAt());
        self::assertSame(0, $this->reminder()->send($this->now->modify('+30 days'))->due);
        $this->expectException(InvalidApplicationException::class);
        $this->policy()->plan($outreach, $this->now->modify('+2 days'), $this->now);
    }

    public function testTwoFollowUpsAtMostAndNoneForATownHall(): void
    {
        $outreach = $this->sent();
        foreach ([1, 2] as $round) {
            $this->policy()->plan($outreach, $this->now, $this->now);
            $this->entityManager->persist($outreach->completeFollowUp($this->now));
            self::assertSame($round, $outreach->getFollowUpCount());
        }

        self::assertStringContainsString('maximal', (string) $this->policy()->blockedReason($outreach));
        self::assertStringContainsString('mairie', (string) $this->policy()->blockedReason($this->sent(CompanyNature::TownHall, '21130055300016')));
    }

    public function testTheSecondDelayCountsFromYourFirstFollowUp(): void
    {
        $outreach = $this->sent();
        $this->policy()->plan($outreach, $this->now, $this->now);
        $outreach->completeFollowUp($this->now);

        self::assertSame('2026-03-17', $this->policy()->proposedDate($outreach, $this->now)?->format('Y-m-d'));
    }

    public function testAnOppositionCancelsAndForbidsFollowUpsWhileAnErasureOnlyCancels(): void
    {
        $privacy = self::getContainer()->get(ContactPrivacy::class);
        $opposed = $this->sent();
        $this->policy()->plan($opposed, $this->now, $this->now);
        $this->entityManager->flush();

        $privacy->opposeEmail('camille@exemple.fr');

        self::assertNull($opposed->getFollowUpAt());
        self::assertStringContainsString('opposée', (string) $this->policy()->blockedReason($opposed));

        $erased = $this->sent(siret: '98765432100011');
        $this->policy()->plan($erased, $this->now, $this->now);
        $this->entityManager->flush();
        $privacy->erase('camille@exemple.fr');

        self::assertNull($erased->getFollowUpAt());
        self::assertNull($this->policy()->blockedReason($erased));
    }

    public function testTheTelegramButtonsRecordOrPostponeAndDoNothingAfterAResponse(): void
    {
        $container = self::getContainer();
        $handler = new UpdateHandler(
            new UpdateAuthorizer('4242'),
            new TelegramBot($this->client(), new NullLogger(), 'token'),
            new TelegramNotifier($this->client(), new NullLogger(), 'token', '4242', 1, 0),
            new TelegramMessageFormatter(),
            $container->get(JobRepository::class),
            $container->get(JobMatchRepository::class),
            $container->get(ApplicationRepository::class),
            $container->get(ApplicationManager::class),
            $this->entityManager,
            new NullLogger(),
            $container->get(OutreachRepository::class),
        );
        $outreach = $this->sent();
        $press = fn (string $action): array => ['callback_query' => ['id' => 'cb', 'from' => ['id' => 4242], 'data' => $action . $outreach->getId(), 'message' => ['message_id' => 5, 'chat' => ['id' => 4242]]]];
        $this->policy()->plan($outreach, $this->now, $this->now);
        $this->entityManager->flush();

        $handler->handle($press('P'), $this->now);
        self::assertSame('2026-03-13', $outreach->getFollowUpAt()?->format('Y-m-d'));
        // Un ancien bouton, alors que la nouvelle date n'est pas échue, ne consigne rien.
        $handler->handle($press('R'), $this->now);
        self::assertSame(0, $outreach->getFollowUpCount());
        $later = $this->now->modify('+4 days');
        $handler->handle($press('R'), $later);
        self::assertSame([1, null], [$outreach->getFollowUpCount(), $outreach->getFollowUpAt()]);
        $handler->handle($press('R'), $later);
        self::assertSame(1, $outreach->getFollowUpCount(), 'Un second appui ne compte pas.');
    }
}
