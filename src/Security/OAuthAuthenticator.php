<?php

namespace App\Security;

use App\Security\OAuth\OAuthException;
use App\Security\OAuth\OAuthProviders;
use App\Security\OAuth\OAuthStateStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/** Handles the provider callback (/connect/{provider}/check) and logs the user in. */
final class OAuthAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    use TargetPathTrait;

    private const TARGET_ATTRIBUTE = '_agx_oauth_target';

    public function __construct(
        private OAuthProviders $providers,
        private OAuthStateStore $states,
        private AccountLinker $accounts,
        private UrlGeneratorInterface $urls,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->attributes->get('_route') === 'oauth_check';
    }

    public function authenticate(Request $request): Passport
    {
        $provider = (string) $request->attributes->get('provider');
        $params = $request->query;

        if (!$this->providers->isEnabled($provider)) {
            throw new CustomUserMessageAuthenticationException('Această metodă de autentificare nu este disponibilă.');
        }
        if ($params->has('error')) {
            $this->logger?->info('OAuth login cancelled or refused', ['provider' => $provider, 'error' => $params->getString('error')]);
            throw new CustomUserMessageAuthenticationException('Autentificarea a fost anulată.');
        }

        $state = $this->states->consume($request, $provider, $params->getString('state'));
        $request->attributes->set(self::TARGET_ATTRIBUTE, $state['target']);

        try {
            $profile = $this->providers->fetchProfile($provider, $params->getString('code'), $state['verifier'], $state['nonce']);
        } catch (OAuthException $e) {
            $this->logger?->error('OAuth login failed ({provider}): {reason}', ['provider' => $provider, 'reason' => $e->getMessage()]);
            throw new CustomUserMessageAuthenticationException('Nu am putut finaliza autentificarea. Te rugăm să încerci din nou.');
        }

        return new SelfValidatingPassport(new UserBadge(
            $provider.':'.$profile->subject,
            fn (): User => $this->accounts->resolve($profile)
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        if ($request->hasSession()) {
            $this->removeTargetPath($request->getSession(), $firewallName);
        }
        $target = $request->attributes->get(self::TARGET_ATTRIBUTE) ?: $this->urls->generate('dashboard');
        $response = new RedirectResponse($target);
        $this->states->clear($request, $response);

        return $response;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('error', strtr($exception->getMessageKey(), $exception->getMessageData()));
        }
        $response = new RedirectResponse($this->urls->generate('login'));
        $this->states->clear($request, $response);

        return $response;
    }

    /** Where anonymous visitors of protected pages are sent. */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate('login'));
    }
}
