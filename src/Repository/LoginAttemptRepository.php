<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Failed password logins, to slow down password guessing. The tight limit is per address
 * and IP together, so a stranger cannot lock someone out of their account just by typing
 * wrong passwords for it; a much higher limit per address still stops a distributed attack.
 */
class LoginAttemptRepository
{
    private const WINDOW = '-15 minutes';
    private const MAX_PER_EMAIL_AND_IP = 5;
    private const MAX_PER_EMAIL = 50;
    private const MAX_PER_IP = 30;

    public function __construct(private Connection $db)
    {
    }

    public function tooMany(string $email, ?string $ip): bool
    {
        $since = (new \DateTimeImmutable(self::WINDOW))->format('Y-m-d H:i:s');
        $byEmail = (int) $this->db->fetchOne('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND created_at > ?', [$email, $since]);
        $byIp = $ip === null ? 0 : (int) $this->db->fetchOne('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > ?', [$ip, $since]);
        $byPair = $ip === null ? $byEmail : (int) $this->db->fetchOne('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND created_at > ?', [$email, $ip, $since]);

        return $byPair >= self::MAX_PER_EMAIL_AND_IP || $byEmail >= self::MAX_PER_EMAIL || $byIp >= self::MAX_PER_IP;
    }

    public function recordFailure(string $email, ?string $ip): void
    {
        $this->db->insert('login_attempts', [
            'email' => mb_substr($email, 0, 190),
            'ip' => $ip === null ? null : substr($ip, 0, 45),
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ]);
        // Keep the table small without a cron job.
        if (random_int(1, 50) === 1) {
            $this->db->executeStatement('DELETE FROM login_attempts WHERE created_at < ?', [(new \DateTimeImmutable('-1 day'))->format('Y-m-d H:i:s')]);
        }
    }

    /** Removes attempts recorded before the given moment. */
    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        return $this->db->executeStatement('DELETE FROM login_attempts WHERE created_at < ?', [$before->format('Y-m-d H:i:s')]);
    }

    public function clear(string $email): void
    {
        $this->db->executeStatement('DELETE FROM login_attempts WHERE email = ?', [$email]);
    }
}
