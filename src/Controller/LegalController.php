<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The privacy policy, terms and cookie policy; the operator's details come from OPERATOR_* (docs/gdpr.md).
 * The privacy and terms addresses are the ones given to Google and Facebook for login: keep them stable.
 */
final class LegalController extends AbstractController
{
    #[Route('/politica-de-confidentialitate', name: 'privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('legal/privacy.html.twig');
    }

    /** The policy's first address, still linked from outside. */
    #[Route('/confidentialitate', name: 'privacy_old', methods: ['GET'])]
    public function privacyOld(): RedirectResponse
    {
        return $this->redirectToRoute('privacy', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/termeni-si-conditii', name: 'terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->render('legal/terms.html.twig');
    }

    #[Route('/cookie-uri', name: 'cookies', methods: ['GET'])]
    public function cookies(): Response
    {
        return $this->render('legal/cookies.html.twig');
    }
}
