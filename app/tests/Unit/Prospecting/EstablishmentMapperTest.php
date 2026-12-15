<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Prospecting\CompanyNature;
use App\Tests\Support\SireneFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Prospecting\Sirene\EstablishmentMapper;

final class EstablishmentMapperTest extends TestCase
{
    public function testAnActiveEstablishmentIsMapped(): void
    {
        $mapped = new EstablishmentMapper()->map(SireneFixtures::establishment('12345678900012'), ['13055' => ['name' => 'Marseille', 'lat' => 43.3, 'lon' => 5.4]]);

        self::assertNotNull($mapped);
        self::assertSame(['Exemple SAS', '123456789', '10 RUE DE LA REPUBLIQUE', 'Marseille', '12', '62.01Z'], [$mapped->name, $mapped->siren, $mapped->address, $mapped->commune, $mapped->employeeRange, $mapped->nafCode]);
        self::assertSame(CompanyNature::Company, $mapped->nature);
        self::assertSame('2020-01-15', $mapped->foundedAt?->format('Y-m-d'));
    }

    public function testUnknownInformationStaysUnknown(): void
    {
        $mapped = new EstablishmentMapper()->map(['siret' => '12345678900012', 'uniteLegale' => ['denominationUniteLegale' => 'Sobre', 'trancheEffectifsUniteLegale' => 'NN']]);

        self::assertNotNull($mapped);
        self::assertSame([null, null, null, null], [$mapped->employeeRange, $mapped->commune, $mapped->nafCode, $mapped->foundedAt]);
    }

    /** @return iterable<string, array{mixed}> */
    public static function unusable(): iterable
    {
        yield 'fermé' => [SireneFixtures::establishment('12345678900012', state: 'F')];
        yield 'sans SIRET' => [['uniteLegale' => ['denominationUniteLegale' => 'X']]];
        yield 'SIRET mal formé' => [SireneFixtures::establishment('abc')];
        yield 'non diffusible' => [SireneFixtures::establishment('12345678900012', '[ND]')];
        yield 'pas un tableau' => ['texte'];
    }

    #[DataProvider('unusable')]
    public function testUnusableRecordsAreIgnored(mixed $record): void
    {
        self::assertNull(new EstablishmentMapper()->map($record));
    }
}
