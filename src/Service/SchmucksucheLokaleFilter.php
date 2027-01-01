<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Service;

/** Recognises complete, unambiguous catalogue queries and evaluates their indexed facts. */
final class SchmucksucheLokaleFilter
{
    private const METALS = ['silber' => 'Silber', 'gold' => 'Gold', 'platin' => 'Platin', 'palladium' => 'Palladium', 'edelstahl' => 'Edelstahl', 'titan' => 'Titan', 'messing' => 'Messing', 'bronze' => 'Bronze', 'kupfer' => 'Kupfer'];

    private const COLORS = [
        'blau' => 'blau|bläu|blue', 'grün' => 'grün|gruen|green', 'rot' => 'rot|red',
        'rosa' => 'rosa|rosé|ros[eé]|pink', 'weiß' => 'weiß|weiss|white',
        'schwarz' => 'schwarz|black', 'grau' => 'grau|grey|gray', 'violett' => 'violett|lila|purple|violet',
        'gelb' => 'gelb|yellow', 'orange' => 'orange', 'braun' => 'braun|brown',
        'türkis' => 'türkis|tuerkis|turquoise', 'farblos' => 'farblos|colorless|colourless',
    ];

    public static function parse(string $query): ?array
    {
        $query = trim(mb_strtolower(preg_replace('/\s+/u', ' ', $query) ?? $query), " \t\n\r?!.");
        $metal = '(?:silber(?:n(?:e|en|em|er|es))?|gold(?:en(?:e|en|em|er|es))?|platin|palladium|edelstahl|titan|messing|bronze|kupfer)';
        $category = '(?:ohrstecker[n]?|ohrhänger[n]?|ohrringe?[n]?|anhänger[n]?|ringe?[n]?|ketten?|manschettenknöpfe[n]?|manschettenknopf)';
        $color = '(?:hellblau|dunkelblau|blau|grün|rot|rosa|pink|weiß|weiss|schwarz|grau|violett|lila|gelb|orange|braun|türkis|farblos)(?:e|en|em|er|es)?';
        $decoration = '(?:edelstein(?:e|en)?|stein(?:e|en)?|perle[n]?)';
        $pattern = '/^(?:(?:ich suche(?: nach)?|zeig(?:e)? mir|bitte zeig(?:e)? mir|alle) )?'
            .'(?:(?<pre>'.$metal.')\s*)?(?<category>'.$category.')'
            .'(?: (?:aus )?(?<post>'.$metal.'))?'
            .'(?: mit (?:(?:ein(?:em|er|en)?|der|dem|den|einer|einem) )?(?:(?<color>'.$color.') )?(?<decoration>'.$decoration.'))?'
            .'(?: (?<price>unter|weniger als|bis(?: zu)?|maximal|höchstens|ab|über|mehr als|mindestens) (?<amount>\d+(?:[,.]\d{1,2})?)\s*(?:€|eur|euro))?$/uD';
        if (!preg_match($pattern, $query, $match, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }
        if ($match['pre'] !== null && $match['post'] !== null) {
            return null;
        }

        $metal = $match['pre'] ?? $match['post'] ?? '';
        foreach (self::METALS as $key => $name) {
            if (str_starts_with($metal, $key)) {
                $metal = $name;
                break;
            }
        }
        $category = $match['category'];
        $categories = match (true) {
            str_starts_with($category, 'ohrstecker') => ['Ohrstecker'],
            str_starts_with($category, 'ohrhänger') => ['Ohrhänger'],
            str_starts_with($category, 'ohrring') => ['Ohrstecker', 'Ohrhänger'],
            str_starts_with($category, 'anhänger') => ['Anhänger'],
            str_starts_with($category, 'ring') => ['Ringe'],
            str_starts_with($category, 'kette') => ['Ketten'],
            default => ['Manschettenknöpfe'],
        };
        $decoration = $match['decoration'] === null ? '' : (str_starts_with($match['decoration'], 'perle') ? 'Perle' : 'Stein');
        $color = self::requestedColor($match['color'] ?? '');
        if ($match['color'] !== null && $color === '') {
            return null;
        }
        $price = ['min' => null, 'max' => null, 'minInclusive' => true, 'maxInclusive' => true, 'basis' => 'display'];
        if ($match['amount'] !== null) {
            $amount = (float) str_replace(',', '.', $match['amount']);
            if (in_array($match['price'], ['ab', 'über', 'mehr als', 'mindestens'], true)) {
                $price['min'] = $amount;
                $price['minInclusive'] = in_array($match['price'], ['ab', 'mindestens'], true);
            } else {
                $price['max'] = $amount;
                $price['maxInclusive'] = !in_array($match['price'], ['unter', 'weniger als'], true);
            }
        }

        $conditions = [implode(' oder ', $categories)];
        if ($metal !== '') {
            $conditions[] = $metal.' als Hauptmetall';
        }
        if ($decoration !== '') {
            $conditions[] = $decoration.($color !== '' ? ' mit der Farbe '.$color : ' als Besatz');
        }

        return [
            'resolvedQuery' => $query,
            'categories' => $categories,
            'price' => $price,
            'requiresSemanticMatch' => false,
            'conditions' => $conditions,
            'requiredMainMetal' => $metal,
            'requiredDecorationTypes' => $decoration === '' ? [] : [$decoration],
            'decorationColor' => $color,
            'sort' => 'relevance',
        ];
    }

    /** A null decision requires the normal semantic search. */
    public static function evaluate(array $article, array $plan): array
    {
        $properties = $article['properties'];
        $category = $article['category'] ?: self::indexedCategory($properties['schmuckart'] ?? '');
        if ($category !== '' && !in_array($category, $plan['categories'], true)) {
            return ['match' => false, 'reason' => ''];
        }
        $unknown = $category === '';
        $facts = [$category];
        if ($plan['requiredMainMetal'] !== '') {
            $metal = $properties['hauptmetall'] ?? '';
            $metalEvidence = preg_replace('/(?:silber|gold)farb\p{L}*|(?:fein|gelb|rosé|weiß|weiss)?goldplattiert|vergold\p{L}*|goldüberzug|goldauflage/iu', '', $metal) ?? $metal;
            $knownMetals = array_filter(self::METALS, static fn (string $value): bool => mb_stripos($metalEvidence, $value) !== false);
            if ($knownMetals && !in_array($plan['requiredMainMetal'], $knownMetals, true)) {
                return ['match' => false, 'reason' => ''];
            }
            if (count($knownMetals) !== 1) {
                $unknown = true;
            } else {
                $facts[] = 'Hauptmetall '.$metal;
            }
        }

        if ($plan['requiredDecorationTypes']) {
            $type = $plan['requiredDecorationTypes'][0];
            $matching = [];
            $uncertainDecoration = !isset($properties['besatz']);
            foreach ($properties['besatz'] ?? [] as $element) {
                if ($element['art'] === 'unbekannt') {
                    // Even an unidentified object cannot be a blue stone if its recorded colour is silver.
                    if (self::matchesColor($element['farbe'], $plan['decorationColor']) !== false) {
                        $uncertainDecoration = true;
                    }
                    continue;
                }
                if ($element['art'] !== $type) {
                    continue;
                }
                $colorMatches = self::matchesColor($element['farbe'], $plan['decorationColor']);
                if ($colorMatches === null) {
                    $uncertainDecoration = true;
                } elseif ($colorMatches) {
                    $matching[] = trim($element['bezeichnung'].' '.$element['farbe'], " -\t\n\r") ?: $type;
                }
            }
            if (!$matching && !$uncertainDecoration) {
                return ['match' => false, 'reason' => ''];
            }
            if (!$matching) {
                $unknown = true;
            } else {
                $facts[] = implode(', ', array_unique($matching));
            }
        }

        return ['match' => $unknown ? null : true, 'reason' => implode(' · ', array_filter($facts))];
    }

    private static function indexedCategory(string $type): string
    {
        return match (mb_strtolower(trim($type))) {
            'ohrstecker' => 'Ohrstecker',
            'ohrhänger' => 'Ohrhänger',
            'anhänger' => 'Anhänger',
            'ring', 'ringe', 'fingerring' => 'Ringe',
            'kette', 'ketten', 'halskette', 'collier' => 'Ketten',
            'manschettenknopf', 'manschettenknöpfe' => 'Manschettenknöpfe',
            default => '',
        };
    }

    private static function requestedColor(string $color): string
    {
        if ($color === '') {
            return '';
        }
        foreach (['hellblau', 'dunkelblau'] as $shade) {
            if (str_starts_with($color, $shade)) {
                return $shade;
            }
        }
        foreach (self::COLORS as $name => $aliases) {
            if (preg_match('/^(?:'.$aliases.')/u', $color)) {
                return $name;
            }
        }

        return '';
    }

    private static function matchesColor(string $actual, string $requested): ?bool
    {
        if ($requested === '') {
            return true;
        }
        $actual = mb_strtolower($actual);
        if ($actual === '' || preg_match('/unbekannt|unklar|nicht eindeutig|variabel|nicht erkennbar|nicht bestimmbar/u', $actual)) {
            return null;
        }
        if (in_array($requested, ['hellblau', 'dunkelblau'], true)) {
            $pattern = $requested === 'hellblau' ? '/hell[\s-]*blau|light[\s-]*blue|sky[\s-]*blue/u' : '/dunkel[\s-]*blau|dark[\s-]*blue|navy/u';
            if (preg_match($pattern, $actual)) {
                return true;
            }
            if (preg_match('/blau|bläu|blue/u', $actual)) {
                return null;
            }
        } elseif (preg_match('/(?:'.self::COLORS[$requested].')/u', $actual)) {
            return true;
        }
        foreach (self::COLORS as $aliases) {
            if (preg_match('/(?:'.$aliases.')/u', $actual)) {
                return false;
            }
        }
        if (preg_match('/silberfarben|goldfarben|metallfarben|messingfarben|bronzefarben/u', $actual)) {
            return false;
        }

        return null;
    }
}
