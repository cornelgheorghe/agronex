<?php

namespace App\Controller;

use App\Repository\AuthEventRepository;
use App\Security\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The security log, read in the browser: each account sees its own sign-ins (dashboard →
 * Securitate); the administrator (ROLE_ADMIN, set in the users table: docs/autentificare.md)
 * sees everyone's, with a summary of failed attempts.
 */
final class SecurityLogController extends AbstractController
{
    public function __construct(private AuthEventRepository $log)
    {
    }

    #[Route('/dashboard/securitate', name: 'account_security', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function account(): Response
    {
        $user = $this->getUser();
        $events = $user instanceof User ? $this->log->forUser($user->getId(), 30) : [];

        return $this->render('account/security.html.twig', ['section' => 'securitate', 'events' => $events]);
    }

    #[Route('/admin/securitate', name: 'admin_security', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(Request $request): Response
    {
        $days = max(1, min($request->query->getInt('zile', 7), AuthEventRepository::KEEP_DAYS));
        $event = $request->query->getString('eveniment');
        $event = isset(AuthEventRepository::EVENTS[$event]) ? $event : '';
        $email = mb_substr(trim($request->query->getString('email')), 0, 190);
        $ip = filter_var(trim($request->query->getString('ip')), FILTER_VALIDATE_IP) ?: '';
        $since = new \DateTimeImmutable(sprintf('-%d days', $days));

        try {
            $summary = $this->log->summary($since);
            $rows = $this->log->recent($since, $event, $email, $ip, 300);
            $error = false;
        } catch (\Doctrine\DBAL\Exception) {
            $summary = ['events' => [], 'failing_ips' => []];
            $rows = [];
            $error = true;
        }

        $response = $this->render('admin/security.html.twig', [
            'section' => 'admin', 'days' => $days, 'event' => $event, 'email' => $email, 'ip' => $ip,
            'summary' => $summary, 'rows' => $rows, 'error' => $error,
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
