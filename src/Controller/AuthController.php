<?php

namespace App\Controller;

use App\Security\OAuth\OAuthProviders;
use App\Security\OAuth\OAuthStateStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class AuthController extends AbstractController
{
    use TargetPathTrait;

    private const PROVIDERS = 'google|facebook';

    public function __construct(private OAuthProviders $providers, private OAuthStateStore $states)
    {
    }

    /** GET shows the page; the POSTed email + password form is handled by PasswordAuthenticator. */
    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $auth): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('dashboard');
        }

        return $this->render('login.html.twig', [
            'providers' => $this->providers->enabled(),
            'last_username' => $auth->getLastUsername(),
        ]);
    }

    /** Sends the visitor to the provider's sign-in page. */
    #[Route('/connect/{provider}', name: 'oauth_start', requirements: ['provider' => self::PROVIDERS], methods: ['GET'])]
    public function start(string $provider, Request $request): Response
    {
        if (!$this->providers->isEnabled($provider)) {
            throw $this->createNotFoundException();
        }

        $target = $request->hasSession() ? $this->getTargetPath($request->getSession(), 'main') : null;
        $login = $this->states->begin($request, $provider, $target);

        $response = new RedirectResponse($this->providers->authorizationUrl($provider, $login['state'], $login['nonce'], $login['verifier']));
        $response->headers->setCookie($login['cookie']);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** The provider sends the visitor back here; OAuthAuthenticator handles the request. */
    #[Route('/connect/{provider}/check', name: 'oauth_check', requirements: ['provider' => self::PROVIDERS], methods: ['GET'])]
    public function check(): never
    {
        throw new \LogicException('This route is handled by App\Security\OAuthAuthenticator.');
    }

    #[Route('/logout', name: 'logout')]
    public function logout(): never
    {
        throw new \LogicException('This route is handled by the logout listener of the firewall.');
    }
}
