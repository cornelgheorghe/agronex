<?php

namespace App\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** The articles (tables articles, tags, article_tags): see infra/migrations/2026-12-15_articles.sql. */
class ArticleRepository
{
    public const PER_PAGE = 18;
    private const CARD = 'a.id, a.slug, a.title, a.excerpt, a.category, a.source, a.source_url, a.published_at, a.words, a.full_text, a.status';

    public function __construct(private Connection $db)
    {
    }

    public function sourceKnown(string $hash): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM articles WHERE source_hash = ?', [$hash]) !== false;
    }

    public function titleKnown(string $titleKey): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM articles WHERE title_key = ?', [$titleKey]) !== false;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $tags
     */
    public function create(array $values, array $tags): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->insert('articles', $values + ['created_at' => $now, 'updated_at' => $now]);
        $id = (int) $this->db->lastInsertId();
        $this->setTags($id, $tags);

        return $id;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>|null    $tags   null = unchanged
     */
    public function update(int $id, array $values, ?array $tags = null): void
    {
        $this->db->update('articles', $values + ['updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        if ($tags !== null) {
            $this->setTags($id, $tags);
        }
    }

    /** @param list<string> $names */
    public function setTags(int $id, array $names): void
    {
        $this->db->delete('article_tags', ['article_id' => $id]);
        foreach ($names as $name) {
            $slug = \App\Articles\Topics::slug($name, 80);
            $this->db->executeStatement('INSERT IGNORE INTO tags (slug, name) VALUES (?, ?)', [$slug, mb_substr($name, 0, 80)]);
            $tagId = (int) $this->db->fetchOne('SELECT id FROM tags WHERE slug = ?', [$slug]);
            $this->db->executeStatement('INSERT IGNORE INTO article_tags (article_id, tag_id) VALUES (?, ?)', [$id, $tagId]);
        }
        $this->db->executeStatement('DELETE t FROM tags t LEFT JOIN article_tags at ON at.tag_id = t.id WHERE at.tag_id IS NULL');
    }

    /** @return array<string, mixed>|null the article with its tags (list of slug, name) */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM articles WHERE id = ?', [$id]);
        if ($row === false) {
            return null;
        }
        $row['tags'] = $this->db->fetchAllAssociative(
            'SELECT t.slug, t.name FROM tags t JOIN article_tags at ON at.tag_id = t.id WHERE at.article_id = ? ORDER BY t.name',
            [$id]
        );

        return $row;
    }

    /**
     * Published articles, newest first.
     *
     * @param array{category?: string, sources?: list<string|null>, tag?: string} $filter sources: null = the editors' own
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function page(array $filter, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        [$where, $params, $types] = $this->where($filter);
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM articles a WHERE $where", $params, $types);
        $offset = max(0, ($page - 1) * $perPage);
        $items = $this->db->fetchAllAssociative(
            'SELECT '.self::CARD." FROM articles a WHERE $where ORDER BY a.published_at DESC, a.id DESC LIMIT ".(int) $perPage.' OFFSET '.$offset,
            $params,
            $types
        );

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param array{category?: string, sources?: list<string|null>, tag?: string} $filter
     *
     * @return list<array<string, mixed>>
     */
    public function latest(array $filter = [], int $limit = 10): array
    {
        return $this->page($filter, 1, $limit)['items'];
    }

    /**
     * Articles sharing the most tags with this one, then the same category.
     *
     * @param array<string, mixed> $article
     *
     * @return list<array<string, mixed>>
     */
    public function related(array $article, int $limit = 4): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT '.self::CARD.', COUNT(at2.tag_id) AS shared FROM articles a
             JOIN article_tags at2 ON at2.article_id = a.id
             JOIN article_tags at1 ON at1.tag_id = at2.tag_id AND at1.article_id = ?
             WHERE a.id <> ? AND a.status = \'published\'
             GROUP BY a.id ORDER BY shared DESC, a.category = ? DESC, a.published_at DESC LIMIT '.(int) $limit,
            [$article['id'], $article['id'], $article['category']]
        );
        // Not enough with shared tags: the same category, then the latest, so the box is always full.
        foreach (['a.category = ?' => [$article['category']], '1 = 1' => []] as $where => $params) {
            if (\count($rows) >= $limit) {
                break;
            }
            $ids = array_merge([(int) $article['id']], array_map(static fn (array $r) => (int) $r['id'], $rows));
            $rows = array_merge($rows, $this->db->fetchAllAssociative(
                'SELECT '.self::CARD.' FROM articles a WHERE a.status = \'published\' AND '.$where.' AND a.id NOT IN (?) ORDER BY a.published_at DESC LIMIT '.($limit - \count($rows)),
                [...$params, $ids],
                [...array_fill(0, \count($params), \Doctrine\DBAL\ParameterType::STRING), ArrayParameterType::INTEGER]
            ));
        }

        return $rows;
    }

    /**
     * @param list<string> $words
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $words, int $limit = 20): array
    {
        [$where, $params] = Like::allWords(['a.title', 'a.body'], $words);

        return $this->db->fetchAllAssociative(
            'SELECT '.self::CARD." FROM articles a WHERE a.status = 'published' AND $where ORDER BY a.published_at DESC LIMIT ".(int) $limit,
            $params
        );
    }

    /** @return array{slug: string, name: string}|null */
    public function tag(string $slug): ?array
    {
        $row = $this->db->fetchAssociative('SELECT slug, name FROM tags WHERE slug = ?', [$slug]);

        return $row === false ? null : $row;
    }

    /** @return list<array{slug: string, name: string, n: int}> the tags of the most published articles */
    public function popularTags(int $limit = 20): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT t.slug, t.name, COUNT(*) AS n FROM tags t JOIN article_tags at ON at.tag_id = t.id JOIN articles a ON a.id = at.article_id AND a.status = 'published'
             GROUP BY t.id ORDER BY n DESC, t.name LIMIT ".(int) $limit
        );
    }

    /** @return array<string, int> category => published articles */
    public function categoryCounts(): array
    {
        $counts = [];
        foreach ($this->db->fetchAllAssociative("SELECT category, COUNT(*) AS n FROM articles WHERE status = 'published' GROUP BY category") as $row) {
            $counts[(string) $row['category']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Every article, hidden ones included, for the editors.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function forEditors(string $status, ?string $source, int $page): array
    {
        $where = ["a.status <> 'deleted'"];
        $params = [];
        if ($status !== '') {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if ($source === 'agronex') {
            $where[] = 'a.source IS NULL';
        } elseif ($source !== null && $source !== '') {
            $where[] = 'a.source = ?';
            $params[] = $source;
        }
        $sql = implode(' AND ', $where);
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM articles a WHERE $sql", $params);
        $items = $this->db->fetchAllAssociative(
            'SELECT '.self::CARD.", a.intro IS NOT NULL AS has_intro FROM articles a WHERE $sql ORDER BY a.published_at DESC, a.id DESC LIMIT 30 OFFSET ".max(0, ($page - 1) * 30),
            $params
        );

        return ['items' => $items, 'total' => $total];
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->update('articles', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('articles', ['id' => $id]);
        $this->db->executeStatement('DELETE t FROM tags t LEFT JOIN article_tags at ON at.tag_id = t.id WHERE at.tag_id IS NULL');
    }

    /**
     * News entries saved before articles existed (or whose import failed), newest first.
     *
     * @return list<array{source: string, url: string, title: string, summary: ?string, published_at: string}>
     */
    public function missingFromNews(int $days, int $limit): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT n.source, n.url, n.title, n.summary, n.published_at FROM news_items n LEFT JOIN articles a ON a.source_hash = n.url_hash
             WHERE a.id IS NULL AND n.published_at >= ? ORDER BY n.published_at DESC LIMIT '.(int) $limit,
            [(new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s')]
        );
    }

    /** @return list<array{id: int, slug: string, updated_at: string}> */
    public function forSitemap(): array
    {
        return $this->db->fetchAllAssociative("SELECT id, slug, updated_at FROM articles WHERE status = 'published' ORDER BY published_at DESC LIMIT 5000");
    }

    /**
     * @param array{category?: string, sources?: list<string|null>, tag?: string} $filter
     *
     * @return array{0: string, 1: list<mixed>, 2: list<mixed>}
     */
    private function where(array $filter): array
    {
        $where = ["a.status = 'published'"];
        $params = [];
        $types = [];
        if (($filter['category'] ?? '') !== '') {
            $where[] = 'a.category = ?';
            $params[] = $filter['category'];
            $types[] = \Doctrine\DBAL\ParameterType::STRING;
        }
        if (isset($filter['sources'])) {
            $named = array_values(array_filter($filter['sources'], static fn ($s) => $s !== null));
            $parts = [];
            if ($named !== []) {
                $parts[] = 'a.source IN (?)';
                $params[] = $named;
                $types[] = ArrayParameterType::STRING;
            }
            if (\in_array(null, $filter['sources'], true)) {
                $parts[] = 'a.source IS NULL';
            }
            $where[] = $parts === [] ? '1 = 0' : '('.implode(' OR ', $parts).')';
        }
        if (($filter['tag'] ?? '') !== '') {
            $where[] = 'a.id IN (SELECT at.article_id FROM article_tags at JOIN tags t ON t.id = at.tag_id WHERE t.slug = ?)';
            $params[] = $filter['tag'];
            $types[] = \Doctrine\DBAL\ParameterType::STRING;
        }

        return [implode(' AND ', $where), $params, $types];
    }
}
