<?php

namespace App\Events;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Farming fairs and conferences added by hand to config/evenimente.yaml, with
 * dates checked on the organiser's site: no fair publishes its dates in a form
 * that can be read automatically. How to add one: docs/evenimente.md.
 */
class CuratedEvents
{
    public const KINDS = ['targ', 'conferinta', 'sesiune'];

    /** @var list<array<string, mixed>>|null */
    private ?array $events = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/evenimente.yaml')] private string $file,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The valid entries; a wrong entry is left out and logged, the others still show.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->events !== null) {
            return $this->events;
        }
        try {
            $rows = is_file($this->file) ? Yaml::parse(self::quoteDates((string) file_get_contents($this->file))) : [];
        } catch (ParseException $e) {
            $this->logger?->error('config/evenimente.yaml cannot be read: {reason}', ['reason' => $e->getMessage()]);
            $rows = [];
        }

        $events = [];
        foreach (\is_array($rows) ? $rows : [] as $i => $row) {
            $event = \is_array($row) ? $this->event($row) : null;
            if ($event === null) {
                $this->logger?->warning('config/evenimente.yaml: entry {n} left out (missing or wrong titlu, tip, inceput, sfarsit, ora or link)', ['n' => \is_int($i) ? $i + 1 : $i]);
                continue;
            }
            $events[] = $event;
        }

        return $this->events = $events;
    }

    /**
     * @param array<mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function event(array $row): ?array
    {
        $title = self::text($row['titlu'] ?? null, 300);
        $kind = $row['tip'] ?? null;
        $start = self::day($row['inceput'] ?? null);
        $end = \array_key_exists('sfarsit', $row) ? self::day($row['sfarsit']) : $start;
        $hour = $row['ora'] ?? null;
        $link = \is_string($row['link'] ?? null) ? trim($row['link']) : '';
        $parts = parse_url($link);

        if ($title === null || !\in_array($kind, self::KINDS, true) || $start === null || $end === null || $end < $start
            || ($hour !== null && (!\is_string($hour) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hour) !== 1))
            || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '' || \strlen($link) > 700) {
            return null;
        }

        return [
            'source' => 'agronex',
            'kind' => $kind,
            'url' => $link,
            'title' => $title,
            'summary' => self::text($row['descriere'] ?? null, 400),
            'starts_at' => $start.' '.($hour ?? '00:00').':00',
            'ends_at' => $end.' '.($hour !== null && $end === $start ? $hour : '23:59').':00',
            'all_day' => $hour === null,
            'place' => self::text($row['loc'] ?? null, 250),
            'attendance' => \in_array($row['participare'] ?? null, ['online', 'hybrid'], true) ? $row['participare'] : 'onsite',
            'organizer' => self::text($row['organizator'] ?? null, 250),
            'confirmed' => ($row['confirmat'] ?? true) !== false,
        ];
    }

    /**
     * YAML reads 2027-02-30 as a date and turns it into 2 March without a word:
     * the dates are read as text instead, and day() refuses an impossible one.
     */
    private static function quoteDates(string $yaml): string
    {
        return preg_replace('/((?:^|[{,\s])(?:inceput|sfarsit):[ \t]*)(\d{4}-\d{2}-\d{2})(?=[ \t]*(?:[,}#]|$))/m', '$1"$2"', $yaml) ?? $yaml;
    }

    /** "2027-03-04", a real calendar day, as is. */
    private static function day(mixed $value): ?string
    {
        if (\is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && ($day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) !== false && $day->format('Y-m-d') === $value) {
            return $value;
        }

        return null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
