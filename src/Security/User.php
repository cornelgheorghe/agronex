<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * AgroNex account. People sign in with Google/Facebook (user_identities) or
 * with email + password; an account may have both. The email stored on an
 * account is always one its owner has proven, by a provider or by the
 * confirmation link.
 */
final class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @param list<string> $roles */
    public function __construct(
        private int $id,
        private ?string $email,
        private ?string $name,
        private ?string $avatarUrl,
        private array $roles = [],
        private ?string $passwordHash = null,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarUrl;
    }

    public function getDisplayName(): string
    {
        return $this->name ?? $this->email ?? 'Utilizator AgroNex';
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** The internal account id: stable even when the provider email changes. */
    public function getUserIdentifier(): string
    {
        return (string) $this->id;
    }

    /** The password hash, or null for accounts that only use Google/Facebook. */
    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    /** Kept for Symfony 7.x compatibility; only the hash is held, nothing to erase. */
    public function eraseCredentials(): void
    {
    }
}
