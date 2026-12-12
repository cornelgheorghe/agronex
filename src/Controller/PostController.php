<?php

namespace App\Controller;

use App\Community\Counties;
use App\Community\PostTypes;
use App\Repository\PostRepository;
use App\Security\User;
use App\Service\PhotoStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The public side of "Anunțuri fermieri" and "Fermier Info": lists with filters by zone
 * (county or region), category and text, one page per post, and the photos.
 * Posting is in the account: DashboardController.
 */
final class PostController extends AbstractController
{
    private const PER_PAGE = 20;

    public function __construct(private PostRepository $posts, private PhotoStore $photos)
    {
    }

    #[Route('/anunturi', name: 'ads', methods: ['GET'])]
    public function ads(Request $request): Response
    {
        return $this->list(PostTypes::AD, $request);
    }

    #[Route('/fermier-info', name: 'info', methods: ['GET'])]
    public function info(Request $request): Response
    {
        return $this->list(PostTypes::INFO, $request);
    }

    #[Route('/anunturi/{id}-{slug}', name: 'ad_show', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], methods: ['GET'])]
    public function showAd(int $id, string $slug, Request $request): Response
    {
        return $this->show(PostTypes::AD, $id, $slug, $request);
    }

    #[Route('/fermier-info/{id}-{slug}', name: 'info_show', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], methods: ['GET'])]
    public function showInfo(int $id, string $slug, Request $request): Response
    {
        return $this->show(PostTypes::INFO, $id, $slug, $request);
    }

    #[Route('/foto/{name}.jpg', name: 'post_photo', requirements: ['name' => '[a-f0-9]{32}(-t)?'], methods: ['GET'])]
    public function photo(string $name): Response
    {
        $thumb = str_ends_with($name, '-t');
        $file = substr($name, 0, 32);
        $owner = $this->posts->photoOwner($file);
        $path = $this->photos->path($file, $thumb);
        // Photos of a post a moderator removed are shown only to its author and to moderators.
        if ($owner === null || $path === null || ($owner['status'] === 'removed' && !$this->canManage($owner['user_id']))) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => 'image/jpeg'], true, null, false, true);
        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }

    private function list(string $kind, Request $request): Response
    {
        $def = PostTypes::KINDS[$kind];
        $zoneSlug = $request->query->getString('zona');
        $zone = $zoneSlug === '' ? null : Counties::zone($zoneSlug);
        $category = $request->query->getString('categorie');
        $category = isset(PostTypes::CATEGORIES[$kind][$category]) ? $category : '';
        $deal = $kind === PostTypes::AD ? $request->query->getString('tip') : '';
        $deal = isset(PostTypes::DEALS[$deal]) ? $deal : '';
        $q = mb_substr(trim($request->query->getString('q')), 0, 80);
        $page = max(1, min($request->query->getInt('pagina', 1), 500));

        $result = $this->posts->search($kind, ['codes' => $zone['codes'] ?? [], 'category' => $category, 'deal' => $deal, 'q' => $q], $page, self::PER_PAGE);
        $pages = max(1, (int) ceil($result['total'] / self::PER_PAGE));
        $filtered = $zone !== null || $category !== '' || $deal !== '' || $q !== '';

        $response = $this->render('posts/index.html.twig', [
            'kind' => $kind, 'def' => $def,
            'rows' => $result['rows'], 'total' => $result['total'], 'page' => $page, 'pages' => $pages,
            'zone' => $zone, 'zone_slug' => $zone !== null ? $zoneSlug : '', 'category' => $category, 'deal' => $deal, 'q' => $q,
            'filtered' => $filtered,
            'county_counts' => $this->posts->countsByCounty($kind),
        ]);
        // Searches and deep pages are not worth indexing; zone and category pages are.
        if ($q !== '' || $page > 1) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        }

        return $response;
    }

    private function show(string $kind, int $id, string $slug, Request $request): Response
    {
        $post = $this->posts->find($id);
        if ($post === null || $post['kind'] !== $kind) {
            throw $this->createNotFoundException();
        }
        $manage = $this->canManage((int) $post['user_id']);
        if ($post['status'] === 'removed' && !$manage) {
            return $this->render('posts/gone.html.twig', ['def' => PostTypes::KINDS[$kind], 'kind' => $kind], new Response(status: 410));
        }
        $canonical = PostTypes::slug((string) $post['title']);
        if ($slug !== $canonical) {
            return $this->redirectToRoute(PostTypes::KINDS[$kind]['show_route'], ['id' => $id, 'slug' => $canonical], 301);
        }

        $expired = $post['expires_at'] !== null && new \DateTimeImmutable((string) $post['expires_at']) < new \DateTimeImmutable();
        $live = $post['status'] === 'active' && !$expired;
        $user = $this->getUser();
        if ($live && !($user instanceof User && $user->getId() === (int) $post['user_id'])) {
            $this->posts->addView($id);
        }

        $response = $this->render('posts/show.html.twig', [
            'kind' => $kind, 'def' => PostTypes::KINDS[$kind], 'post' => $post,
            'photos' => $this->posts->photos($id), 'live' => $live, 'expired' => $expired, 'manage' => $manage,
            'more' => array_values(array_filter($this->posts->latest($kind, 5), static fn (array $p) => (int) $p['id'] !== $id)),
        ]);
        if (!$live) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    /** The author, or a moderator. */
    private function canManage(int $userId): bool
    {
        $user = $this->getUser();

        return $user instanceof User && ($user->getId() === $userId || $this->isGranted('ROLE_ADMIN'));
    }
}
