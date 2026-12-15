<?php

declare(strict_types=1);

namespace App\Tests\Unit\Prospecting;

use PHPUnit\Framework\TestCase;
use App\Prospecting\Outreach\MessageRenderer;
use App\Prospecting\Config\ProspectingConfiguration;

final class MessageRendererTest extends TestCase
{
    private const string BODY = "{salutation},\n\n{accroche}\n\nPoste {poste} chez {denomination}.\n\n{mon_nom}";

    public function testEveryDeclaredVariableIsReplaced(): void
    {
        $template = implode(' ', array_map(static fn (string $v): string => '{' . $v . '}', ProspectingConfiguration::VARIABLES));

        $text = new MessageRenderer()->body($template, 'Camille', 'Alpha', 'Développeur', 'Accroche.', 'Alex Durand');

        self::assertSame("Bonjour Camille Alpha Développeur Accroche. Alex Durand\n", $text);
    }

    public function testNothingIsInventedWhenInformationIsMissing(): void
    {
        $text = new MessageRenderer()->body(self::BODY, null, 'Alpha', 'Développeur', null, null);

        self::assertSame("Madame, Monsieur,\n\nPoste Développeur chez Alpha.\n\n[Votre nom]\n", $text);
    }

    public function testAValueLookingLikeAVariableIsNotSubstitutedAndTheSubjectIsOneLine(): void
    {
        $renderer = new MessageRenderer();

        self::assertSame('Alpha {mon_nom}', $renderer->subject("{denomination}\n", null, 'Alpha {mon_nom}', 'x', null, 'SECRET'));
    }
}
