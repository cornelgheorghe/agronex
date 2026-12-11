<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/** Funding calls and programmes copied from oportunitati-ue.gov.ro by app:funding:fetch. */
class FundingRepository
{
    public const OPEN = 'open';
    public const UPCOMING = 'upcoming';
    public const CLOSED = 'closed';

    /** Closed calls stay listed this long. */
    private const CLOSED_DAYS = 365;

    public function __construct(private Connection $db)
    {
    }

    /** @return array<int, string> portal id => portal modified time, for one table */
    public function modifiedTimes(string $kind): array
    {
        $table = $kind === 'program' ? 'funding_programs' : 'funding_calls';
        $times = [];
        foreach ($this->db->fetchAllAssociative("SELECT portal_id, portal_modified FROM $table") as $row) {
            $times[(int) $row['portal_id']] = (string) $row['portal_modified'];
        }

        return $times;
    }

    /** @param array<string, mixed> $call */
    public function saveCall(array $call): void
    {
        $this->upsert('funding_calls', [
            'portal_id' => $call['id'],
            'url' => $call['url'],
            'title' => $call['title'],
            'program' => $call['program'],
            'program_url' => $call['program_url'],
            'beneficiaries' => $call['beneficiaries'],
            'budget' => $call['budget'],
            'call_type' => $call['call_type'],
            'opens_at' => $call['opens_at'],
            'closes_at' => $call['closes_at'],
            'guide_url' => $call['guide_url'],
            'portal_modified' => $call['modified'],
            'fetched_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string, mixed> $program */
    public function saveProgram(array $program): void
    {
        $this->upsert('funding_programs', [
            'portal_id' => $program['id'],
            'url' => $program['url'],
            'title' => $program['title'],
            'summary' => $program['summary'],
            'budget' => $program['budget'],
            'institution' => $program['institution'],
            'beneficiaries' => $program['beneficiaries'],
            'active' => $program['active'] === null ? null : (int) $program['active'],
            'portal_modified' => $program['modified'],
            'fetched_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Drops what the portal no longer lists.
     *
     * @param list<int> $keep portal ids still listed
     */
    public function removeOthers(string $kind, array $keep): int
    {
        $table = $kind === 'program' ? 'funding_programs' : 'funding_calls';
        if ($keep === []) {
            return 0;
        }

        return $this->db->executeStatement(
            "DELETE FROM $table WHERE portal_id NOT IN (?)",
            [$keep],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER]
        );
    }

    /**
     * Calls in one state, the most urgent first. A call without dates cannot be
     * placed and is not listed.
     *
     * @return list<array<string, mixed>>
     */
    public function calls(string $state, int $limit = 60): array
    {
        $now = date('Y-m-d H:i:s');
        [$where, $order, $params] = match ($state) {
            self::OPEN => [
                '(opens_at IS NULL OR opens_at <= ?) AND closes_at >= ?',
                'closes_at ASC',
                [$now, $now],
            ],
            self::UPCOMING => ['opens_at > ?', 'opens_at ASC', [$now]],
            self::CLOSED => [
                'closes_at < ? AND closes_at >= ?',
                'closes_at DESC',
                [$now, date('Y-m-d H:i:s', strtotime('-'.self::CLOSED_DAYS.' days'))],
            ],
        };

        return $this->db->fetchAllAssociative(
            "SELECT * FROM funding_calls WHERE $where ORDER BY $order LIMIT ".(int) $limit,
            $params
        );
    }

    /** @return array<string, int> state => number of calls */
    public function counts(): array
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->fetchAssociative(
            'SELECT
                SUM((opens_at IS NULL OR opens_at <= ?) AND closes_at >= ?) AS open,
                SUM(opens_at > ?) AS upcoming,
                SUM(closes_at < ? AND closes_at >= ?) AS closed
             FROM funding_calls',
            [$now, $now, $now, $now, date('Y-m-d H:i:s', strtotime('-'.self::CLOSED_DAYS.' days'))]
        ) ?: [];

        return [
            self::OPEN => (int) ($row['open'] ?? 0),
            self::UPCOMING => (int) ($row['upcoming'] ?? 0),
            self::CLOSED => (int) ($row['closed'] ?? 0),
        ];
    }

    /**
     * Programmes with how many of their calls are open now, those with open
     * calls first.
     *
     * @return list<array<string, mixed>>
     */
    public function programs(): array
    {
        $now = date('Y-m-d H:i:s');

        return $this->db->fetchAllAssociative(
            'SELECT p.*,
                (SELECT COUNT(*) FROM funding_calls c WHERE c.program_url = p.url
                    AND (c.opens_at IS NULL OR c.opens_at <= ?) AND c.closes_at >= ?) AS open_calls,
                (SELECT COUNT(*) FROM funding_calls c WHERE c.program_url = p.url) AS all_calls
             FROM funding_programs p
             ORDER BY open_calls DESC, all_calls DESC, p.title ASC',
            [$now, $now]
        );
    }

    /**
     * Calls with every word in the title, programme or beneficiaries: open ones
     * first (by deadline), then the rest, newest deadline first.
     *
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    public function searchCalls(array $words, int $limit = 20): array
    {
        [$where, $params] = Like::allWords(['title', 'program', 'beneficiaries'], $words);
        $now = date('Y-m-d H:i:s');

        return $this->db->fetchAllAssociative(
            "SELECT * FROM funding_calls WHERE $where
             ORDER BY (closes_at >= ?) DESC, CASE WHEN closes_at >= ? THEN closes_at END ASC, closes_at DESC
             LIMIT ".(int) $limit,
            [...$params, $now, $now]
        );
    }

    /**
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    public function searchPrograms(array $words, int $limit = 10): array
    {
        [$where, $params] = Like::allWords(['title', 'summary', 'beneficiaries'], $words);

        return $this->db->fetchAllAssociative("SELECT * FROM funding_programs WHERE $where ORDER BY title LIMIT ".(int) $limit, $params);
    }

    public function lastFetchedAt(): ?string
    {
        $value = $this->db->fetchOne('SELECT MAX(fetched_at) FROM funding_calls');

        return $value === false || $value === null ? null : (string) $value;
    }

    /** @param array<string, mixed> $row */
    private function upsert(string $table, array $row): void
    {
        $columns = array_keys($row);
        $updates = implode(', ', array_map(static fn (string $c) => "$c = VALUES($c)", array_diff($columns, ['portal_id'])));
        $this->db->executeStatement(
            sprintf('INSERT INTO %s (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s', $table, implode(', ', $columns), implode(', ', array_fill(0, \count($columns), '?')), $updates),
            array_values($row)
        );
    }
}
