<?php

namespace App\Controller;

use App\Ads\AdImageStore;
use App\Ads\AdServer;
use App\Repository\AdRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The public side of the ads: banner images, the click redirect and the "advertise with us" page. */
final class AdController extends AbstractController
{
    #[Route('/publicitate', name: 'advertise', methods: ['GET'])]
    public function advertise(): Response
    {
        return $this->render('ads/advertise.html.twig');
    }

    #[Route('/reclama/{file}', name: 'ad_image', requirements: ['file' => '[a-f0-9]{32}\.(jpg|png|gif|webp)'], methods: ['GET'])]
    public function image(string $file, AdImageStore $images): Response
    {
        $path = $images->path($file) ?? throw $this->createNotFoundException();
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => AdImageStore::MIME[pathinfo($file, \PATHINFO_EXTENSION)]], true, null, false, true);
        // A new banner gets a new name, so the file never changes.
        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->headers->addCacheControlDirective('immutable');

        return $response;
    }

    /** Counts the click and goes to the advertiser. The link is rel="sponsored" and not indexed. */
    #[Route('/r/{id}', name: 'ad_click', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function click(int $id, Request $request, AdRepository $ads, AdServer $server): Response
    {
        try {
            $ad = $ads->find($id);
        } catch (\Doctrine\DBAL\Exception) {
            $ad = null;
        }
        if ($ad === null) {
            return $this->redirectToRoute('home');
        }
        $server->click($id, $request);
        $response = new RedirectResponse((string) $ad['link_url'], 302);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'origin');

        return $response;
    }
}
