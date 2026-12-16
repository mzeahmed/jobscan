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

    public function testTheEnvironmentOverridesTheSearchAreaOfTheFile(): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', self::VALID);

        $settings = new ProspectingSettingsLoader($this->directory, 'Rosny-sous-Bois', '35', '75, 93,94')->load();

        self::assertSame('Rosny-sous-Bois', $settings->pointReference);
        self::assertSame(35.0, $settings->radiusKm);
        self::assertSame(['75', '93', '94'], $settings->departments);
    }

    public function testEmptyEnvironmentValuesLeaveTheFileInCharge(): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', self::VALID);

        $settings = new ProspectingSettingsLoader($this->directory, '', ' ', ' , ')->load();

        self::assertSame('Marseille', $settings->pointReference);
        self::assertSame(['13'], $settings->departments);
        self::assertSame(20.0, $settings->radiusKm);
    }

    public function testTheEnvironmentCanReplaceTheWholeSearchSection(): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', "templates: {subject: \"Candidature {poste}\", body: \"{salutation}, {denomination} {accroche} {mon_nom}\"}\n");

        $settings = new ProspectingSettingsLoader($this->directory, 'Paris', '', '75')->load();

        self::assertSame('Paris', $settings->pointReference);
        self::assertSame(['75'], $settings->departments);
    }

    public function testAnInvalidEnvironmentValueIsRefusedWithoutEchoingIt(): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', self::VALID);

        try {
            new ProspectingSettingsLoader($this->directory, '', 'abc', '')->load();
            self::fail('Un rayon non numérique doit être refusé.');
        } catch (InvalidSettingsException $e) {
            self::assertStringNotContainsString('abc', $e->getMessage());
        }
    }

    public function testTheVersionedExampleIsValid(): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', (string) file_get_contents(\dirname(__DIR__, 3) . '/config/profile/prospecting.example.yaml'));

        $settings = new ProspectingSettingsLoader($this->directory, 'Paris', '', '75,92')->load();

        self::assertSame(['75', '92'], $settings->departments);
        self::assertSame(20.0, $settings->radiusKm);
    }

    public function testTheVersionedExampleHoldsNoSearchArea(): void
    {
        $example = (string) file_get_contents(\dirname(__DIR__, 3) . '/config/profile/prospecting.example.yaml');

        self::assertDoesNotMatchRegularExpression('/^\s*(point_reference|radius_km|departments)\s*:/m', $example);
    }

    public function testAMissingSearchAreaNamesTheVariablesToSet(): void
    {
        $this->expectException(InvalidSettingsException::class);
        $this->expectExceptionMessage('PROSPECTING_REFERENCE_CITY');

        $this->load("templates: {subject: \"Candidature {poste}\", body: \"{salutation}, {denomination} {accroche} {mon_nom}\"}\n");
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
