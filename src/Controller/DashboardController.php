<?php

namespace App\Controller;

use App\Community\PostTypes;
use App\Repository\PostRepository;
use App\Security\User;
use App\Service\PhotoException;
use App\Service\PhotoStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The account ("Contul meu"): an overview, and the author's own posts of "Anunțuri fermieri"
 * and "Fermier Info" with the forms to add, change, close and delete them.
 * Everything under /dashboard needs a signed-in user (config/packages/security.yaml).
 */
#[IsGranted('ROLE_USER')]
final class DashboardController extends AbstractController
{
    private const SEGMENTS = 'anunturi|fermier-info';

    public function __construct(private PostRepository $posts, private PhotoStore $photos)
    {
    }

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function overview(): Response
    {
        try {
            $counts = $this->posts->activeCounts($this->user()->getId());
        } catch (\Doctrine\DBAL\Exception) {
            // Sign-in lands here: it must work even before the posts tables exist.
            $counts = [PostTypes::AD => 0, PostTypes::INFO => 0];
        }

        return $this->render('dashboard.html.twig', ['section' => 'overview', 'counts' => $counts]);
    }

    #[Route('/dashboard/{segment}', name: 'my_posts', requirements: ['segment' => self::SEGMENTS], methods: ['GET'])]
    public function mine(string $segment): Response
    {
        $kind = PostTypes::kindOfSegment($segment);

        return $this->render('dashboard/posts.html.twig', [
            'section' => $kind, 'kind' => $kind, 'def' => PostTypes::KINDS[$kind],
            'rows' => $this->posts->byUser($this->user()->getId(), $kind),
        ]);
    }

    #[Route('/dashboard/{segment}/nou', name: 'post_new', requirements: ['segment' => self::SEGMENTS], methods: ['GET', 'POST'])]
    public function new(string $segment, Request $request): Response
    {
        return $this->form(PostTypes::kindOfSegment($segment), null, $request);
    }

    #[Route('/dashboard/{segment}/{id}/editare', name: 'post_edit', requirements: ['segment' => self::SEGMENTS, 'id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(string $segment, int $id, Request $request): Response
    {
        $kind = PostTypes::kindOfSegment($segment);

        return $this->form($kind, $this->own($kind, $id), $request);
    }

