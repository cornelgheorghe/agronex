<?php

namespace App\Community;

/**
 * The two kinds of posts and their choices: "Anunțuri fermieri" (marketplace) and
 * "Fermier Info" (local information). The keys are stored; the labels are shown.
 */
final class PostTypes
{
    public const AD = 'anunt';
    public const INFO = 'info';

    /** kind => URL segment, route names and texts */
    public const KINDS = [
        self::AD => [
            'segment' => 'anunturi', 'list_route' => 'ads', 'show_route' => 'ad_show',
            'name' => 'Anunțuri fermieri', 'one' => 'anunț', 'new' => 'Adaugă anunț', 'mine' => 'Anunțurile mele',
            'icon' => 'megaphone',
        ],
        self::INFO => [
            'segment' => 'fermier-info', 'list_route' => 'info', 'show_route' => 'info_show',
            'name' => 'Fermier Info', 'one' => 'informație', 'new' => 'Adaugă informație', 'mine' => 'Informațiile mele',
            'icon' => 'lightbulb',
        ],
    ];

    public const DEALS = ['vand' => 'Vând', 'cumpar' => 'Cumpăr', 'ofer' => 'Ofer', 'caut' => 'Caut'];

    public const CATEGORIES = [
        self::AD => [
            'cereale' => 'Cereale și plante tehnice',
            'furaje' => 'Furaje',
            'legume-fructe' => 'Legume și fructe',
            'animale' => 'Animale',
            'produse-animale' => 'Lapte, carne, ouă, miere',
            'utilaje' => 'Utilaje și piese',
            'teren' => 'Teren agricol',
            'seminte' => 'Semințe și material săditor',
            'inputuri' => 'Îngrășăminte și inputuri',
            'servicii' => 'Servicii agricole',
            'munca' => 'Locuri de muncă',
            'altele' => 'Altele',
        ],
        self::INFO => [
            'avertizari' => 'Avertizări: boli, dăunători, vreme',
            'piata-locala' => 'Prețuri și piață locală',
            'sfaturi' => 'Sfaturi și bune practici',
            'evenimente' => 'Evenimente locale',
            'institutii' => 'APIA, DAJ și instituții locale',
            'intrebari' => 'Întrebări către comunitate',
            'altele' => 'Altele',
        ],
    ];

    public const CURRENCIES = ['RON' => 'lei', 'EUR' => '€'];
    public const UNITS = ['total' => 'total', 'kg' => '/kg', 't' => '/tonă', 'ha' => '/ha', 'buc' => '/buc.', 'cap' => '/cap', 'ora' => '/oră', 'l' => '/litru'];

    public const AD_DAYS = 60;
    public const MAX_PHOTOS = 4;
    public const MAX_PER_DAY = 10;
    public const TITLE_MIN = 5;
    public const TITLE_MAX = 120;
    public const BODY_MIN = 20;
    public const BODY_MAX = 5000;

    /** The URL slug of a post title, at most 80 characters. */
    public static function slug(string $title): string
    {
        $text = strtr(mb_strtolower($title), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
        $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return rtrim(substr($text, 0, 80), '-') ?: 'postare';
    }

    public static function kindOfSegment(string $segment): ?string
    {
        foreach (self::KINDS as $kind => $def) {
            if ($def['segment'] === $segment) {
                return $kind;
            }
        }

        return null;
    }

    public static function categoryLabel(string $kind, ?string $category): ?string
    {
        return self::CATEGORIES[$kind][$category ?? ''] ?? null;
    }

    /** "1.250 lei/tonă", "300 € total", "Preț negociabil", or null. */
    public static function priceLabel(array $post): ?string
    {
        if ($post['price'] === null || $post['price'] === '') {
            return (int) ($post['negotiable'] ?? 0) === 1 ? 'Preț negociabil' : null;
        }
        $price = (float) $post['price'];
        $text = number_format($price, floor($price) == $price ? 0 : 2, ',', '.').' '.(self::CURRENCIES[$post['currency'] ?? 'RON'] ?? 'lei');
        $unit = $post['price_unit'] ?? 'total';
        $text .= $unit === 'total' ? '' : self::UNITS[$unit] ?? '';

        return $text.((int) ($post['negotiable'] ?? 0) === 1 ? ' · negociabil' : '');
    }

    /** "1.250" and "1 250,50" (Romanian) or "12.5" → "1250", "1250.50", "12.5"; anything else is returned as typed. */
    private static function number(string $text): string
    {
        $text = str_replace(["\u{00A0}", ' '], '', trim($text));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $text)) {
            return str_replace(['.', ','], ['', '.'], $text);
        }

