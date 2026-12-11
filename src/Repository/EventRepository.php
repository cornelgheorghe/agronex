<?php

namespace App\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** Farming events from the oportunitati-ue.gov.ro calendar, copied by app:events:fetch. */
class EventRepository
{
    public function __construct(private Connection $db)
    {
    }

    /** @param array<string, mixed> $event as PortalCalendar::farmingEvents() gives it */
    public function save(array $event): void
    {
        $row = [
            'portal_id' => $event['id'],
            'url' => $event['url'],
            'title' => $event['title'],
            'summary' => $event['summary'],
            'starts_at' => $event['starts_at'],
            'ends_at' => $event['ends_at'],
            'all_day' => $event['all_day'] ? 1 : 0,
            'place' => $event['place'],
            'attendance' => $event['attendance'],
            'organizer' => $event['organizer'],
            'portal_modified' => $event['modified'],
            'fetched_at' => date('Y-m-d H:i:s'),
        ];
        $columns = array_keys($row);
        $updates = implode(', ', array_map(static fn (string $c) => "$c = VALUES($c)", array_diff($columns, ['portal_id'])));
        $this->db->executeStatement(
            sprintf('INSERT INTO portal_events (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s', implode(', ', $columns), implode(', ', array_fill(0, \count($columns), '?')), $updates),
            array_values($row)
        );
    }

    /**
     * Removes the events the portal no longer lists as farming events (deleted,
     * or older than a year). An empty list removes nothing: it is more likely a
     * portal hiccup than a calendar with no farming event at all.
     *
     * @param list<int> $keep
     */
    public function removeOthers(array $keep): int
    {
        if ($keep === []) {
            return 0;
        }

        return $this->db->executeStatement('DELETE FROM portal_events WHERE portal_id NOT IN (?)', [$keep], [ArrayParameterType::INTEGER]);
    }

    /**
     * Events that end after $from and start before $to.
     *
     * @return list<array<string, mixed>>
     */
    public function between(string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT portal_id, url, title, summary, starts_at, ends_at, all_day, place, attendance, organizer
               FROM portal_events WHERE ends_at >= ? AND starts_at <= ? ORDER BY starts_at',
            [$from, $to]
        );
    }

    public function lastFetchedAt(): ?string
    {
        $value = $this->db->fetchOne('SELECT MAX(fetched_at) FROM portal_events');

        return $value === false || $value === null ? null : (string) $value;
    }
}
