<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;

final class ProspectingSettingsLoaderTest extends TestCase
{
    private const string VALID = <<<'YAML'
        search: {point_reference: Marseille, departments: ["13"]}
        templates: {subject: "Candidature {poste}", body: "{salutation}, {denomination} {accroche} {mon_nom}"}
        YAML;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/jobscan-prospecting-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/prospecting.yaml');
        rmdir($this->directory);
    }

    private function load(string $yaml): mixed
    {
        file_put_contents($this->directory . '/prospecting.yaml', $yaml);

        return new ProspectingSettingsLoader($this->directory)->load();
    }

    public function testAMissingFileIsNotAnError(): void
    {
        self::assertNull(new ProspectingSettingsLoader($this->directory)->load());
    }

    public function testDefaultsApplyToWhatIsOmitted(): void
    {
        $settings = $this->load(self::VALID);

        self::assertSame(20.0, $settings->radiusKm);
        self::assertSame([], $settings->nafCodes);
        self::assertSame([5, 7, 2], [$settings->firstFollowUpDays, $settings->secondFollowUpDays, $settings->maxFollowUps]);
        // Un fichier écrit avant les relances reste valable.
        self::assertSame('Relance — {poste}', $settings->followUpSubjectTemplate);
    }

    public function testTheVersionedExampleIsValid(): void
    {
        $settings = $this->load((string) file_get_contents(\dirname(__DIR__, 3) . '/config/profile/prospecting.example.yaml'));

        self::assertSame(['13', '83'], $settings->departments);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidFiles(): iterable
    {
        yield 'département sans guillemets' => ['departments: ["13"]', 'departments: [13]', 'departments'];
        yield 'rayon hors bornes' => ['departments: ["13"]', 'departments: ["13"], radius_km: 5000', 'radius_km'];
        yield 'code NAF' => ['departments: ["13"]', 'departments: ["13"], naf_codes: ["SECRET-NAF"]', 'naf_codes'];
        yield 'variable inconnue' => ['Candidature {poste}', 'SECRET-OBJET {salaire}', 'subject'];
        yield 'clé inconnue' => ['departments: ["13"]', 'departments: ["13"], rayon: 3', 'rayon'];
    }

    #[DataProvider('invalidFiles')]
    public function testAnInvalidValueNamesTheFieldWithoutQuotingTheContent(string $from, string $to, string $field): void
    {
        try {
            $this->load(str_replace($from, $to, self::VALID));
            self::fail('Une erreur était attendue.');
        } catch (InvalidSettingsException $e) {
            self::assertStringContainsString($field, $e->getMessage());
            self::assertStringNotContainsString('SECRET', $e->getMessage());
        }
    }

    public function testBrokenYamlDoesNotQuoteTheFile(): void
    {
        $this->expectException(InvalidSettingsException::class);
        $this->expectExceptionMessage('YAML invalide');

        $this->load("search: [SECRET\n");
    }
}
