<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * AgroNex account. Accounts are created and accessed only through SSO
 * providers (see user_identities), so there is no password.
 */
final class User implements UserInterface
{
    /** @param list<string> $roles */
    public function __construct(
        private int $id,
        private ?string $email,
        private ?string $name,
        private ?string $avatarUrl,
        private array $roles = [],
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

    /** Kept for Symfony 7.x compatibility; there are no credentials to erase. */
    public function eraseCredentials(): void
    {
    }
}
