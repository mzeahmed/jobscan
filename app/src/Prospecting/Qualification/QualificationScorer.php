<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

use App\AI\Extraction\TextMatcher;

/**
 * Score 0–10 calculé en PHP, déterministe, d'après des mots présents sur le site. Les indices faibles seuls ne dépassent
 * pas 7. Une information non trouvée est « inconnue », jamais une preuve d'absence.
 */
final class QualificationScorer
{
    /** `direct` : indice d'un besoin de développement. */
    private const array SIGNALS = [
        ['label' => 'Offre de développeur sur une page carrière', 'weight' => 5, 'direct' => true, 'career' => true, 'pattern' => '/\b(d[ée]veloppeur(?:se)?|developer|software engineer|ing[ée]nieur logiciel)\b/iu'],
        ['label' => 'Équipe logicielle ou technique', 'weight' => 4, 'direct' => true, 'pattern' => '/\b(?:[ée]quipe|team)\s+(?:software|de d[ée]veloppement|engineering|tech(?:nique)?)\b|\b(?:software|engineering)\s+team\b/iu'],
        ['label' => 'Produit logiciel ou plateforme', 'weight' => 4, 'direct' => true, 'pattern' => '/\b(?:SaaS|[ée]diteur de logiciels?|logiciel (?:m[ée]tier|de gestion)|notre (?:plateforme|application) (?:web|num[ée]rique))\b/iu'],
        ['label' => 'API ou documentation pour développeurs', 'weight' => 2, 'direct' => true, 'pattern' => '/\b(?:API (?:publique|REST)|documentation d[ée]veloppeur|github\.com)\b/iu'],
        ['label' => 'Service informatique interne', 'weight' => 2, 'direct' => false, 'pattern' => '/\b(?:DSI|direction des syst[èe]mes d.?information|[ée]quipe num[ée]rique|outils? internes?)\b/iu'],
        ['label' => 'Intégrations ou portail numérique', 'weight' => 2, 'direct' => false, 'pattern' => '/\b(?:int[ée]grations?|portail (?:client|web|num[ée]rique))\b/iu'],
        ['label' => 'Recrutement évoqué', 'weight' => 1, 'direct' => false, 'pattern' => '/\b(?:recrut(?:ement|ons)|offres? d.?emploi|nous rejoindre)\b/iu'],
    ];

    private const string STACK = 'Technologie que vous maîtrisez';

    /**
     * @param list<array{url: string, text: string}> $pages
     * @param list<string> $skills vos technologies (profil candidat)
     */
    public function score(array $pages, array $skills, ?string $employeeRange): Qualification
    {
        $signals = [];
        $direct = 0;

        foreach (self::SIGNALS as $signal) {
            foreach ($pages as $page) {
                if (($signal['career'] ?? false) && preg_match('~/(recrutement|carri[eè]res?|jobs?|careers?|nous-rejoindre)~iu', $page['url']) !== 1) {
                    continue;
                }

                if (preg_match($signal['pattern'], $page['text'], $match, PREG_OFFSET_CAPTURE) === 1) {
                    $excerpt = mb_strcut($page['text'], max(0, $match[0][1] - 80), 220);
                    $signals[] = ['label' => $signal['label'], 'weight' => $signal['weight'], 'evidence' => trim($excerpt)];
                    $direct += $signal['direct'] ? $signal['weight'] : 0;

                    break;
                }
            }
        }

        $text = implode("\n", array_column($pages, 'text'));
        $matcher = new TextMatcher($text);
        $found = array_values(array_filter($skills, $matcher->containsWord(...)));
        if ($found !== []) {
            $signals[] = ['label' => self::STACK, 'weight' => 3, 'evidence' => 'Citée(s) sur le site : ' . implode(', ', array_slice($found, 0, 6))];
            $direct += 3;
        }

        if (in_array($employeeRange, ['22', '31', '32', '41', '42', '51', '52', '53'], true)) {
            $signals[] = ['label' => 'Effectif significatif', 'weight' => 1, 'evidence' => 'Tranche d\'effectif publiée au registre.'];
        }

        $score = min($direct === 0 ? 7 : 10, array_sum(array_column($signals, 'weight')));
        $labels = array_column($signals, 'label');
        $unknown = array_values(array_diff([self::SIGNALS[0]['label'], self::SIGNALS[1]['label'], self::STACK], $labels));

        return new Qualification($score, $signals, $unknown, count($pages));
    }
}
