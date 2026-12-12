<?php

namespace App\Articles;

/**
 * "Pe scurt": the sentences of a release that say until when, how much, who can apply and
 * where, plus the legal acts it names. Found by fixed rules and quoted word for word, so
 * every line can be checked in the text below it; nothing is rewritten or made up.
 */
final class KeyFacts
{
    public const LABELS = [
        'deadline' => 'Când', 'money' => 'Bani', 'who' => 'Cine', 'where' => 'Cum și unde', 'acts' => 'Acte normative',
    ];

    private const MONTHS = 'ianuarie|februarie|martie|aprilie|mai|iunie|iulie|august|septembrie|octombrie|noiembrie|decembrie';
    private const MIN = 40;
    private const MAX = 320;

    /** @return array<string, list<string>> label key => sentences (or act references) */
    public static function extract(string $text): array
    {
        $sentences = self::sentences($text);
        $date = '(\d{1,2}(\.|\s+)('.self::MONTHS.'|\d{1,2})(\.|\s+)\d{4}|\d{1,2}\s+('.self::MONTHS.'))';
        $rules = [
            'deadline' => ['/(pana (la|in)( data de)?|termen(ul)?(-| )limita|in perioada|incepand cu|intre|pana pe|cel tarziu)[^.]{0,40}'.$date.'/u', 2],
            'money' => ['/\d[\d.,]*\s*(de\s+)?(milioane|miliarde|mii|milion)?\s*(de\s+)?(euro|lei|ron)\b/u', 2, '/(buget|valoare|sprijin|alocat|maxim|pana la|cuantum|finantar|ajutor|acord|plat)/u'],
            'who' => ['/((pot|poate) (solicita|depune|beneficia|accesa|obtine|aplica)|se adreseaza|sunt eligibil|eligibili sunt|beneficiari(i)? (eligibili )?(sunt|pot))/u', 1],
            'where' => ['/(cererile (se depun|pot fi depuse|vor fi depuse)|depunerea (cererilor|proiectelor)|se depun (la|online|prin)|la centrele judetene|prin platforma|pe platforma)/u', 1],
        ];
        $facts = [];
        $used = [];
        foreach ($rules as $key => $rule) {
            foreach ($sentences as $i => $sentence) {
                if (\count($facts[$key] ?? []) >= $rule[1]) {
                    break;
                }
                $folded = Topics::fold($sentence);
                if (isset($used[$i]) || !preg_match($rule[0], $folded) || (isset($rule[2]) && !preg_match($rule[2], $folded))) {
                    continue;
                }
                $facts[$key][] = $sentence;
                $used[$i] = true;
            }
        }
        $acts = self::acts($text);
        if ($acts !== []) {
            $facts['acts'] = $acts;
        }

        return $facts;
    }

    /** @return list<string> "Hotărârea Guvernului nr. 1003/2026", without repeats */
    public static function acts(string $text): array
    {
        $kinds = 'Hotărârea Guvernului|Hotărârii Guvernului|H\.?G\.?|Ordonanța de urgență a Guvernului|Ordonanței de urgență a Guvernului|O\.?U\.?G\.?|Ordonanța Guvernului|Ordinul(?: comun)?(?: (?:al )?[A-ZĂÂÎȘȚ][\w\/.-]*)*|Ordinului(?: comun)?(?: [A-ZĂÂÎȘȚ][\w\/.-]*)*|Legea|Legii|Regulamentul(?: de punere în aplicare)? \(UE\)';
        preg_match_all('/\b('.$kinds.')\s+(nr\.?\s*)?(\d{1,5}(?:\/\d{1,5})*\/\d{4}|\d{4}\/\d{1,5})/u', $text, $m, \PREG_SET_ORDER);
        $acts = [];
        foreach ($m as $match) {
            $kind = strtr($match[1], ['Hotărârii' => 'Hotărârea', 'Ordonanței' => 'Ordonanța', 'Ordinului' => 'Ordinul', 'Legii' => 'Legea']);
            $kind = preg_match('/^H\.?G\.?$/u', $kind) ? 'Hotărârea Guvernului' : (preg_match('/^O\.?U\.?G\.?$/u', $kind) ? 'Ordonanța de urgență a Guvernului' : $kind);
            $ref = str_starts_with($kind, 'Regulamentul') ? $kind.' '.$match[3] : $kind.' nr. '.$match[3];
            $acts[$match[3]] ??= $ref;
        }

        return \array_slice(array_values($acts), 0, 4);
    }

    /** @return list<string> */
    private static function sentences(string $text): array
    {
        $out = [];
        foreach (explode("\n", $text) as $line) {
            // Quotes of officials ("„…”, a declarat …") are opinions, not facts.
            if (preg_match('/^[„"«]/u', trim($line))) {
                continue;
            }
            $parts = preg_split('/(?<=[.!?;:])\s+(?=[„"A-ZĂÂÎȘȚ0-9])/u', $line) ?: [];
            foreach ($parts as $part) {
                $part = trim($part);
                $len = mb_strlen($part);
                // A sentence ending in ":" only announces the list that follows.
                if ($len >= self::MIN && $len <= self::MAX && !str_ends_with($part, ':') && !preg_match('/a (declarat|precizat|subliniat|afirmat)/u', $part)) {
                    $out[] = rtrim($part, ';');
                }
            }
        }

        return $out;
    }
}
