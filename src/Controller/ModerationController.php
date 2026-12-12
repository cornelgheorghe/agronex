<?php

namespace App\Controller;

use App\Community\PostTypes;
use App\Repository\PostRepository;
use App\Service\PhotoStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Moderation of what users publish: the newest posts of everyone, to hide (the author still
 * sees it, marked as removed), put back or delete for good. ROLE_ADMIN, which ROLE_SUPER_ADMIN
 * includes (config/packages/security.yaml).
 */
#[IsGranted('ROLE_ADMIN')]
final class ModerationController extends AbstractController
{
    private const STATUSES = ['active' => 'Publicate', 'closed' => 'Închise de autor', 'removed' => 'Ascunse de moderator'];

    public function __construct(private PostRepository $posts, private PhotoStore $photos)
    {
    }

    #[Route('/admin/moderare', name: 'admin_moderation', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = $request->query->getString('stare');
        $status = isset(self::STATUSES[$status]) ? $status : null;
        $kind = $request->query->getString('tip');
        $kind = isset(PostTypes::KINDS[$kind]) ? $kind : null;

        $response = $this->render('admin/moderation.html.twig', [
            'section' => 'moderation', 'rows' => $this->posts->forModeration($status, $kind),
            'status' => $status, 'kind' => $kind, 'statuses' => self::STATUSES,
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    #[Route('/admin/moderare/{id}/{action}', name: 'admin_moderation_action', requirements: ['id' => '\d+', 'action' => 'ascunde|restabileste|sterge'], methods: ['POST'])]
    public function action(int $id, string $action, Request $request): Response
    {
        $post = $this->posts->find($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('moderate'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Formularul a expirat. Te rugăm să încerci din nou.');
        } elseif ($action === 'ascunde') {
            $this->posts->setStatus($id, 'removed');
            $this->addFlash('success', '„'.$post['title'].'” a fost ascuns de pe site.');
        } elseif ($action === 'restabileste') {
            $this->posts->setStatus($id, 'active');
            $this->addFlash('success', '„'.$post['title'].'” apare din nou pe site.');
        } else {
            foreach ($this->posts->delete($id) as $file) {
                $this->photos->delete($file);
            }
            $this->addFlash('success', '„'.$post['title'].'” a fost șters definitiv.');
        }

        $back = $request->request->getString('back');

        return str_starts_with($back, '/') && !str_starts_with($back, '//') ? $this->redirect($back) : $this->redirectToRoute('admin_moderation');
    }
}