        return str_replace(',', '.', $text);
    }

    /**
     * Checks and normalises the form of a post.
     *
     * @param array<string, mixed> $in raw form values
     *
     * @return array{0: array<string, mixed>, 1: list<string>} the clean values and the errors
     */
    public static function validate(string $kind, array $in): array
    {
        $str = static fn (string $k, int $max): string => mb_substr(trim(preg_replace('/[^\P{C}\n\t]+/u', '', (string) ($in[$k] ?? '')) ?? ''), 0, $max);
        $line = static fn (string $k, int $max): string => trim(preg_replace('/\s+/u', ' ', $str($k, $max * 2)) ?? '');
        $errors = [];

        $v = [
            'title' => mb_substr($line('title', self::TITLE_MAX), 0, self::TITLE_MAX),
            'body' => preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $str('body', self::BODY_MAX))) ?? '',
            'category' => (string) ($in['category'] ?? ''),
            'county' => (string) ($in['county'] ?? ''),
            'locality' => mb_substr($line('locality', 100), 0, 100) ?: null,
            'deal' => null, 'price' => null, 'currency' => null, 'price_unit' => null, 'negotiable' => 0,
            'contact_name' => mb_substr($line('contact_name', 80), 0, 80) ?: null,
            'phone' => null, 'show_email' => 0,
        ];

        if (mb_strlen($v['title']) < self::TITLE_MIN) {
            $errors[] = sprintf('Titlul trebuie să aibă cel puțin %d caractere.', self::TITLE_MIN);
        }
        if (mb_strlen($v['body']) < self::BODY_MIN) {
            $errors[] = sprintf('Descrierea trebuie să aibă cel puțin %d de caractere.', self::BODY_MIN);
        }
        if (!isset(self::CATEGORIES[$kind][$v['category']])) {
            $errors[] = 'Alege categoria.';
        }
        if (Counties::name($v['county']) === null) {
            $errors[] = 'Alege județul.';
        }

        $phone = preg_replace('/[\s.\-()\/]/', '', (string) ($in['phone'] ?? '')) ?? '';
        if ($phone !== '') {
            if (preg_match('/^(\+40|0040|0)([237]\d{8})$/', $phone, $m)) {
                $phone = '0'.$m[2];
                $v['phone'] = $phone;
            } elseif (preg_match('/^(\+|00)[1-9]\d{7,14}$/', $phone)) {
                $v['phone'] = '+'.ltrim($phone, '+0');
            } else {
                $errors[] = 'Numărul de telefon nu pare corect (ex.: 0722 123 456).';
            }
        }

        if ($kind === self::AD) {
            $v['deal'] = (string) ($in['deal'] ?? '');
            if (!isset(self::DEALS[$v['deal']])) {
                $errors[] = 'Alege dacă vinzi, cumperi, oferi sau cauți.';
            }
            $price = self::number((string) ($in['price'] ?? ''));
            if ($price !== '') {
                if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $price)) {
                    $errors[] = 'Prețul trebuie să fie un număr (ex.: 1250 sau 12,50).';
                } else {
                    $v['price'] = $price;
                    $v['currency'] = isset(self::CURRENCIES[$in['currency'] ?? '']) ? $in['currency'] : 'RON';
                    $v['price_unit'] = isset(self::UNITS[$in['price_unit'] ?? '']) ? $in['price_unit'] : 'total';
                }
            }
            $v['negotiable'] = !empty($in['negotiable']) ? 1 : 0;
            $v['show_email'] = !empty($in['show_email']) ? 1 : 0;
            if ($v['phone'] === null && $v['show_email'] === 0) {
                $errors[] = 'Lasă un număr de telefon sau bifează afișarea emailului, ca să te poată contacta cine e interesat.';
            }
        } else {
            $v['show_email'] = !empty($in['show_email']) ? 1 : 0;
        }

        return [$v, $errors];
    }
}
