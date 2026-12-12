<?php

namespace App\Repository;

use App\Community\PostTypes;
use Doctrine\DBAL\Connection;

/**
 * Posts of "Anunțuri fermieri" and "Fermier Info" (tables posts and post_photos,
 * infra/migrations/2026-12-13_posts.sql).
 *
 * Public lists show only active posts whose time is not up; the author sees all of
 * theirs, a moderator all of everyone's.
 */
class PostRepository
{
    /** Columns a form may set. */
    private const FIELDS = ['deal', 'category', 'county', 'locality', 'title', 'body', 'price', 'currency', 'price_unit', 'negotiable', 'contact_name', 'phone', 'show_email'];

    public function __construct(private Connection $db)
    {
    }

    /** @param array<string, mixed> $values from PostTypes::validate() */
    public function create(int $userId, string $kind, array $values): int
    {
        $now = new \DateTimeImmutable();
        $row = array_intersect_key($values, array_flip(self::FIELDS)) + [
            'user_id' => $userId,
            'kind' => $kind,
            'status' => 'active',
            'created_at' => $now->format('Y-m-d H:i:s'),
            'updated_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $kind === PostTypes::AD ? $now->modify('+'.PostTypes::AD_DAYS.' days')->format('Y-m-d H:i:s') : null,
        ];
        $this->db->insert('posts', $row);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values from PostTypes::validate() */
    public function update(int $id, array $values): void
    {
        $row = array_intersect_key($values, array_flip(self::FIELDS));
        $row['updated_at'] = $this->now();
        $this->db->update('posts', $row, ['id' => $id]);
    }

    /**
     * One post with its author's email and account age, any status.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT p.*, u.email AS user_email, u.created_at AS user_since FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /**
     * Active posts of a kind, newest first, with their first photo.
     *
     * @param array{codes?: list<string>, category?: string, deal?: string, q?: string} $filters
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function search(string $kind, array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = $this->visible($kind);
        if (!empty($filters['codes'])) {
            $where[] = 'p.county IN ('.implode(',', array_fill(0, count($filters['codes']), '?')).')';
            array_push($params, ...$filters['codes']);
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'p.category = ?';
            $params[] = $filters['category'];
        }
        if (($filters['deal'] ?? '') !== '') {
            $where[] = 'p.deal = ?';
            $params[] = $filters['deal'];
        }
        if (($filters['q'] ?? '') !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $where[] = '(p.title LIKE ? OR p.body LIKE ? OR p.locality LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $sql = ' FROM posts p WHERE '.implode(' AND ', $where);
        $total = (int) $this->db->fetchOne('SELECT COUNT(*)'.$sql, $params);
        $rows = $this->db->fetchAllAssociative(
            'SELECT p.*, '.self::FIRST_PHOTO.' AS photo'.$sql.' ORDER BY p.created_at DESC, p.id DESC LIMIT '.max(1, $perPage).' OFFSET '.max(0, ($page - 1) * $perPage),
            $params
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return list<array<string, mixed>> the newest active posts of a kind */
    public function latest(string $kind, int $limit = 4): array
    {
        [$where, $params] = $this->visible($kind);

        return $this->db->fetchAllAssociative(
            'SELECT p.*, '.self::FIRST_PHOTO.' AS photo FROM posts p WHERE '.implode(' AND ', $where).' ORDER BY p.created_at DESC, p.id DESC LIMIT '.max(1, $limit),
            $params
        );
    }

    /** @return array<string, int> county code => active posts of a kind */
    public function countsByCounty(string $kind): array
    {
        [$where, $params] = $this->visible($kind);
        $rows = $this->db->fetchAllKeyValue('SELECT p.county, COUNT(*) FROM posts p WHERE '.implode(' AND ', $where).' GROUP BY p.county', $params);

        return array_map('intval', $rows);
    }

    /** @return list<array<string, mixed>> all posts of an author, of one kind, newest first */
    public function byUser(int $userId, string $kind): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT p.*, '.self::FIRST_PHOTO.' AS photo FROM posts p WHERE p.user_id = ? AND p.kind = ? AND p.status <> ? ORDER BY p.created_at DESC, p.id DESC',
            [$userId, $kind, 'removed']
        );
    }

    /** @return array<string, int> kind => posts of the author that are shown now */
    public function activeCounts(int $userId): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT kind, COUNT(*) FROM posts WHERE user_id = ? AND status = ? AND (expires_at IS NULL OR expires_at > ?) GROUP BY kind',
            [$userId, 'active', $this->now()]
        );

        return array_map('intval', $rows) + [PostTypes::AD => 0, PostTypes::INFO => 0];
    }

    /** Posts made by the author since a moment (all kinds, deleted ones not counted). */
    public function countByUserSince(int $userId, \DateTimeImmutable $since): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM posts WHERE user_id = ? AND created_at >= ?', [$userId, $since->format('Y-m-d H:i:s')]);
    }

    /** @return list<array<string, mixed>> the newest posts of everyone, for moderation */
    public function forModeration(?string $status, ?string $kind, int $limit = 200): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($status !== null) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if ($kind !== null) {
            $where[] = 'p.kind = ?';
            $params[] = $kind;
        }

        return $this->db->fetchAllAssociative(
            'SELECT p.*, u.email AS user_email, '.self::FIRST_PHOTO.' AS photo FROM posts p JOIN users u ON u.id = p.user_id WHERE '.implode(' AND ', $where).' ORDER BY p.created_at DESC, p.id DESC LIMIT '.max(1, $limit),
            $params
        );
    }

    /** active, closed or removed; an ad put back to active gets a new period. */
    public function setStatus(int $id, string $status): void
    {
        $row = ['status' => $status, 'updated_at' => $this->now()];
        $post = $this->find($id);
        if ($status === 'active' && $post !== null && $post['kind'] === PostTypes::AD) {
            $row['expires_at'] = (new \DateTimeImmutable('+'.PostTypes::AD_DAYS.' days'))->format('Y-m-d H:i:s');
        }
        $this->db->update('posts', $row, ['id' => $id]);
    }

    /** @return list<string> the photo files of the post (deleted with it) */
    public function delete(int $id): array
    {
        $files = array_column($this->photos($id), 'file');
        $this->db->delete('posts', ['id' => $id]);

        return $files;
    }

    public function addView(int $id): void
    {
        $this->db->executeStatement('UPDATE posts SET views = views + 1 WHERE id = ?', [$id]);
    }

    /** @return list<array{file: string, position: int}> */
    public function photos(int $postId): array
    {
        return $this->db->fetchAllAssociative('SELECT file, position FROM post_photos WHERE post_id = ? ORDER BY position, id', [$postId]);
    }

    public function addPhoto(int $postId, string $file, int $position): void
    {
        $this->db->insert('post_photos', ['post_id' => $postId, 'file' => $file, 'position' => $position]);
    }

    public function removePhoto(int $postId, string $file): bool
    {
        return $this->db->delete('post_photos', ['post_id' => $postId, 'file' => $file]) === 1;
    }

    /**
     * Who may see a photo file: the status of its post and the author, or null when no post has it.
     *
     * @return array{status: string, user_id: int}|null
     */
    public function photoOwner(string $file): ?array
    {
        $row = $this->db->fetchAssociative('SELECT p.status, p.user_id FROM post_photos ph JOIN posts p ON p.id = ph.post_id WHERE ph.file = ?', [$file]);

        return $row === false ? null : ['status' => (string) $row['status'], 'user_id' => (int) $row['user_id']];
    }

    /** @return list<string> every photo file still used */
    public function allPhotoFiles(): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT file FROM post_photos'));
    }

    /** Deletes ads whose time ran out before a moment, and closed or removed posts last changed before it. */
    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        $at = $before->format('Y-m-d H:i:s');

        return $this->db->executeStatement(
            'DELETE FROM posts WHERE (expires_at IS NOT NULL AND expires_at < ?) OR (status <> ? AND updated_at < ?)',
            [$at, 'active', $at]
        );
    }

    private const FIRST_PHOTO = '(SELECT ph.file FROM post_photos ph WHERE ph.post_id = p.id ORDER BY ph.position, ph.id LIMIT 1)';

    /** @return array{0: list<string>, 1: list<mixed>} the conditions for "shown in public lists" */
    private function visible(string $kind): array
    {
        return [['p.kind = ?', 'p.status = ?', '(p.expires_at IS NULL OR p.expires_at > ?)'], [$kind, 'active', $this->now()]];
    }

    private function now(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
