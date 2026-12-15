<?php

declare(strict_types=1);

namespace App\Prospecting\Config;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/** Schéma de `prospecting.yaml`. Aucun message d'erreur ne reproduit une valeur saisie. */
final class ProspectingConfiguration implements ConfigurationInterface
{
    /** Variables acceptées dans l'objet et le corps. */
    public const array VARIABLES = ['salutation', 'denomination', 'poste', 'accroche', 'mon_nom'];

    public const string FOLLOW_UP_SUBJECT = 'Relance — {poste}';
    public const string FOLLOW_UP_BODY = "{salutation},\n\nJe me permets de revenir vers vous au sujet de ma candidature au poste de {poste} au sein de {denomination}.\n\nCordialement,\n{mon_nom}";

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('prospecting');
        $root = $tree->getRootNode();
        $children = $root->children();

        $search = $children->arrayNode('search')->isRequired()->children();
        $search->scalarNode('point_reference')->isRequired()->cannotBeEmpty()
            ->validate()->ifTrue(static fn (mixed $v): bool => !is_string($v) || trim($v) === '')->thenInvalid('Nom de commune attendu.')->end()
        ->end();
        $search->floatNode('radius_km')->defaultValue(20.0)->min(1)->max(200)->end();
        $search->arrayNode('departments')->isRequired()->requiresAtLeastOneElement()
            ->scalarPrototype()
                ->validate()->ifTrue(static fn (mixed $v): bool => !is_string($v) || preg_match('/^(\d{2}|2[AB]|9[78]\d)$/', $v) !== 1)
                    ->thenInvalid('Code de département attendu, entre guillemets (ex. "13", "2A", "971").')->end()
            ->end()
        ->end();
        $search->arrayNode('naf_codes')
            ->scalarPrototype()
                ->validate()->ifTrue(static fn (mixed $v): bool => !is_string($v) || preg_match('/^\d{2}\.\d{2}[A-Z]$/', $v) !== 1)
                    ->thenInvalid('Code NAF attendu au format 62.01Z.')->end()
            ->end()
        ->end();
        $search->booleanNode('include_town_halls')->defaultTrue()->end();
        $search->booleanNode('include_associations')->defaultTrue()->end();

        $templates = $children->arrayNode('templates')->isRequired()->children();
        $defaults = ['follow_up_subject' => self::FOLLOW_UP_SUBJECT, 'follow_up_body' => self::FOLLOW_UP_BODY];
        foreach (['subject', 'body', 'follow_up_subject', 'follow_up_body'] as $name) {
            $node = $templates->scalarNode($name);
            isset($defaults[$name]) ? $node->defaultValue($defaults[$name]) : $node->isRequired();
            $node->cannotBeEmpty()
                ->validate()->ifTrue(static fn (mixed $v): bool => !is_string($v) || self::unknownVariables($v) !== [])
                    ->thenInvalid('Variable inconnue. Acceptées : {' . implode('}, {', self::VARIABLES) . '}.')->end()
            ->end();
        }

        $travel = $children->arrayNode('travel')->addDefaultsIfNotSet()->children();
        $travel->scalarNode('origin')->defaultNull()
            ->validate()->ifTrue(static fn (mixed $v): bool => $v !== null && (!is_string($v) || mb_strlen(trim($v)) < 3 || mb_strlen($v) > 200))
                ->thenInvalid('Adresse ou commune attendue (3 à 200 caractères).')->end()
        ->end();

        $followUp = $children->arrayNode('follow_up')->addDefaultsIfNotSet()->children();
        $followUp->integerNode('first_delay_days')->defaultValue(5)->min(1)->max(90)->end();
        $followUp->integerNode('second_delay_days')->defaultValue(7)->min(1)->max(90)->end();
        $followUp->integerNode('max')->defaultValue(2)->min(0)->max(2)->end();

        return $tree;
    }

    /** @return list<string> */
    private static function unknownVariables(string $template): array
    {
        preg_match_all('/\{([a-zA-Z_]+)\}/', $template, $matches);

        return array_values(array_diff($matches[1], self::VARIABLES));
    }
}
