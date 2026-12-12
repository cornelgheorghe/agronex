<?php

namespace App\Ads;

/**
 * The ad formats AgroNex sells, the site sections they can be booked on, and the check of a
 * campaign form. The slots are the ones in templates/_ad.html.twig (docs/publicitate.md).
 */
final class AdFormats
{
    /** slot => label, banner size, phone size (optional second image), where it appears */
    public const SLOTS = [
        'billboard' => ['label' => 'Billboard', 'size' => [970, 250], 'mobile' => [320, 100], 'where' => 'sus pe Acasă, APIA, Piață, Fonduri europene, Evenimente și lista de articole, pe toată lățimea'],
        'leaderboard' => ['label' => 'Leaderboard', 'size' => [728, 90], 'mobile' => [320, 100], 'where' => 'între secțiuni, pe aproape toate paginile, și deasupra listelor de anunțuri'],
        'halfpage' => ['label' => 'Half page (vertical)', 'size' => [300, 600], 'mobile' => [300, 250], 'where' => 'în coloana din dreapta, rămâne pe ecran la derulare: Acasă (lângă evenimente), Evenimente, Anunțuri, Fermier Info'],
        'mpu' => ['label' => 'MPU (dreptunghi)', 'size' => [300, 250], 'mobile' => null, 'where' => 'în coloana din dreapta a fiecărui articol, lângă fiecare anunț și fiecare informație din Fermier Info'],
        'native' => ['label' => 'Articol sponsorizat', 'size' => null, 'mobile' => null, 'where' => 'în textul articolelor (până la trei pe articol) și între secțiuni pe Acasă, APIA, Fonduri europene și Evenimente: poză, titlu și text'],
    ];

    /** section => label; a campaign with no section is shown everywhere */
    public const SECTIONS = [
        'home' => 'Acasă', 'apia' => 'Plăți APIA', 'piata' => 'Piață & meteo', 'finantari' => 'Fonduri europene',
        'evenimente' => 'Evenimente', 'articole' => 'Articole', 'anunturi' => 'Anunțuri fermieri', 'fermier-info' => 'Fermier Info', 'cautare' => 'Căutare',
    ];

    /** route => section */
    public const ROUTES = [
        'home' => 'home', 'apia' => 'apia', 'market' => 'piata', 'funding' => 'finantari', 'events' => 'evenimente',
        'ads' => 'anunturi', 'ad_show' => 'anunturi', 'info' => 'fermier-info', 'info_show' => 'fermier-info', 'search' => 'cautare',
        'articles' => 'articole', 'article_category' => 'articole', 'article_tag' => 'articole', 'article_show' => 'articole',
    ];

    public const MAX_BYTES = 1024 * 1024;
    /** Native image: landscape, at least this wide. */
    public const NATIVE_MIN_WIDTH = 600;

    /**
     * Whether an image of this size fits a format: the same proportions (3% tolerance) and at
     * least the format's width (2× for sharp screens is welcome). Native: landscape, ≥ 600 px.
     *
     * @param array{0: int, 1: int}|null $size the format, or null for native
     */
    public static function fits(?array $size, int $w, int $h): bool
    {
        if ($h <= 0) {
            return false;
        }
        if ($size === null) {
            return $w >= self::NATIVE_MIN_WIDTH && $w / $h >= 1.2 && $w / $h <= 2.1;
        }

        return $w >= $size[0] && abs(($w / $h) / ($size[0] / $size[1]) - 1) <= 0.03;
    }

    /** "970 × 250 px" */
    public static function sizeLabel(?array $size): string
    {
        return $size === null ? 'orizontală, cel puțin '.self::NATIVE_MIN_WIDTH.' px lățime (ex.: 1200 × 628)' : $size[0].' × '.$size[1].' px';
    }

    /**
     * Checks a campaign form (the images are checked by AdImageStore).
     *
     * @param array<string, mixed> $in
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function validate(array $in): array
    {
        $line = static fn (string $k, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')) ?? ''), 0, $max);
        $errors = [];
        $v = [
            'name' => $line('name', 120),
            'advertiser' => $line('advertiser', 120),
            'slot' => (string) ($in['slot'] ?? ''),
            'link_url' => trim((string) ($in['link_url'] ?? '')),
            'alt' => $line('alt', 150) ?: null,
            'headline' => $line('headline', 90) ?: null,
            'body' => $line('body', 200) ?: null,
            'pages' => implode(',', array_values(array_intersect(array_keys(self::SECTIONS), (array) ($in['pages'] ?? [])))),
            'starts_on' => (string) ($in['starts_on'] ?? ''),
            'ends_on' => (string) ($in['ends_on'] ?? '') ?: null,
            'weight' => max(1, min(10, (int) ($in['weight'] ?? 1))),
            'active' => !empty($in['active']) ? 1 : 0,
        ];
        if (mb_strlen($v['name']) < 3) {
            $errors[] = 'Dă campaniei un nume (cel puțin 3 caractere), ca s-o recunoști în listă.';
        }
        if (mb_strlen($v['advertiser']) < 2) {
            $errors[] = 'Scrie numele clientului.';
        }
        if (!isset(self::SLOTS[$v['slot']])) {
            $errors[] = 'Alege formatul.';
        }
        if (strlen($v['link_url']) > 500 || !preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $v['link_url']) || filter_var($v['link_url'], FILTER_VALIDATE_URL) === false) {
            $errors[] = 'Linkul trebuie să fie o adresă completă, de forma https://exemplu.ro/pagina.';
        }
        if ($v['slot'] === 'native' && $v['headline'] === null) {
            $errors[] = 'Articolul sponsorizat are nevoie de un titlu.';
        }
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $v['starts_on']);
        if ($start === false || $start->format('Y-m-d') !== $v['starts_on']) {
            $errors[] = 'Alege data de început.';
        }
        if ($v['ends_on'] !== null) {
            $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $v['ends_on']);
            if ($end === false || $end->format('Y-m-d') !== $v['ends_on']) {
                $errors[] = 'Data de sfârșit nu este corectă.';
            } elseif ($start !== false && $end < $start) {
                $errors[] = 'Data de sfârșit este înaintea celei de început.';
            }
        }
        if ($v['slot'] !== 'native') {
            $v['headline'] = $v['body'] = null;
        }

        return [$v, $errors];
    }
}
