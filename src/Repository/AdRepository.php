<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Ads sold directly (tables ads and ad_stats, infra/migrations/2026-12-14_ads.sql).
 * Counts are per campaign and day only: no visitor data.
 */
class AdRepository
{
    private const FIELDS = ['name', 'advertiser', 'slot', 'image', 'image_w', 'image_h', 'mobile_image', 'mobile_w', 'mobile_h', 'link_url', 'alt', 'headline', 'body', 'pages', 'starts_on', 'ends_on', 'weight', 'active'];

    public function __construct(private Connection $db)
    {
    }

    /** @return list<array<string, mixed>> the campaigns to show on a day */
    public function live(\DateTimeImmutable $day): array
    {
        $d = $day->format('Y-m-d');

        return $this->db->fetchAllAssociative('SELECT * FROM ads WHERE active = 1 AND starts_on <= ? AND (ends_on IS NULL OR ends_on >= ?)', [$d, $d]);
    }

    /** @return list<array<string, mixed>> every campaign, newest first, with its totals */
    public function all(): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT a.*, COALESCE(SUM(s.impressions), 0) AS impressions, COALESCE(SUM(s.clicks), 0) AS clicks
             FROM ads a LEFT JOIN ad_stats s ON s.ad_id = a.id GROUP BY a.id ORDER BY a.active DESC, a.starts_on DESC, a.id DESC'
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ads WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function create(array $values): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->insert('ads', array_intersect_key($values, array_flip(self::FIELDS)) + ['created_at' => $now, 'updated_at' => $now]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values): void
    {
        $this->db->update('ads', array_intersect_key($values, array_flip(self::FIELDS)) + ['updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('ads', ['id' => $id]);
    }

    /** @param array<int, int> $counts campaign id => impressions */
    public function addImpressions(array $counts, \DateTimeImmutable $day): void
    {
        foreach ($counts as $id => $n) {
            $this->db->executeStatement(
                'INSERT INTO ad_stats (ad_id, day, impressions, clicks) VALUES (?, ?, ?, 0) ON DUPLICATE KEY UPDATE impressions = impressions + ?',
                [$id, $day->format('Y-m-d'), $n, $n]
            );
        }
    }

    public function addClick(int $id, \DateTimeImmutable $day): void
    {
        $this->db->executeStatement(
            'INSERT INTO ad_stats (ad_id, day, impressions, clicks) VALUES (?, ?, 0, 1) ON DUPLICATE KEY UPDATE clicks = clicks + 1',
            [$id, $day->format('Y-m-d')]
        );
    }

    /** @return list<array{day: string, impressions: int, clicks: int}> the campaign's days, newest first */
    public function stats(int $id): array
    {
        return $this->db->fetchAllAssociative('SELECT day, impressions, clicks FROM ad_stats WHERE ad_id = ? ORDER BY day DESC', [$id]);
    }
}
