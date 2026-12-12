<?php

namespace App\Security;

use App\Repository\AuthEventRepository;
use App\Repository\UserRepository;
use App\Security\OAuth\OAuthProfile;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Finds or creates the AgroNex account for a provider login.
 *
 * A login from a new provider joins an existing account only when that
 * provider vouches for who owns the address (OAuthProfile::$emailAuthoritative:
 * Gmail and Workspace addresses at Google). Otherwise anyone able to put an
 * arbitrary address on some provider account could take over someone else's
 * AgroNex account; they are asked to sign in the way they first did.
 */
final class AccountLinker
{
    public function __construct(
        private UserRepository $users,
        private ?AuthEventRepository $log = null,
        private ?RequestStack $requests = null,
    ) {
    }

    public function resolve(OAuthProfile $profile): User
    {
        try {
            return $this->doResolve($profile);
        } catch (UniqueConstraintViolationException) {
            // Two simultaneous first logins: the other request created the rows first.
            return $this->doResolve($profile);
        }
    }

    private function doResolve(OAuthProfile $profile): User
    {
        $user = $this->users->findByIdentity($profile->provider, $profile->subject);
        if ($user !== null) {
            $this->users->recordLogin($user->getId(), $profile);

            return $this->users->find($user->getId()) ?? $user;
        }

        $existing = $profile->email !== null ? $this->users->findByEmail($profile->email) : null;
        if ($existing !== null) {
            if (!$profile->emailAuthoritative) {
                throw new CustomUserMessageAuthenticationException(
                    'Există deja un cont AgroNex cu adresa {email}. Intră folosind metoda cu care ți-ai creat contul.',
                    ['{email}' => $profile->email]
                );
            }
            $this->users->addIdentity($existing->getId(), $profile);
            $this->log?->record('identity_linked', $existing->getId(), $profile->provider, $this->requests?->getCurrentRequest());
            $this->users->recordLogin($existing->getId(), $profile);

            return $this->users->find($existing->getId()) ?? $existing;
        }

        $id = $this->users->create($profile, $profile->emailVerified ? $profile->email : null);
        $this->log?->record('account_created', $id, $profile->provider, $this->requests?->getCurrentRequest());

        return $this->users->find($id) ?? throw new \LogicException('New account could not be read back.');
    }
}
