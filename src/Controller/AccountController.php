<?php

namespace App\Controller;

use App\Repository\EmailTokenRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\UserRepository;
use App\Security\OAuth\OAuthProviders;
use App\Security\User;
use App\Service\Mailer;
use App\Service\PasswordPolicy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Email + password accounts: sign-up with email confirmation, and password reset.
 *
 * The answers never reveal whether an address already has an account: the
 * page always says "check your email", and the email itself tells the owner
 * what to do.
 */
class AccountController extends AbstractController
{
    private const REGISTER_TTL = 172800; // 48 h
    private const RESET_TTL = 3600;      // 1 h
    private const MAX_EMAILS_PER_HOUR = 3;

    public function __construct(
        private UserRepository $users,
        private EmailTokenRepository $tokens,
        private LoginAttemptRepository $attempts,
        private Mailer $mailer,
        private PasswordHasherFactoryInterface $hashers,
        private OAuthProviders $providers,
    ) {
    }

    #[Route('/inregistrare', name: 'register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('dashboard');
        }
        $email = mb_strtolower(trim($request->request->getString('email')));
        $errors = [];

        if ($request->isMethod('POST')) {
            $password = $request->request->getString('password');
            if (!$this->isCsrfTokenValid('register', $request->request->getString('_token'))) {
                $errors[] = 'Formularul a expirat. Te rugăm să încerci din nou.';
            } elseif (!self::validEmail($email)) {
                $errors[] = 'Introdu o adresă de email validă.';
            } else {
                $errors = PasswordPolicy::check($password, $request->request->getString('password_confirm'), $email);
            }

            if ($errors === [] && !$this->startRegistration($email, $password)) {
                // Both branches send an email, so this says nothing about the address.
                $errors[] = 'Nu am putut trimite emailul de confirmare. Te rugăm să încerci din nou peste câteva minute.';
            }
            if ($errors === []) {
                return $this->render('account/check_email.html.twig', ['email' => $email, 'purpose' => 'register']);
            }
        }

        return $this->render('account/register.html.twig', [
            'email' => $email,
            'errors' => $errors,
            'providers' => $this->providers->enabled(),
            'min_length' => PasswordPolicy::MIN_LENGTH,
        ], new Response(status: $errors === [] ? 200 : 422));
    }

    #[Route('/confirmare-email/{token}', name: 'verify_email', requirements: ['token' => '[A-Za-z0-9_-]{20,100}'], methods: ['GET'])]
    public function verifyEmail(string $token, Request $request): Response
    {
        $row = $this->tokens->consume(EmailTokenRepository::REGISTER, $token);
        if ($row === null) {
            return $this->render('account/link_invalid.html.twig', ['purpose' => 'register'], new Response(status: 410));
        }

        $email = (string) $row['email'];
        if ($this->users->findByEmail($email) === null) {
            $this->users->createWithPassword($email, (string) $row['password_hash']);
            $this->addFlash('success', 'Adresa de email a fost confirmată și contul tău AgroNex este gata. Te poți autentifica.');
        } else {
            $this->addFlash('success', 'Contul pentru această adresă există deja. Te poți autentifica.');
        }
        $this->tokens->invalidate(EmailTokenRepository::REGISTER, $email);
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return $this->redirectToRoute('login');
    }

    #[Route('/parola-uitata', name: 'forgot_password', methods: ['GET', 'POST'])]
    public function forgotPassword(Request $request): Response
    {
        $email = mb_strtolower(trim($request->request->getString('email')));
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('forgot', $request->request->getString('_token'))) {
                $errors[] = 'Formularul a expirat. Te rugăm să încerci din nou.';
            } elseif (!self::validEmail($email)) {
                $errors[] = 'Introdu o adresă de email validă.';
            } else {
                $user = $this->users->findByEmail($email);
                if ($user !== null && $this->tokens->countRecent($email) < self::MAX_EMAILS_PER_HOUR) {
                    $token = $this->tokens->create(EmailTokenRepository::RESET, $email, self::RESET_TTL, $user->getId());
                    $this->mailer->send($email, 'Resetează parola contului AgroNex', 'email/reset_password.txt.twig', [
                        'link' => $this->generateUrl('reset_password', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
                        'has_password' => $user->getPassword() !== null,
                    ]);
                }

                return $this->render('account/check_email.html.twig', ['email' => $email, 'purpose' => 'reset']);
            }
        }

        return $this->render('account/forgot_password.html.twig', ['email' => $email, 'errors' => $errors],
            new Response(status: $errors === [] ? 200 : 422));
    }

    #[Route('/resetare-parola/{token}', name: 'reset_password', requirements: ['token' => '[A-Za-z0-9_-]{20,100}'], methods: ['GET', 'POST'])]
    public function resetPassword(string $token, Request $request): Response
    {
        // The token is in the URL: keep it out of Referer headers sent to other sites.
        $noReferrer = static function (Response $response): Response {
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        };

        $row = $this->tokens->findValid(EmailTokenRepository::RESET, $token);
        if ($row === null) {
            return $noReferrer($this->render('account/link_invalid.html.twig', ['purpose' => 'reset'], new Response(status: 410)));
        }

        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('reset', $request->request->getString('_token'))) {
                $errors[] = 'Formularul a expirat. Te rugăm să încerci din nou.';
            } else {
                $password = $request->request->getString('password');
                $errors = PasswordPolicy::check($password, $request->request->getString('password_confirm'), (string) $row['email']);
            }

            if ($errors === [] && ($row = $this->tokens->consume(EmailTokenRepository::RESET, $token)) !== null) {
                $this->users->setPassword((int) $row['user_id'], $this->hashers->getPasswordHasher(User::class)->hash($password));
                $this->tokens->invalidate(EmailTokenRepository::RESET, (string) $row['email']);
                $this->attempts->clear((string) $row['email']);
                $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, (string) $row['email']);
                $this->addFlash('success', 'Parola a fost schimbată. Te poți autentifica cu noua parolă.');

                return $this->redirectToRoute('login');
            }
            if ($errors === []) {
                return $noReferrer($this->render('account/link_invalid.html.twig', ['purpose' => 'reset'], new Response(status: 410)));
            }
        }

        return $noReferrer($this->render('account/reset_password.html.twig', [
            'token' => $token,
            'errors' => $errors,
            'min_length' => PasswordPolicy::MIN_LENGTH,
        ], new Response(status: $errors === [] ? 200 : 422)));
    }

    /**
     * New address: a confirmation link that carries the chosen password.
     * Address that already has an account: an email telling its owner how to
     * get in, so the sign-up page reveals nothing.
     *
     * @return bool false when the email could not be sent
     */
    private function startRegistration(string $email, string $password): bool
    {
        if ($this->tokens->countRecent($email) >= self::MAX_EMAILS_PER_HOUR) {
            return true;
        }

        if ($this->users->findByEmail($email) !== null) {
            $this->tokens->create(EmailTokenRepository::NOTICE, $email, 0);

            return $this->mailer->send($email, 'Ai deja un cont AgroNex', 'email/account_exists.txt.twig', [
                'login' => $this->generateUrl('login', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'forgot' => $this->generateUrl('forgot_password', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);
        }

        $hash = $this->hashers->getPasswordHasher(User::class)->hash($password);
        $token = $this->tokens->create(EmailTokenRepository::REGISTER, $email, self::REGISTER_TTL, null, $hash);
        $sent = $this->mailer->send($email, 'Confirmă adresa de email pentru AgroNex', 'email/confirm_email.txt.twig', [
            'link' => $this->generateUrl('verify_email', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
        if (!$sent) {
            // A link nobody received should not stay usable.
            $this->tokens->consume(EmailTokenRepository::REGISTER, $token);
        }

        return $sent;
    }

    private static function validEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
