<?php

namespace App\Security\OAuth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Keeps the per-login secrets (state, nonce, PKCE verifier, return path) in a
 * short-lived signed cookie limited to /connect, so they live exactly as long
 * as one login attempt and need no server-side storage. SameSite=Lax is enough:
 * Google and Facebook return with a top-level GET redirect.
 */
final class OAuthStateStore
{
    public const COOKIE = 'agx_oauth';
    private const PATH = '/connect';
    private const TTL = 600;

    public function __construct(#[Autowire('%kernel.secret%')] private string $secret)
    {
    }

    /** @return array{state: string, nonce: string, verifier: string, cookie: Cookie} */
    public function begin(Request $request, string $provider, ?string $target): array
    {
        $data = [
            'p' => $provider,
            's' => self::random(),
            'n' => self::random(),
            'v' => self::random(48),
            't' => self::safeTarget($target),
            'e' => time() + self::TTL,
        ];
        $payload = self::b64(json_encode($data, JSON_THROW_ON_ERROR));
        $value = $payload.'.'.$this->sign($payload);

        return ['state' => $data['s'], 'nonce' => $data['n'], 'verifier' => $data['v'], 'cookie' => $this->cookie($request, $value, time() + self::TTL)];
    }

    /**
     * Checks the state returned by the provider against the cookie.
     *
     * @return array{nonce: string, verifier: string, target: ?string}
     */
    public function consume(Request $request, string $provider, string $state): array
    {
        $expired = new CustomUserMessageAuthenticationException('Sesiunea de autentificare a expirat. Te rugăm să încerci din nou.');

        $parts = explode('.', (string) $request->cookies->get(self::COOKIE, ''), 2);
        if (count($parts) !== 2 || !hash_equals($this->sign($parts[0]), $parts[1])) {
            throw $expired;
        }
        $data = json_decode(self::unb64($parts[0]), true);
        if (!is_array($data) || ($data['e'] ?? 0) < time() || ($data['p'] ?? null) !== $provider
            || $state === '' || !hash_equals((string) ($data['s'] ?? ''), $state)) {
            throw $expired;
        }

        return ['nonce' => (string) $data['n'], 'verifier' => (string) $data['v'], 'target' => self::safeTarget($data['t'] ?? null)];
    }

    public function clear(Request $request, Response $response): void
    {
        $response->headers->setCookie($this->cookie($request, '', 1));
    }

    /** Only same-site relative paths, so the login can never redirect off-site. */
    public static function safeTarget(mixed $target): ?string
    {
        if (!is_string($target) || $target === '') {
            return null;
        }
        if (preg_match('#^https?://[^/]+(/.*)?$#i', $target, $m)) {
            $target = $m[1] ?? '/';
        }

        return str_starts_with($target, '/') && !str_starts_with($target, '//') && !str_contains($target, '\\')
            && !preg_match('/[\x00-\x1F]/', $target) ? $target : null;
    }

    private function cookie(Request $request, string $value, int $expires): Cookie
    {
        return Cookie::create(self::COOKIE, $value, $expires, self::PATH, null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    private function sign(string $payload): string
    {
        return self::b64(hash_hmac('sha256', 'oauth-state|'.$payload, $this->secret, true));
    }

    private static function random(int $bytes = 24): string
    {
        return self::b64(random_bytes($bytes));
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
