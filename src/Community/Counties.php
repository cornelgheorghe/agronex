<?php

namespace App\Community;

/**
 * Romania's 41 counties and Bucharest, grouped in the 8 development regions.
 * Posts store the county code; URLs use slugs (?zona=cluj, or ?zona=regiunea-nord-vest for a region).
 */
final class Counties
{
    /** region slug => [name, [county code => county name]] */
    public const REGIONS = [
        'nord-est' => ['Nord-Est (Moldova)', ['BC' => 'Bacău', 'BT' => 'Botoșani', 'IS' => 'Iași', 'NT' => 'Neamț', 'SV' => 'Suceava', 'VS' => 'Vaslui']],
        'sud-est' => ['Sud-Est (Dobrogea și sudul Moldovei)', ['BR' => 'Brăila', 'BZ' => 'Buzău', 'CT' => 'Constanța', 'GL' => 'Galați', 'TL' => 'Tulcea', 'VN' => 'Vrancea']],
        'sud-muntenia' => ['Sud-Muntenia', ['AG' => 'Argeș', 'CL' => 'Călărași', 'DB' => 'Dâmbovița', 'GR' => 'Giurgiu', 'IL' => 'Ialomița', 'PH' => 'Prahova', 'TR' => 'Teleorman']],
        'sud-vest' => ['Sud-Vest Oltenia', ['DJ' => 'Dolj', 'GJ' => 'Gorj', 'MH' => 'Mehedinți', 'OT' => 'Olt', 'VL' => 'Vâlcea']],
        'vest' => ['Vest (Banat)', ['AR' => 'Arad', 'CS' => 'Caraș-Severin', 'HD' => 'Hunedoara', 'TM' => 'Timiș']],
        'nord-vest' => ['Nord-Vest (Crișana și Maramureș)', ['BH' => 'Bihor', 'BN' => 'Bistrița-Năsăud', 'CJ' => 'Cluj', 'MM' => 'Maramureș', 'SM' => 'Satu Mare', 'SJ' => 'Sălaj']],
        'centru' => ['Centru (Transilvania)', ['AB' => 'Alba', 'BV' => 'Brașov', 'CV' => 'Covasna', 'HR' => 'Harghita', 'MS' => 'Mureș', 'SB' => 'Sibiu']],
        'bucuresti-ilfov' => ['București-Ilfov', ['B' => 'București', 'IF' => 'Ilfov']],
    ];

    public const REGION_PREFIX = 'regiunea-';

    /** @return array<string, string> code => name, alphabetical */
    public static function all(): array
    {
        $all = array_merge(...array_map(static fn (array $r) => $r[1], array_values(self::REGIONS)));
        if (class_exists(\Collator::class)) {
            (new \Collator('ro_RO'))->asort($all);
        } else {
            asort($all);
        }

        return $all;
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::all()[$code] ?? null);
    }

    public static function slug(string $code): string
    {
        return self::slugify(self::all()[$code] ?? $code);
    }

    /**
     * A ?zona= value: the county codes it covers and its label, or null when it is not a zone.
     *
     * @return array{codes: list<string>, label: string, region: ?string, county: ?string}|null
     */
    public static function zone(string $slug): ?array
    {
        if (str_starts_with($slug, self::REGION_PREFIX)) {
            $key = substr($slug, strlen(self::REGION_PREFIX));
            if (!isset(self::REGIONS[$key])) {
                return null;
            }

            return ['codes' => array_keys(self::REGIONS[$key][1]), 'label' => 'Regiunea '.self::REGIONS[$key][0], 'region' => $key, 'county' => null];
        }
        foreach (self::all() as $code => $name) {
            if (self::slugify($name) === $slug) {
                return ['codes' => [$code], 'label' => 'Județul '.$name, 'region' => self::regionOf($code), 'county' => $code];
            }
        }

        return null;
    }

    public static function regionOf(string $code): ?string
    {
        foreach (self::REGIONS as $key => [, $counties]) {
            if (isset($counties[$code])) {
                return $key;
            }
        }

        return null;
    }

    private static function slugify(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    }
}
