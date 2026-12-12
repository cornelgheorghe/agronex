<?php

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * icon('sprout', 'w-6 h-6'): a Lucide icon (assets/icons, ISC licence) inline,
 * as lucide.createIcons() would draw it, so the page needs no script for icons.
 * Plus the Romanian date and number formats and the funding call cards.
 */
class AppExtension extends AbstractExtension
{
    private const MONTHS = ['ian.', 'feb.', 'mar.', 'apr.', 'mai', 'iun.', 'iul.', 'aug.', 'sept.', 'oct.', 'nov.', 'dec.'];
    private const MONTHS_TILE = ['IAN', 'FEB', 'MAR', 'APR', 'MAI', 'IUN', 'IUL', 'AUG', 'SEP', 'OCT', 'NOI', 'DEC'];
    private const MONTHS_LONG = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    private const DAYS = ['luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă', 'duminică'];

    /** @var array<string, string> */
    private array $icons = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/icons')] private string $iconDir,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('article_categories', static fn () => \App\Articles\Topics::CATEGORIES),
            new TwigFunction('icon', $this->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('call_card', self::callCard(...)),
            new TwigFunction('today_ro', self::todayRo(...)),
            new TwigFunction('ro_range', self::roRange(...)),
            // "Anunțuri fermieri" and "Fermier Info" (src/Community)
            new TwigFunction('post_kinds', static fn () => \App\Community\PostTypes::KINDS),
            new TwigFunction('post_categories', static fn (string $kind) => \App\Community\PostTypes::CATEGORIES[$kind] ?? []),
            new TwigFunction('post_deals', static fn () => \App\Community\PostTypes::DEALS),
            new TwigFunction('post_units', static fn () => \App\Community\PostTypes::UNITS),
            new TwigFunction('post_currencies', static fn () => \App\Community\PostTypes::CURRENCIES),
            new TwigFunction('post_rules', static fn () => [
                'max_photos' => \App\Community\PostTypes::MAX_PHOTOS, 'ad_days' => \App\Community\PostTypes::AD_DAYS,
                'title_min' => \App\Community\PostTypes::TITLE_MIN, 'title_max' => \App\Community\PostTypes::TITLE_MAX,
                'body_min' => \App\Community\PostTypes::BODY_MIN, 'body_max' => \App\Community\PostTypes::BODY_MAX,
            ]),
            new TwigFunction('regions', static fn () => \App\Community\Counties::REGIONS),
            new TwigFunction('counties', \App\Community\Counties::all(...)),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('ro_date', self::roDate(...)),
            new TwigFilter('device', \App\Repository\AuthEventRepository::device(...)),
            new TwigFilter('ro_long_date', self::roLongDate(...)),
            new TwigFilter('ro_month_tile', static fn ($v) => self::MONTHS_TILE[(int) self::date($v)->format('n') - 1]),
            new TwigFilter('post_slug', \App\Community\PostTypes::slug(...)),
            new TwigFilter('post_price', \App\Community\PostTypes::priceLabel(...)),
            new TwigFilter('county_name', static fn (?string $code) => \App\Community\Counties::name($code) ?? ''),
            new TwigFilter('county_slug', \App\Community\Counties::slug(...)),
            new TwigFilter('post_category', static fn (array $post) => \App\Community\PostTypes::categoryLabel((string) $post['kind'], $post['category'] ?? null) ?? ''),
            new TwigFilter('ro_number', static fn ($v, int $decimals = 0) => number_format((float) $v, $decimals, ',', '.')),
            // Romanian counts: 1 clic, 2 clicuri, 20 de clicuri, 101 clicuri, 1.020 de clicuri.
            new TwigFilter('ro_count', static function ($n, string $one, string $many): string {
                $n = (int) $n;
                $de = $n >= 20 && ($n % 100 === 0 || $n % 100 >= 20) ? 'de ' : '';

                return number_format($n, 0, ',', '.').' '.($n === 1 ? $one : $de.$many);
            }),
        ];
    }

    public function icon(string $name, string $class = ''): string
    {
        if (!preg_match('/^[a-z0-9-]+$/', $name)) {
            return '';
        }
        if (!isset($this->icons[$name])) {
            $file = $this->iconDir.'/'.$name.'.svg';
            $svg = is_file($file) ? (string) file_get_contents($file) : '';
            $this->icons[$name] = preg_match('#<svg[^>]*>(.*)</svg>#s', $svg, $m) ? trim(preg_replace('/\s+/', ' ', $m[1]) ?? '') : '';
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="%s" aria-hidden="true">%s</svg>',
            htmlspecialchars(trim('lucide lucide-'.$name.' '.$class), ENT_QUOTES),
            $this->icons[$name]
        );
    }

    /** "12 dec." this year, "31 ian. 2027" otherwise (or always with $year = true). */
    public static function roDate(mixed $value, ?bool $year = null): string
    {
        $date = self::date($value);
        $year ??= $date->format('Y') !== (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Bucharest')))->format('Y');

        return $date->format('j').' '.self::MONTHS[(int) $date->format('n') - 1].($year ? ' '.$date->format('Y') : '');
    }

    /**
     * When an event takes place: "4 mar. 2027, 10:00–13:00", "27–31 oct. 2027",
     * "28 oct. – 1 nov. 2026", "30 dec. 2026 – 2 ian. 2027".
     */
    public static function roRange(mixed $start, mixed $end, bool $allDay = true): string
    {
        $s = self::date($start);
        $e = self::date($end);
        $month = static fn (\DateTimeInterface $d): string => self::MONTHS[(int) $d->format('n') - 1];

        if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
            $text = $s->format('j').' '.$month($s).' '.$s->format('Y');
            if (!$allDay) {
                $text .= ', '.$s->format('H:i').($e->format('H:i') !== $s->format('H:i') ? '–'.$e->format('H:i') : '');
            }

            return $text;
        }
        if ($s->format('Y-m') === $e->format('Y-m')) {
            return $s->format('j').'–'.$e->format('j').' '.$month($s).' '.$s->format('Y');
        }
        if ($s->format('Y') === $e->format('Y')) {
            return $s->format('j').' '.$month($s).' – '.$e->format('j').' '.$month($e).' '.$e->format('Y');
        }

        return $s->format('j').' '.$month($s).' '.$s->format('Y').' – '.$e->format('j').' '.$month($e).' '.$e->format('Y');
    }

    /** "31 ianuarie 2027" */
    public static function roLongDate(mixed $value): string
    {
        $date = self::date($value);

        return $date->format('j').' '.self::MONTHS_LONG[(int) $date->format('n') - 1].' '.$date->format('Y');
    }

    /** "Sâmbătă, 12 decembrie 2026" in Romanian time. */
    public static function todayRo(): string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Bucharest'));

        return ucfirst(self::DAYS[(int) $now->format('N') - 1]).', '.self::roLongDate($now);
    }

    /**
     * What a funding call card shows: a short code, the programme, the state
     * line with the days left, the budget in short form and the beneficiaries.
     *
     * @param array<string, mixed> $call a funding_calls row
     *
     * @return array<string, mixed>
     */
    public static function callCard(array $call, ?\DateTimeImmutable $now = null): array
    {
        $zone = new \DateTimeZone('Europe/Bucharest');
        $now ??= new \DateTimeImmutable('now', $zone);
        $title = (string) $call['title'];
        $program = self::programLabel((string) ($call['program'] ?? ''));

        if (preg_match('/\b(Acțiunea|Actiunea|Măsura|Masura|Intervenția|Interventia|Submăsura|Sub-măsura)\s+[A-Z]{0,3}-?\d+(?:\.\d+)*/u', $title, $m)) {
            $code = $m[0];
        } elseif (preg_match('/\b(DR|PD|ATP)-\d+\b/', $title, $m)) {
            $code = 'Măsura '.$m[0];
        } elseif (preg_match('/^(APIA|AFIR|MADR)\b/u', $title, $m)) {
            $code = $m[1];
        } else {
            $code = $program;
        }

        $opens = empty($call['opens_at']) ? null : new \DateTimeImmutable((string) $call['opens_at'], $zone);
        $closes = empty($call['closes_at']) ? null : new \DateTimeImmutable((string) $call['closes_at'], $zone);
        $today = $now->setTime(0, 0);
        if ($opens !== null && $opens > $now) {
            $state = 'upcoming';
            $status = 'În pregătire • Se deschide pe '.self::roDate($opens);
            $days = null;
        } elseif ($closes !== null && $closes >= $now) {
            $days = (int) $today->diff($closes->setTime(0, 0))->days;
            $state = $days <= 14 ? 'urgent' : 'open';
            $status = 'Sesiune deschisă • '.match (true) {
                $days === 0 => 'ultima zi',
                $days === 1 => '1 zi rămasă',
                $days < 20 => $days.' zile rămase',
                default => $days.' de zile rămase',
            };
        } else {
            $state = 'closed';
            $status = 'Închis'.($closes ? ' • '.self::roDate($closes) : '');
            $days = null;
        }

        return [
            'code' => $code,
            'program' => $program,
            'category' => self::slug($program),
            'state' => $state,
            'status' => $status,
            'days' => $days,
            'budget' => self::budget($call['budget'] ?? null),
            'deadline' => $closes ? self::roDate($closes, true) : null,
            'beneficiaries' => self::sentence($call['beneficiaries'] ?? null),
        ];
    }

    /** Short name of a funding programme, for badges and filters. */
    public static function programLabel(string $program): string
    {
        return match (true) {
            $program === '' => 'Alte programe',
            (bool) preg_match('/\bPAC\b|Strategic/u', $program) => 'PS PAC 2023–2027',
            (bool) preg_match('/Dezvoltare Rural|PNDR/u', $program) => 'PNDR',
            (bool) preg_match('/Acvacultur|Pescuit/u', $program) => 'Acvacultură și pescuit',
            (bool) preg_match('/PNRR|Redresare/u', $program) => 'PNRR',
            (bool) preg_match('/Apicol/u', $program) => 'Programul apicol',
            default => mb_strlen($program) > 30 ? rtrim(mb_substr($program, 0, 28)).'…' : $program,
        };
    }

    /**
     * "31.046.202,25 EUR" => ['value' => '31 mil. €', 'note' => null];
     * "54.400.000 EUR (buget național)" => ['54,4 mil. €', 'buget național'].
     *
     * @return array{value: string, note: ?string}|null
     */
    public static function budget(mixed $text): ?array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }
        $note = preg_match('/\(([^)]+)\)/u', $text, $m) ? $m[1] : null;
        if (!preg_match('/(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?\s*(EUR|€|lei|RON)/iu', $text, $m)) {
            return ['value' => mb_strimwidth($text, 0, 32, '…'), 'note' => null];
        }
        $amount = (float) (str_replace('.', '', $m[1]).'.'.($m[2] ?? '0'));
        $unit = preg_match('/eur|€/iu', $m[3]) ? '€' : 'lei';
        $value = match (true) {
            $amount >= 1e9 => str_replace('.', ',', (string) round($amount / 1e9, 1)).' mld. '.$unit,
            $amount >= 1e6 => str_replace('.', ',', (string) round($amount / 1e6, 1)).' mil. '.$unit,
            default => number_format($amount, 0, ',', '.').' '.$unit,
        };

        return ['value' => $value, 'note' => $note];
    }

    public static function slug(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't', '–' => '-']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    }

    private static function sentence(mixed $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : rtrim($text, ', ').'.';
    }

    private static function date(mixed $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        return new \DateTimeImmutable((string) $value, new \DateTimeZone('Europe/Bucharest'));
    }
}
