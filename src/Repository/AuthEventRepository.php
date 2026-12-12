<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The security log: sign-ins, failed attempts and account changes, for the account owner
 * (dashboard → Securitate) and the site administrator (/admin/securitate, app:auth:audit).
 * Writing never breaks a sign-in: if the table is missing or the database fails, the event
 * is only reported to the PHP log.
 */
class AuthEventRepository
{
    public const KEEP_DAYS = 90;

    /** event => what the account owner reads */
    public const EVENTS = [
        'login' => 'Autentificare reușită',
        'login_failed' => 'Încercare de autentificare eșuată',
        'logout' => 'Deconectare',
        'signup' => 'Cerere de cont nou cu această adresă (am trimis un email)',
        'email_confirmed' => 'Adresa de email confirmată',
        'account_created' => 'Cont creat',
        'identity_linked' => 'Metodă de autentificare adăugată la cont',
        'reset_requested' => 'Cerere de resetare a parolei',
        'password_changed' => 'Parolă schimbată',
    ];

    public const METHODS = ['password' => 'Email și parolă', 'google' => 'Google', 'facebook' => 'Facebook'];

    public const DETAILS = [
        'bad_credentials' => 'email sau parolă greșită',
        'too_many' => 'blocat după prea multe încercări',
        'csrf' => 'formular expirat',
        'empty' => 'formular necompletat',
        'cancelled' => 'anulat la furnizor',
        'expired' => 'sesiune expirată',
        'provider_error' => 'furnizorul a refuzat',
        'email_conflict' => 'adresă folosită de alt cont',
        'disabled' => 'metodă dezactivată',
    ];

    public function __construct(private Connection $db, private ?LoggerInterface $logger = null)
    {
    }

    public function record(string $event, ?int $userId, ?string $method, ?Request $request, ?string $detail = null): void
    {
        try {
            $this->db->insert('auth_events', [
                'user_id' => $userId,
                'event' => substr($event, 0, 30),
                'method' => $method === null ? null : substr($method, 0, 20),
                'detail' => $detail === null ? null : substr($detail, 0, 40),
                'ip' => $request?->getClientIp() === null ? null : substr((string) $request->getClientIp(), 0, 45),
                'user_agent' => $request === null ? null : (mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255) ?: null),
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
        } catch (DbalException $e) {
            $this->logger?->warning('Security log unavailable: {reason}', ['reason' => $e->getMessage()]);
        }
    }

    /** @return list<array<string, mixed>> the account's latest events, newest first */
    public function forUser(int $userId, int $limit = 30): array
    {
        try {
            return $this->db->fetchAllAssociative(
                'SELECT event, method, detail, ip, user_agent, created_at FROM auth_events WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT '.max(1, min($limit, 200)),
                [$userId]
            );
        } catch (DbalException $e) {
            $this->logger?->warning('Security log unavailable: {reason}', ['reason' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Events since a moment, newest first, with the account's email, for the administrator.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(\DateTimeImmutable $since, ?string $event = null, ?string $email = null, ?string $ip = null, int $limit = 200): array
    {
        $sql = 'SELECT e.id, e.event, e.method, e.detail, e.ip, e.user_agent, e.created_at, e.user_id, u.email
                FROM auth_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.created_at >= ?';
        $params = [$since->format('Y-m-d H:i:s')];
        if ($event !== null && $event !== '') {
            $sql .= ' AND e.event = ?';
            $params[] = $event;
        }
        if ($email !== null && $email !== '') {
            $sql .= ' AND u.email = ?';
            $params[] = mb_strtolower(trim($email));
        }
        if ($ip !== null && $ip !== '') {
            $sql .= ' AND e.ip = ?';
            $params[] = $ip;
        }

        return $this->db->fetchAllAssociative($sql.' ORDER BY e.created_at DESC, e.id DESC LIMIT '.max(1, min($limit, 1000)), $params);
    }

    /**
     * Counts by event, and the addresses with most failed attempts, since a moment.
     *
     * @return array{events: array<string, int>, failing_ips: list<array{ip: string, failures: int, accounts: int, last: string}>}
     */
    public function summary(\DateTimeImmutable $since): array
    {
        $from = $since->format('Y-m-d H:i:s');
        $events = [];
        foreach ($this->db->fetchAllAssociative('SELECT event, COUNT(*) AS n FROM auth_events WHERE created_at >= ? GROUP BY event', [$from]) as $row) {
            $events[(string) $row['event']] = (int) $row['n'];
        }
        $ips = $this->db->fetchAllAssociative(
            "SELECT ip, COUNT(*) AS failures, COUNT(DISTINCT user_id) AS accounts, MAX(created_at) AS last
             FROM auth_events WHERE event = 'login_failed' AND ip IS NOT NULL AND created_at >= ?
             GROUP BY ip ORDER BY failures DESC LIMIT 10",
            [$from]
        );

        return [
            'events' => $events,
            'failing_ips' => array_map(static fn (array $r): array => ['ip' => (string) $r['ip'], 'failures' => (int) $r['failures'], 'accounts' => (int) $r['accounts'], 'last' => (string) $r['last']], $ips),
        ];
    }

    /**
     * How many of these events came from one IP address since a moment (0 without an address,
     * or when the log cannot be read: a missing log must not lock everyone out).
     *
     * @param list<string> $events
     */
    public function countFromIp(array $events, ?string $ip, \DateTimeImmutable $since): int
    {
        if ($ip === null || $events === []) {
            return 0;
        }
        try {
            return (int) $this->db->fetchOne(
                'SELECT COUNT(*) FROM auth_events WHERE ip = ? AND created_at >= ? AND event IN ('.implode(',', array_fill(0, count($events), '?')).')',
                [$ip, $since->format('Y-m-d H:i:s'), ...$events]
            );
        } catch (DbalException $e) {
            $this->logger?->warning('Security log unavailable: {reason}', ['reason' => $e->getMessage()]);

            return 0;
        }
    }

    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        try {
            return $this->db->executeStatement('DELETE FROM auth_events WHERE created_at < ?', [$before->format('Y-m-d H:i:s')]);
        } catch (DbalException $e) {
            $this->logger?->warning('Security log unavailable: {reason}', ['reason' => $e->getMessage()]);

            return 0;
        }
    }

    /** "Chrome pe Windows", from a User-Agent header; good enough to recognise one's own devices. */
    public static function device(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        if ($ua === '') {
            return 'dispozitiv necunoscut';
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'alt browser',
        };
        $system = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $system === null ? $browser : $browser.' pe '.$system;
    }
}
