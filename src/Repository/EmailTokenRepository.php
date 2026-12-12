<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * One-time links sent by email: account confirmation ("register") and
 * password reset ("reset"). Only a SHA-256 of each token is stored, so a
 * leaked database does not leak usable links.
 *
 * A pending registration is only a link: the account is created, with a
 * password chosen on the page the link opens, by whoever controls the mailbox,
 * so nobody can pre-create an account on someone else's email. (The
 * password_hash column is left from an earlier design and stays empty.)
 */
class EmailTokenRepository
{
    public const REGISTER = 'register';
    public const RESET = 'reset';
    /** Rows that only count towards the email-sending limit. */
    public const NOTICE = 'notice';

    public function __construct(private Connection $db)
    {
    }

    /** @return string the raw token, to put in the emailed link */
    public function create(string $purpose, string $email, int $ttlSeconds, ?int $userId = null, ?string $passwordHash = null): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = new \DateTimeImmutable();
        $this->db->insert('email_tokens', [
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $token),
            'email' => $email,
            'user_id' => $userId,
            'password_hash' => $passwordHash,
            'expires_at' => $now->modify("+$ttlSeconds seconds")->format('Y-m-d H:i:s'),
            'created_at' => $now->format('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    /** Account emails of any kind sent since a moment, for every address together. */
    public function countAllSince(\DateTimeImmutable $since): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM email_tokens WHERE created_at >= ?', [$since->format('Y-m-d H:i:s')]);
    }

    /** @return array<string, mixed>|null the unused, unexpired row for this token */
    public function findValid(string $purpose, string $token): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM email_tokens WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), $purpose, $this->now()]
        );

        return $row === false ? null : $row;
    }

    /**
     * Marks the token used and returns its row; null when it is unknown, expired
     * or already used. The conditional UPDATE makes each link work exactly once,
     * even for two simultaneous clicks.
     *
     * @return array<string, mixed>|null
     */
    public function consume(string $purpose, string $token): ?array
    {
        $row = $this->findValid($purpose, $token);
        if ($row === null) {
            return null;
        }
        $updated = $this->db->executeStatement(
            'UPDATE email_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL',
            [$this->now(), $row['id']]
        );

        return $updated === 1 ? $row : null;
    }

    /** Makes every open link of this kind for the address unusable. */
    public function invalidate(string $purpose, string $email): void
    {
        $this->db->executeStatement(
            'UPDATE email_tokens SET used_at = ? WHERE purpose = ? AND email = ? AND used_at IS NULL',
            [$this->now(), $purpose, $email]
        );
    }

    /** How many emails were sent to this address in the last hour, for limiting. */
    public function countRecent(string $email): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM email_tokens WHERE email = ? AND created_at > ?',
            [$email, (new \DateTimeImmutable('-1 hour'))->format('Y-m-d H:i:s')]
        );
    }

    /** Removes links (and pending sign-ups) created before the given moment. */
    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        return $this->db->executeStatement('DELETE FROM email_tokens WHERE created_at < ?', [$before->format('Y-m-d H:i:s')]);
    }

    private function now(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
