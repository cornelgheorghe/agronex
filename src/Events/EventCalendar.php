<?php

namespace App\Events;

use App\News\NewsHttp;
use App\Repository\EventRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/** The events page: the fairs from config/evenimente.yaml and the portal's farming events, in date order. */
class EventCalendar implements ResetInterface
{
    /** Filter of the page => event kinds. */
    public const FILTERS = ['targuri' => ['targ', 'conferinta'], 'sesiuni' => ['sesiune']];
    /** Past events stay listed this long. */
    public const RECENT_DAYS = 120;

    private bool $portalUnavailable = false;

    public function __construct(
        private CuratedEvents $curated,
        private EventRepository $repository,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Upcoming events in date order, recent ones the latest first, and the
     * number of upcoming events per filter ('' = all).
     *
     * @return array{upcoming: list<array<string, mixed>>, recent: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function page(string $filter, ?\DateTimeImmutable $now = null): array
    {
        $this->portalUnavailable = false;
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone(NewsHttp::TIMEZONE));
        $today = $now->format('Y-m-d 00:00:00');
        $from = $now->modify('-'.self::RECENT_DAYS.' days')->format('Y-m-d 00:00:00');

        $events = array_filter($this->curated->all(), static fn (array $e) => $e['ends_at'] >= $from);
        foreach ($this->portalEvents($from) as $event) {
            $events[] = $event;
        }
        usort($events, static fn (array $a, array $b) => [$a['starts_at'], $a['title']] <=> [$b['starts_at'], $b['title']]);

        $upcoming = array_values(array_filter($events, static fn (array $e) => $e['ends_at'] >= $today));
        // Under way now, in Romanian time: the template cannot tell, its clock follows the server's time zone.
        $moment = $now->format('Y-m-d H:i:s');
        foreach ($upcoming as $i => $event) {
            $upcoming[$i]['live'] = $event['starts_at'] <= $moment && $event['ends_at'] >= $moment;
        }
        $recent = array_reverse(array_values(array_filter($events, static fn (array $e) => $e['ends_at'] < $today)));

        $counts = ['' => \count($upcoming)];
        foreach (self::FILTERS as $key => $kinds) {
            $counts[$key] = \count(array_filter($upcoming, static fn (array $e) => \in_array($e['kind'], $kinds, true)));
        }
        if (isset(self::FILTERS[$filter])) {
            $keep = static fn (array $e) => \in_array($e['kind'], self::FILTERS[$filter], true);
            $upcoming = array_values(array_filter($upcoming, $keep));
            $recent = array_values(array_filter($recent, $keep));
        }

        return ['upcoming' => $upcoming, 'recent' => $recent, 'counts' => $counts];
    }

    /**
     * Upcoming and recent events with every word in the title, summary, place
     * or organiser; upcoming ones first.
     *
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $words, int $limit = 20): array
    {
        $fold = static fn (?string $s) => strtr(mb_strtolower((string) $s), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
        $words = array_map($fold, $words);
        $page = $this->page('');
        $found = array_filter([...$page['upcoming'], ...$page['recent']], static function (array $e) use ($fold, $words) {
            $text = $fold($e['title'].' '.($e['summary'] ?? '').' '.($e['place'] ?? '').' '.($e['organizer'] ?? ''));
            foreach ($words as $word) {
                if (!str_contains($text, $word)) {
                    return false;
                }
            }

            return true;
        });

        return \array_slice(array_values($found), 0, $limit);
    }

    /**
     * Upcoming events under month headings ("Martie 2027"), by the month they start.
     *
     * @param list<array<string, mixed>> $events
     *
     * @return list<array{label: string, events: list<array<string, mixed>>}>
     */
    public static function byMonth(array $events): array
    {
        $names = ['Ianuarie', 'Februarie', 'Martie', 'Aprilie', 'Mai', 'Iunie', 'Iulie', 'August', 'Septembrie', 'Octombrie', 'Noiembrie', 'Decembrie'];
        $months = [];
        foreach ($events as $event) {
            $key = substr((string) $event['starts_at'], 0, 7);
            $months[$key] ??= ['label' => $names[(int) substr($key, 5, 2) - 1].' '.substr($key, 0, 4), 'events' => []];
            $months[$key]['events'][] = $event;
        }

        return array_values($months);
    }

    /** True when the portal events could not be read from the database (the fairs still show). */
    public function isPortalUnavailable(): bool
    {
        return $this->portalUnavailable;
    }

    /** Between requests (FrankenPHP, tests), so one failure does not stick. */
    public function reset(): void
    {
        $this->portalUnavailable = false;
    }

    public function lastFetchedAt(): ?string
    {
        try {
            return $this->repository->lastFetchedAt();
        } catch (\Doctrine\DBAL\Exception) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function portalEvents(string $from): array
    {
        try {
            $rows = $this->repository->between($from, '9999-12-31 23:59:59');
        } catch (\Doctrine\DBAL\Exception $e) {
            $this->logger?->error('Portal events unavailable: {reason}', ['reason' => $e->getMessage()]);
            $this->portalUnavailable = true;

            return [];
        }

        return array_map(static fn (array $row) => [
            'source' => 'portal',
            'kind' => 'sesiune',
            'url' => (string) $row['url'],
            'title' => (string) $row['title'],
            'summary' => $row['summary'],
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'all_day' => (bool) $row['all_day'],
            'place' => $row['place'],
            'attendance' => (string) $row['attendance'],
            'organizer' => $row['organizer'],
            'confirmed' => true,
        ], $rows);
    }
}
