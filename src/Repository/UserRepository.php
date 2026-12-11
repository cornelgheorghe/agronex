<?php

namespace App\Repository;

use App\Security\OAuth\OAuthProfile;
use App\Security\User;
use Doctrine\DBAL\Connection;

class UserRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function find(int $id): ?User
    {
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE id = ?', [$id]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->fetchAssociative('SELECT * FROM users WHERE email = ?', [$email]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByIdentity(string $provider, string $subject): ?User
    {
        $row = $this->db->fetchAssociative(
            'SELECT u.* FROM users u JOIN user_identities i ON i.user_id = u.id WHERE i.provider = ? AND i.subject = ?',
            [$provider, $subject]
        );

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Creates the account together with its first identity. The email is stored
     * on the account only when the provider vouches for it ($accountEmail), so an
     * unverified address can never be used later to link another login to it.
     */
    public function create(OAuthProfile $profile, ?string $accountEmail): int
    {
        return $this->db->transactional(function (Connection $db) use ($profile, $accountEmail): int {
            $db->insert('users', [
                'email' => $accountEmail,
                'name' => $profile->name,
                'avatar_url' => $profile->avatarUrl,
                'roles' => 'ROLE_USER',
                'last_login_at' => $this->now(),
            ]);
            $id = (int) $db->lastInsertId();
            $this->insertIdentity($db, $id, $profile);

            return $id;
        });
    }

    /** Creates an email + password account, once its owner has confirmed the address. */
    public function createWithPassword(string $email, string $passwordHash): int
    {
        $this->db->insert('users', [
            'email' => $email,
            'password_hash' => $passwordHash,
            'roles' => 'ROLE_USER',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function setPassword(int $userId, string $passwordHash): void
    {
        $this->db->update('users', ['password_hash' => $passwordHash], ['id' => $userId]);
    }

    public function addIdentity(int $userId, OAuthProfile $profile): void
    {
        $this->insertIdentity($this->db, $userId, $profile);
    }

    /** Records the login and fills in name/avatar if the account has none yet. */
    public function recordLogin(int $userId, OAuthProfile $profile): void
    {
        $now = $this->now();
        $this->db->executeStatement(
            'UPDATE users SET last_login_at = ?, name = COALESCE(name, ?), avatar_url = COALESCE(avatar_url, ?) WHERE id = ?',
            [$now, $profile->name, $profile->avatarUrl, $userId]
        );
        $this->db->executeStatement(
            'UPDATE user_identities SET last_login_at = ?, email = ? WHERE provider = ? AND subject = ?',
            [$now, $profile->email, $profile->provider, $profile->subject]
        );
    }

    private function insertIdentity(Connection $db, int $userId, OAuthProfile $profile): void
    {
        $db->insert('user_identities', [
            'user_id' => $userId,
            'provider' => $profile->provider,
            'subject' => $profile->subject,
            'email' => $profile->email,
            'last_login_at' => $this->now(),
        ]);
    }

    private function now(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): User
    {
        $roles = array_values(array_filter(array_map('trim', explode(',', (string) $row['roles']))));

        return new User((int) $row['id'], $row['email'], $row['name'], $row['avatar_url'], $roles, $row['password_hash'] ?? null);
    }
}
