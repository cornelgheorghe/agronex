<?php

namespace App\Security;

use App\Repository\LoginAttemptRepository;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PasswordUpgradeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/** Email + password login: the form on /login posts back to /login. */
final class PasswordAuthenticator extends AbstractAuthenticator
{
    use TargetPathTrait;

    /**
     * Checked against when the address has no account or no password, so those answers take as
     * long as a wrong password and the timing does not tell who has an account. Bcrypt, cost 13,
     * like the "auto" hasher; the password behind it is irrelevant.
     */
    private const DUMMY_HASH = '$2y$13$F1mFa6bg8/FBOQnrCdwHxuBY1RRHBXlKW2a22kKdCVAOIhkNjteCi';

    public function __construct(
        private UserRepository $users,
        private UserProvider $provider,
        private LoginAttemptRepository $attempts,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->isMethod('POST') && $request->attributes->get('_route') === 'login';
    }

    public function authenticate(Request $request): Passport
    {
        $email = mb_strtolower(trim($request->request->getString('email')));
        $password = $request->request->getString('password');
        if ($request->hasSession()) {
            $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, mb_substr($email, 0, 190));
        }

        if ($email === '' || $password === '') {
            throw new CustomUserMessageAuthenticationException('Completează adresa de email și parola.');
        }
        if ($this->attempts->tooMany($email, $request->getClientIp())) {
            throw new CustomUserMessageAuthenticationException('Prea multe încercări nereușite. Încearcă din nou peste 15 minute sau resetează-ți parola.');
        }

        return new Passport(
            new UserBadge($email, function (string $identifier) use ($password): User {
                $user = $this->users->findByEmail($identifier);
                if ($user === null || $user->getPassword() === null) {
                    password_verify($password, self::DUMMY_HASH);
                }

                return $user ?? throw new UserNotFoundException();
            }),
            new PasswordCredentials($password),
            [
                new CsrfTokenBadge('authenticate', $request->request->getString('_csrf_token')),
                new PasswordUpgradeBadge($password, $this->provider),
            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $this->attempts->clear(mb_strtolower(trim($request->request->getString('email'))));
        $target = $request->hasSession() ? $this->getTargetPath($request->getSession(), $firewallName) : null;
        if ($target !== null && $request->hasSession()) {
            $this->removeTargetPath($request->getSession(), $firewallName);
        }

        return new RedirectResponse($target ?: $this->urls->generate('dashboard'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $email = mb_strtolower(trim($request->request->getString('email')));
        $custom = $exception instanceof CustomUserMessageAuthenticationException;
        $csrf = $exception instanceof InvalidCsrfTokenException;
        if ($email !== '' && !$custom && !$csrf) {
            $this->attempts->recordFailure($email, $request->getClientIp());
        }

        // Same message for an unknown email and a wrong password, so the form
        // cannot be used to find out who has an account.
        $message = match (true) {
            $custom => strtr($exception->getMessageKey(), $exception->getMessageData()),
            $csrf => 'Formularul a expirat. Te rugăm să încerci din nou.',
            default => 'Adresa de email sau parola nu este corectă.',
        };
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('error', $message);
        }

        return new RedirectResponse($this->urls->generate('login'));
    }
}
