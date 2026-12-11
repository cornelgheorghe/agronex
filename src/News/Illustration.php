<?php

namespace App\News;

/**
 * Picks one of our own drawings (public/img/teme) for a news story, by the
 * words in its title: the official sources give no image we may reuse.
 */
final class Illustration
{
    /** First match wins, so the narrower themes come first. */
    private const THEMES = [
        'apicultura' => '/\b(apicult|apicol|albin|miere|stup)/',
        'acvacultura' => '/\b(acvacult|pescuit|pescar|piscicol|pesti\b|pestelui)/',
        'irigatii' => '/\b(iriga|secet|desecar|canal|apa|apei)\b|\biriga/',
        'animale' => '/\b(animal|zooteh|bovin|suin|porc|ovin|caprin|vac[ia]|lapte|carn|pasari|avicol|pesta|ferm[ae] de crestere)/',
        'piata' => '/\b(targ|traditional|piat[ae]|comercializ|legum|fruct|produse|magazin)/',
        'culturi' => '/\b(cereal|grau|porumb|floarea|rapit|cultur|ingrasam|semin|semanat|recolt|fitosanit|pesticid|sol\b|teren)/',
        'fonduri' => '/\b(fond|finant|ajutor|sprijin|plat[ai]|subventi|euro|pnrr|ghid|apel|schem|investit|credit|bani|buget)/',
    ];

    public const DEFAULT = 'campie';

    public static function forTitle(string $title): string
    {
        $text = strtr(mb_strtolower($title), [
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        ]);
        foreach (self::THEMES as $theme => $pattern) {
            if (preg_match($pattern, $text)) {
                return $theme;
            }
        }

        return self::DEFAULT;
    }
}
