<?php

namespace App\Security\OAuth;

/** What AgroNex keeps from a successful provider login. */
final class OAuthProfile
{
    public function __construct(
        public readonly string $provider,
        public readonly string $subject,
        public readonly ?string $email,
        public readonly bool $emailVerified,
        public readonly ?string $name,
        public readonly ?string $avatarUrl = null,
    ) {
    }

    /** Normalizes raw provider values: trims, lowercases the email, drops invalid or oversized values. */
    public static function create(string $provider, string $subject, mixed $email, bool $emailVerified, mixed $name, mixed $avatarUrl = null): self
    {
        if ($subject === '' || strlen($subject) > 190) {
            throw new OAuthException(sprintf('Invalid subject from %s.', $provider));
        }

        $email = is_string($email) ? strtolower(trim($email)) : '';
        $email = $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;

        $name = is_string($name) ? trim(preg_replace('/\s+/u', ' ', $name) ?? '') : '';
        $name = $name !== '' ? mb_substr($name, 0, 190) : null;

        $avatarUrl = is_string($avatarUrl) && str_starts_with($avatarUrl, 'https://') && strlen($avatarUrl) <= 500 ? $avatarUrl : null;

        return new self($provider, $subject, $email, $email !== null && $emailVerified, $name, $avatarUrl);
    }
}
