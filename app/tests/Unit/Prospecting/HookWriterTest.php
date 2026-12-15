<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use App\Entity\Company;
use App\Assistant\DraftGuard;
use App\Assistant\PrivacyGate;
use App\Profile\ProfileLoader;
use PHPUnit\Framework\TestCase;
use App\Profile\ProfileRegistry;
use App\Prospecting\CompanyNature;
use App\AI\Provider\LLMClientInterface;
use App\Prospecting\Outreach\HookWriter;
use App\AI\Extraction\PromptInjectionDetector;
use PHPUnit\Framework\Attributes\DataProvider;

final class HookWriterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/jobscan-hook-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory . '/candidate.yaml', "identity: {full_name: Alex Durand, email: alex@exemple.fr}\nskills: [PHP, Symfony]\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/candidate.yaml');
        rmdir($this->directory);
    }

    private function writer(LLMClientInterface $llm, bool $local = true, bool $allowRemote = false): HookWriter
    {
        $gate = new PrivacyGate('ollama', ['ollama' => $local ? 'http://localhost:11434/v1' : 'https://llm.example/v1'], $allowRemote);

        return new HookWriter($llm, $gate, new DraftGuard(new PromptInjectionDetector()), new ProfileRegistry(new ProfileLoader($this->directory)), ['php', 'java']);
    }

    private function company(): Company
    {
        return new Company('12345678900012', '123456789', 'Alpha', CompanyNature::Company, new \DateTimeImmutable(), commune: 'Marseille', nafCode: '62.01Z');
    }

    private function llm(?string $answer): LLMClientInterface
    {
        $llm = new class () extends \stdClass implements LLMClientInterface {
            public ?string $answer = null;
            public int $calls = 0;
            public string $received = '';

            public function analyze(string $systemPrompt, string $userText): ?string
            {
                ++$this->calls;
                $this->received = $userText;

                return $this->answer;
            }
        };
        $llm->answer = $answer;

        return $llm;
    }

    public function testAnAcceptableProposalIsReturnedAndNothingPersonalIsSent(): void
    {
        $llm = $this->llm('{"hook": "Votre activité de programmation informatique rejoint mon travail en PHP et Symfony."}');

        $result = $this->writer($llm)->write($this->company(), 'Développeur');

        self::assertNotNull($result['hook']);
        self::assertStringNotContainsString('Alex', $llm->received);
        self::assertStringNotContainsString('alex@exemple.fr', $llm->received);
        self::assertStringContainsString('Programmation informatique', $llm->received);
    }

    /** @return iterable<string, array{string}> */
    public static function inventions(): iterable
    {
        yield 'compétence non déclarée' => ['{"hook": "Je maîtrise Java et PHP."}'];
        yield 'chiffre inventé' => ['{"hook": "Vos 40 clients m\'impressionnent."}'];
        yield 'lien' => ['{"hook": "Voir https://exemple.fr"}'];
        yield 'vide' => ['{"hook": ""}'];
        yield 'illisible' => ['Bonjour !'];
    }

    #[DataProvider('inventions')]
    public function testAnythingNotInTheFactsIsRefused(string $answer): void
    {
        self::assertNull($this->writer($this->llm($answer))->write($this->company(), 'Développeur')['hook']);
    }

    public function testTheNameOfASoleTraderNeverGoesToARemoteEngine(): void
    {
        $company = new Company('12345678900012', '123456789', 'Camille Martin', CompanyNature::Company, new \DateTimeImmutable(), commune: 'Marseille', legalCategory: '1000');

        $remote = $this->llm('{"hook": ""}');
        $this->writer($remote, local: false, allowRemote: true)->write($company, 'Développeur');
        self::assertSame(1, $remote->calls);
        self::assertStringNotContainsString('Camille', $remote->received);

        $local = $this->llm('{"hook": ""}');
        $this->writer($local)->write($company, 'Développeur');
        self::assertStringContainsString('Camille Martin', $local->received);
    }

    public function testAnUnavailableEngineGivesNoHook(): void
    {
        self::assertNull($this->writer($this->llm(null))->write($this->company(), 'Développeur')['hook']);
    }

    public function testARemoteEngineReceivesNothingWithoutYourPermission(): void
    {
        $llm = $this->llm('{"hook": "x"}');

        $result = $this->writer($llm, local: false)->write($this->company(), 'Développeur');

        self::assertNull($result['hook']);
        self::assertSame(0, $llm->calls);
        self::assertStringContainsString('ASSISTANT_ALLOW_REMOTE_LLM', $result['note']);
    }
}
