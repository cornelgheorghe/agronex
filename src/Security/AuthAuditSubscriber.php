<?php

namespace App\Security;

use App\Repository\AuthEventRepository;
use App\Repository\UserRepository;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Writes sign-ins, failed attempts and sign-outs to the security log (AuthEventRepository).
 * A failed password attempt is tied to the account only when the email belongs to one; the
 * typed address itself is never stored, so mistyped or other people's addresses are not kept.
 */
final class AuthAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(private AuthEventRepository $log, private UserRepository $users)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLogin',
            LoginFailureEvent::class => 'onFailure',
            LogoutEvent::class => 'onLogout',
        ];
    }

    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $this->log->record('login', $user->getId(), $this->method($event->getAuthenticator(), $event->getRequest()), $event->getRequest());
        }
    }

    public function onFailure(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        $method = $this->method($event->getAuthenticator(), $request);
        $userId = null;
        if ($method === 'password') {
            $email = mb_strtolower(trim($request->request->getString('email')));
            $userId = $email === '' ? null : $this->users->findByEmail($email)?->getId();
        }
        $this->log->record('login_failed', $userId, $method, $request, self::reason($event->getException()));
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof User) {
            $this->log->record('logout', $user->getId(), null, $event->getRequest());
        }
    }

    private function method(AuthenticatorInterface $authenticator, Request $request): ?string
    {
        return match (true) {
            $authenticator instanceof PasswordAuthenticator => 'password',
            $authenticator instanceof OAuthAuthenticator => substr((string) $request->attributes->get('provider'), 0, 20) ?: null,
            default => null,
        };
    }

    /** A short code for why the attempt failed, from the message shown to the visitor. */
    public static function reason(AuthenticationException $e): string
    {
        if ($e instanceof InvalidCsrfTokenException) {
            return 'csrf';
        }
        if (!$e instanceof CustomUserMessageAuthenticationException) {
            return 'bad_credentials';
        }
        $message = $e->getMessageKey();
        foreach ([
            'Prea multe încercări' => 'too_many',
            'Completează adresa' => 'empty',
            'Autentificarea a fost anulată' => 'cancelled',
            'Sesiunea de autentificare a expirat' => 'expired',
            'Nu am putut finaliza' => 'provider_error',
            'Există deja un cont' => 'email_conflict',
            'nu este disponibilă' => 'disabled',
        ] as $start => $code) {
            if (str_contains($message, $start)) {
                return $code;
            }
        }

        return 'other';
    }
}
