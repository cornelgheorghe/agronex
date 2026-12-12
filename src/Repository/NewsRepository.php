<?php

namespace App\Repository;

use App\News\NewsItem;
use Doctrine\DBAL\Connection;

/** News entries collected by app:news:fetch (table news_items). */
class NewsRepository
{
    /** News older than this is deleted by prune() and not saved in the first place. */
    public const KEEP_DAYS = 400;

    public function __construct(private Connection $db)
    {
    }

    public function isKnown(string $url): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM news_items WHERE url_hash = ?', [hash('sha256', $url)]) !== false;
    }

    /** @return bool true when the entry is new */
    public function save(NewsItem $item): bool
    {
        return $this->db->executeStatement(
            'INSERT IGNORE INTO news_items (source, url, url_hash, title, summary, published_at, fetched_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $item->source,
                $item->url,
                hash('sha256', $item->url),
                $item->title,
                $item->summary !== '' ? $item->summary : null,
                $item->publishedAt->format('Y-m-d H:i:s'),
                date('Y-m-d H:i:s'),
            ]
        ) === 1;
    }

    /**
     * Newest first. The same announcement is often published by both MADR and
     * APIA: only its first copy is listed.
     *
     * @param list<string> $sources
     *
     * @return list<array{source: string, url: string, title: string, summary: ?string, published_at: string}>
     */
    public function latest(array $sources, int $limit = 30): array
    {
        if ($sources === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT source, url, title, summary, published_at FROM news_items WHERE source IN (?) ORDER BY published_at DESC, id DESC LIMIT '.(int) ($limit * 2),
            [$sources],
            [\Doctrine\DBAL\ArrayParameterType::STRING]
        );

        return self::withoutDuplicates($rows, $limit);
    }

    /**
     * @param list<array<string, mixed>> $rows newest first
     *
     * @return list<array<string, mixed>>
     */
    protected static function withoutDuplicates(array $rows, int $limit): array
    {
        $seen = [];
        $list = [];
        foreach ($rows as $row) {
            $key = mb_substr(preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $row['title'])) ?? '', 0, 70);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $list[] = $row;
            if (\count($list) === $limit) {
                break;
            }
        }

        return $list;
    }

    /**
     * Stories with every word in the title or summary, newest first.
     *
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $words, int $limit = 20): array
    {
        [$where, $params] = Like::allWords(['title', 'summary'], $words);
        $rows = $this->db->fetchAllAssociative(
            "SELECT source, url, title, summary, published_at FROM news_items WHERE $where ORDER BY published_at DESC, id DESC LIMIT ".(int) ($limit * 2),
            $params
        );

        return self::withoutDuplicates($rows, $limit);
    }

    /** How many stories were published since the given moment (copies of the same announcement counted once). */
    public function countSince(\DateTimeImmutable $since): int
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT title FROM news_items WHERE published_at >= ? ORDER BY published_at DESC LIMIT 500',
            [$since->format('Y-m-d H:i:s')]
        );

        return \count(self::withoutDuplicates($rows, 500));
    }

    public function lastFetchedAt(): ?string
    {
        $value = $this->db->fetchOne('SELECT MAX(fetched_at) FROM news_items');

        return $value === false || $value === null ? null : (string) $value;
    }

    public function prune(): int
    {
        return $this->db->executeStatement(
            'DELETE FROM news_items WHERE published_at < ?',
            [(new \DateTimeImmutable('-'.self::KEEP_DAYS.' days'))->format('Y-m-d H:i:s')]
        );
    }
}
