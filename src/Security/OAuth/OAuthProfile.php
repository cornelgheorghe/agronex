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
        /** The provider vouches for who owns the address, enough to join an existing account. */
        public readonly bool $emailAuthoritative = false,
    ) {
    }

    /** Normalizes raw provider values: trims, lowercases the email, drops invalid or oversized values. */
    public static function create(string $provider, string $subject, mixed $email, bool $emailVerified, mixed $name, mixed $avatarUrl = null, bool $emailAuthoritative = false): self
    {
        if ($subject === '' || strlen($subject) > 190) {
            throw new OAuthException(sprintf('Invalid subject from %s.', $provider));
        }

        $email = is_string($email) ? strtolower(trim($email)) : '';
        $email = $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;

        $name = is_string($name) ? trim(preg_replace('/\s+/u', ' ', $name) ?? '') : '';
        $name = $name !== '' ? mb_substr($name, 0, 190) : null;

        $avatarUrl = is_string($avatarUrl) && str_starts_with($avatarUrl, 'https://') && strlen($avatarUrl) <= 500 ? $avatarUrl : null;

        $verified = $email !== null && $emailVerified;

        return new self($provider, $subject, $email, $verified, $name, $avatarUrl, $verified && $emailAuthoritative);
    }
}
