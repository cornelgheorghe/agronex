<?php

namespace App\Security;

use App\Repository\UserRepository;
use App\Security\OAuth\OAuthProfile;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Finds or creates the AgroNex account for a provider login.
 *
 * A login from a new provider joins an existing account only when that
 * provider says it verified the email address. Otherwise anyone able to set an
 * arbitrary address at some provider could take over someone else's account.
 */
final class AccountLinker
{
    public function __construct(private UserRepository $users)
    {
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
            if (!$profile->emailVerified) {
                throw new CustomUserMessageAuthenticationException(
                    'Există deja un cont AgroNex cu adresa {email}. Intră folosind metoda cu care ți-ai creat contul.',
                    ['{email}' => $profile->email]
                );
            }
            $this->users->addIdentity($existing->getId(), $profile);
            $this->users->recordLogin($existing->getId(), $profile);

            return $this->users->find($existing->getId()) ?? $existing;
        }

        $id = $this->users->create($profile, $profile->emailVerified ? $profile->email : null);

        return $this->users->find($id) ?? throw new \LogicException('New account could not be read back.');
    }
}
