<?php

namespace App\Events;

use App\News\NewsHttp;
use App\News\NewsItem;

/**
 * The events calendar of oportunitati-ue.gov.ro (MIPE), read through its public
 * API (The Events Calendar plugin). Most of it is about research and culture
 * (Horizon Europe, Erasmus+...): only the events about farming, food, fisheries
 * or rural development are kept.
 */
class PortalCalendar
{
    private const HOST = 'oportunitati-ue.gov.ro';
    private const API = 'https://oportunitati-ue.gov.ro/wp-json/tribe/events/v1/events';
    private const PAGE_SIZE = 50;
    private const MAX_PAGES = 6;

    /** Farming words, matched as word starts in any case. */
    private const FARMING = '/\b(agricol|agricultur|fermier|ferm[aeă]|rural|pescuit|pescăr|acvacultur|zootehn|apicol|apicult|alimentar|alimentați|agroalimentar|producător|producători|bioeconomi|silvic|horticol|viticol|veterinar|agri|agro|food)\w*/iu';
    /** Farming acronyms, matched in capitals only ("pac" and "gal" are ordinary words). */
    private const ACRONYMS = '/\b(PAC|AFIR|APIA|LEADER|GAL|PNDR|PAP)\b/u';

    public function __construct(private NewsHttp $http)
    {
    }

    /**
     * Farming events from a year ago to two years ahead.
     *
     * @return list<array<string, mixed>>
     */
    public function farmingEvents(?\DateTimeImmutable $now = null): array
    {
        $tz = new \DateTimeZone(NewsHttp::TIMEZONE);
        $now ??= new \DateTimeImmutable('now', $tz);
        $events = [];
        for ($page = 1; $page <= self::MAX_PAGES; ++$page) {
            $url = self::API.'?'.http_build_query([
                'start_date' => $now->modify('-365 days')->format('Y-m-d 00:00:00'),
                'end_date' => $now->modify('+2 years')->format('Y-m-d 23:59:59'),
                'per_page' => self::PAGE_SIZE,
                'page' => $page,
            ]);
            $data = json_decode(ltrim($this->http->get($url), "\xEF\xBB\xBF"), true, 64, JSON_THROW_ON_ERROR);
            if (!\is_array($data) || !\is_array($data['events'] ?? null)) {
                throw new \RuntimeException(sprintf('Unexpected answer from %s.', $url));
            }
            foreach ($data['events'] as $row) {
                if (\is_array($row) && self::isFarming($row) && ($event = $this->event($row)) !== null) {
                    $events[] = $event;
                }
            }
            if ($page >= (int) ($data['total_pages'] ?? 1)) {
                break;
            }
        }

        return $events;
    }

    /**
     * Farming words in the title or tags, or three different ones in the
     * description (a research info day lists "agricultură" among many fields).
     *
     * @param array<string, mixed> $row
     */
    public static function isFarming(array $row): bool
    {
        $tags = implode(' ', array_map(static fn ($t) => \is_array($t) ? (string) ($t['name'] ?? '') : '', (array) ($row['tags'] ?? [])));
        if (self::words(NewsItem::clean((string) ($row['title'] ?? '')).' '.$tags) !== []) {
            return true;
        }

        return \count(self::words(NewsItem::clean((string) ($row['description'] ?? '')))) >= 3;
    }

    /** @return list<string> distinct farming words found */
    private static function words(string $text): array
    {
        preg_match_all(self::FARMING, $text, $words);
        preg_match_all(self::ACRONYMS, $text, $acronyms);
        $found = array_map(static fn (string $w) => mb_substr(mb_strtolower($w), 0, 6), $words[0]);

        return array_values(array_unique([...$found, ...$acronyms[0]]));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function event(array $row): ?array
    {
        $url = NewsItem::safeUrl((string) ($row['url'] ?? ''), self::HOST);
        $title = mb_substr(NewsItem::clean((string) ($row['title'] ?? '')), 0, 400);
        $start = self::localTime((string) ($row['start_date'] ?? ''));
        $end = self::localTime((string) ($row['end_date'] ?? '')) ?? $start;
        $modified = self::localTime((string) ($row['modified'] ?? '')) ?? date('Y-m-d H:i:s');
        if ($url === null || $title === '' || $start === null || !is_numeric($row['id'] ?? null)) {
            return null;
        }

        $venue = \is_array($row['venue'] ?? null) ? $row['venue'] : [];
        $place = trim((string) ($venue['venue'] ?? ''));
        $city = trim((string) ($venue['city'] ?? ''));
        $online = (bool) ($row['is_virtual'] ?? false) || preg_match('/^online$/i', $place) === 1;
        $hybrid = preg_match('/hibrid|fizic\s+(și|si)\s+online/iu', $place) === 1;
        if ($online || $hybrid) {
            $place = '';
        }
        if ($city !== '' && !str_contains(mb_strtolower($place), mb_strtolower($city))) {
            $place = trim($place.($place !== '' ? ', ' : '').$city);
        }

        $organizers = [];
        foreach ((array) ($row['organizer'] ?? []) as $organizer) {
            if (\is_array($organizer) && ($name = NewsItem::clean((string) ($organizer['organizer'] ?? ''))) !== '') {
                $organizers[] = $name;
            }
        }

        // "00:00 – 23:59" is how the portal writes a day without hours.
        $allDay = (bool) ($row['all_day'] ?? false)
            || (str_ends_with($start, '00:00:00') && str_ends_with($end, '23:59:00'));

        return [
            'id' => (int) $row['id'],
            'url' => $url,
            'title' => $title,
            'summary' => self::shorten(NewsItem::clean((string) ($row['excerpt'] ?? '') ?: (string) ($row['description'] ?? '')), 300),
            'starts_at' => $start,
            'ends_at' => max($start, $end),
            'all_day' => $allDay,
            'place' => mb_substr(NewsItem::clean($place), 0, 250) ?: null,
            'attendance' => $hybrid ? 'hybrid' : ($online ? 'online' : 'onsite'),
            'organizer' => mb_substr(implode(', ', array_unique($organizers)), 0, 250) ?: null,
            'modified' => $modified,
        ];
    }

    /** "2026-12-14 10:00:00" in the portal's time zone (Bucharest), or null. */
    private static function localTime(string $value): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
            return null;
        }
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone(NewsHttp::TIMEZONE));

        return $time === false ? null : $time->format('Y-m-d H:i:s');
    }

    private static function shorten(string $text, int $max): ?string
    {
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:–-").'…';
    }
}