    /** Close (sold, no longer valid), reopen (also renews an ad for another 60 days) or delete. */
    #[Route('/dashboard/{segment}/{id}/{action}', name: 'post_action', requirements: ['segment' => self::SEGMENTS, 'id' => '\d+', 'action' => 'inchide|redeschide|sterge'], methods: ['POST'])]
    public function action(string $segment, int $id, string $action, Request $request): Response
    {
        $kind = PostTypes::kindOfSegment($segment);
        $post = $this->own($kind, $id);
        if (!$this->isCsrfTokenValid('post'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Formularul a expirat. Te rugăm să încerci din nou.');

            return $this->redirectToRoute('my_posts', ['segment' => $segment]);
        }
        $one = PostTypes::KINDS[$kind]['one'];
        switch ($action) {
            case 'inchide':
                $this->posts->setStatus($id, 'closed');
                $this->addFlash('success', ucfirst($one).' „'.$post['title'].'” nu mai apare pe site. Îl poți redeschide oricând.');
                break;
            case 'redeschide':
                $this->posts->setStatus($id, 'active');
                $this->addFlash('success', ucfirst($one).' „'.$post['title'].'” apare din nou pe site'.($kind === PostTypes::AD ? ', pentru încă '.PostTypes::AD_DAYS.' de zile.' : '.'));
                break;
            case 'sterge':
                foreach ($this->posts->delete($id) as $file) {
                    $this->photos->delete($file);
                }
                $this->addFlash('success', ucfirst($one).' „'.$post['title'].'” a fost șters, cu tot cu poze.');
                break;
        }

        return $this->redirectToRoute('my_posts', ['segment' => $segment]);
    }

    /** @param array<string, mixed>|null $post the post being changed, or null for a new one */
    private function form(string $kind, ?array $post, Request $request): Response
    {
        $def = PostTypes::KINDS[$kind];
        $user = $this->user();
        $existing = $post !== null ? $this->posts->photos((int) $post['id']) : [];
        $values = $post ?? ['contact_name' => $user->getName(), 'currency' => 'RON', 'price_unit' => 'total'];
        $errors = [];

        if ($request->isMethod('POST')) {
            $in = $request->request->all();
            [$values, $errors] = PostTypes::validate($kind, $in);
            if (!$this->isCsrfTokenValid('post-form', (string) ($in['_token'] ?? ''))) {
                $errors = ['Formularul a expirat. Te rugăm să trimiți din nou.'];
            }
            if ($post === null && $errors === [] && $this->posts->countByUserSince($user->getId(), new \DateTimeImmutable('-1 day')) >= PostTypes::MAX_PER_DAY) {
                $errors[] = sprintf('Poți publica cel mult %d postări pe zi. Încearcă din nou mâine.', PostTypes::MAX_PER_DAY);
            }

            $remove = array_values(array_intersect(array_column($existing, 'file'), (array) ($in['remove_photos'] ?? [])));
            [$uploads, $thumbs] = $this->uploads($request);
            $kept = count($existing) - count($remove);
            if ($errors === [] && $kept + count($uploads) > PostTypes::MAX_PHOTOS) {
                $errors[] = sprintf('Poți pune cel mult %d poze.', PostTypes::MAX_PHOTOS);
            }

            $stored = [];
            if ($errors === []) {
                try {
                    foreach ($uploads as $i => $file) {
                        $stored[] = $this->photos->store($file, $thumbs[$i] ?? null);
                    }
                } catch (PhotoException $e) {
                    array_map($this->photos->delete(...), $stored);
                    $errors[] = $e->getMessage();
                }
            }

            if ($errors === []) {
                if ($post === null) {
                    $id = $this->posts->create($user->getId(), $kind, $values);
                } else {
                    $id = (int) $post['id'];
                    $this->posts->update($id, $values);
                    foreach ($remove as $file) {
                        if ($this->posts->removePhoto($id, $file)) {
                            $this->photos->delete($file);
                        }
                    }
                }
                $position = $post === null ? 0 : count($existing);
                foreach ($stored as $file) {
                    $this->posts->addPhoto($id, $file, $position++);
                }
                $this->addFlash('success', $post === null
                    ? ucfirst($def['one']).' a fost publicat. Așa arată pe site:'
                    : 'Modificările au fost salvate.');

                return $this->redirectToRoute($def['show_route'], ['id' => $id, 'slug' => PostTypes::slug($values['title'])]);
            }
        }

        return $this->render('dashboard/post_form.html.twig', [
            'section' => $kind, 'kind' => $kind, 'def' => $def, 'post' => $post, 'values' => $values,
            'photos' => $existing, 'errors' => $errors, 'user_email' => $user->getEmail(),
        ], new Response(status: $errors === [] ? 200 : 422));
    }

    /**
     * The photos sent with the form, at most MAX_PHOTOS, and the thumbnails the browser made
     * for them (same order).
     *
     * @return array{0: list<UploadedFile>, 1: array<int, UploadedFile>}
     */
    private function uploads(Request $request): array
    {
        $pick = static fn (mixed $files): array => array_values(array_filter(is_array($files) ? $files : [$files], static fn ($f) => $f instanceof UploadedFile && $f->getError() !== \UPLOAD_ERR_NO_FILE));
        $photos = $pick($request->files->all()['photos'] ?? []);
        $thumbs = $pick($request->files->all()['thumbs'] ?? []);

        return [array_slice($photos, 0, PostTypes::MAX_PHOTOS + 1), count($thumbs) === count($photos) ? $thumbs : []];
    }

    /** @return array<string, mixed> the user's own post, not removed by a moderator */
    private function own(string $kind, int $id): array
    {
        $post = $this->posts->find($id);
        if ($post === null || $post['kind'] !== $kind || (int) $post['user_id'] !== $this->user()->getId() || $post['status'] === 'removed') {
            throw $this->createNotFoundException();
        }

        return $post;
    }

    private function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
