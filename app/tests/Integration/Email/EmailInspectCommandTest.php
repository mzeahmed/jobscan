<?php

declare(strict_types=1);

namespace App\Tests\Integration\Email;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Emails fictifs, enveloppant les fixtures reconstruites des parsers. */
final class EmailInspectCommandTest extends KernelTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->directory = sys_get_temp_dir() . '/jobscan-eml-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
        parent::tearDown();
    }

    private function eml(string $name, string $from, string $html): void
    {
        file_put_contents($this->directory . '/' . $name, implode("\r\n", [
            "From: Alertes <{$from}>",
            'To: moi@exemple.fr',
            'Subject: Nouvelles offres',
            'Message-ID: <' . $name . '@exemple>',
            'Date: Thu, 26 Nov 2026 09:00:00 +0100',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            quoted_printable_encode($html),
        ]));
    }

    private function inspect(array $options = []): CommandTester
    {
        $tester = new CommandTester(new Application(self::$kernel)->find('app:email:inspect'));
        $tester->execute(['path' => $this->directory, ...$options]);

        return $tester;
    }

    public function testASavedAlertShowsTheOffersItWouldProduce(): void
    {
        $this->eml('linkedin.eml', 'jobalerts-noreply@linkedin.com', (string) file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/email/linkedin_alert.html'));

        $tester = $this->inspect();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('plateforme : linkedin', $tester->getDisplay());
        self::assertStringContainsString('linkedin.com/jobs/view/', $tester->getDisplay());
        self::assertStringNotContainsString('moi@exemple.fr', $tester->getDisplay());
    }

    public function testWhenNothingIsFoundOnlyTheShapeOfTheLinksIsShown(): void
    {
        $this->eml('inconnu.eml', 'bounce-JETONSECRET@suivi.exemple.com', '<a href="https://click.exemple.com/ls/AbCdEf123456SECRET/offre?u=JETONSECRET">Voir</a>');

        $tester = $this->inspect();
        $output = $tester->getDisplay();

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('click.exemple.com/ls/{…}/offre?…', $output);
        self::assertStringNotContainsString('SECRET', $output);
    }

    public function testAFileThatIsNotAnEmailIsReported(): void
    {
        file_put_contents($this->directory . '/note.eml', 'bonjour');

        self::assertStringContainsString('Illisible', $this->inspect()->getDisplay());
    }
}
