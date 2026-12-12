<?php

namespace App\Controller;

use App\Ads\AdFormats;
use App\Ads\AdImageStore;
use App\Repository\AdRepository;
use App\Service\PhotoException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The ad campaigns sold directly: list, add, change, delete, and a report of displays and
 * clicks per day to send to the client. Only for the site owner (ROLE_SUPER_ADMIN).
 */
#[IsGranted('ROLE_SUPER_ADMIN')]
final class AdAdminController extends AbstractController
{
    public function __construct(
        private AdRepository $ads,
        private AdImageStore $images,
        #[Autowire('%env(ADS_MODE)%')] private string $mode,
    ) {
    }

    #[Route('/admin/reclame', name: 'admin_ads', methods: ['GET'])]
    public function index(): Response
    {
        try {
            $rows = $this->ads->all();
            $error = false;
        } catch (\Doctrine\DBAL\Exception) {
            $rows = [];
            $error = true;
        }

        return $this->noindex($this->render('admin/ads.html.twig', ['section' => 'ads', 'rows' => $rows, 'error' => $error, 'mode' => $this->mode, 'today' => date('Y-m-d')]));
    }

    #[Route('/admin/reclame/noua', name: 'admin_ad_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->form(null, $request);
    }

    #[Route('/admin/reclame/{id}/editare', name: 'admin_ad_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        return $this->form($this->ads->find($id) ?? throw $this->createNotFoundException(), $request);
    }

    #[Route('/admin/reclame/{id}', name: 'admin_ad_report', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function report(int $id): Response
    {
        $ad = $this->ads->find($id) ?? throw $this->createNotFoundException();
        $days = $this->ads->stats($id);
        $totals = ['impressions' => array_sum(array_column($days, 'impressions')), 'clicks' => array_sum(array_column($days, 'clicks'))];

        return $this->noindex($this->render('admin/ad_report.html.twig', ['section' => 'ads', 'ad' => $ad, 'days' => $days, 'totals' => $totals]));
    }

    #[Route('/admin/reclame/{id}/sterge', name: 'admin_ad_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $ad = $this->ads->find($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('ad'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Formularul a expirat. Te rugăm să încerci din nou.');

            return $this->redirectToRoute('admin_ad_edit', ['id' => $id]);
        }
        $this->ads->delete($id);
        $this->images->delete($ad['image']);
        $this->images->delete($ad['mobile_image']);
        $this->addFlash('success', 'Campania „'.$ad['name'].'” a fost ștearsă, cu tot cu statistici și imagini.');

        return $this->redirectToRoute('admin_ads');
    }

    /** @param array<string, mixed>|null $ad */
    private function form(?array $ad, Request $request): Response
    {
        $values = $ad ?? ['starts_on' => date('Y-m-d'), 'weight' => 1, 'active' => 1, 'pages' => '', 'slot' => ''];
        $errors = [];

        if ($request->isMethod('POST')) {
            [$values, $errors] = AdFormats::validate($request->request->all());
            if (!$this->isCsrfTokenValid('ad-form', $request->request->getString('_token'))) {
                $errors = ['Formularul a expirat. Te rugăm să trimiți din nou.'];
            }
            $format = AdFormats::SLOTS[$values['slot']] ?? null;
            $image = $this->upload($request, 'image');
            $mobile = $format !== null && $format['mobile'] !== null ? $this->upload($request, 'mobile_image') : null;
            $slotChanged = $ad !== null && $ad['slot'] !== $values['slot'];
            if ($errors === [] && $image === null && ($ad === null || $slotChanged)) {
                $errors[] = $ad === null ? 'Alege imaginea reclamei.' : 'Ai schimbat formatul: încarcă imaginea în noua mărime.';
            }

            $new = [];
            if ($errors === []) {
                try {
                    if ($image !== null) {
                        $new['image'] = $this->images->store($image, $format['size'], 'Imaginea');
                    }
                    if ($mobile !== null) {
                        $new['mobile'] = $this->images->store($mobile, $format['mobile'], 'Imaginea pentru telefon');
                    }
                } catch (PhotoException $e) {
                    foreach ($new as $stored) {
                        $this->images->delete($stored['file']);
                    }
                    $errors[] = $e->getMessage();
                }
            }

            if ($errors === []) {
                $old = [];
                if (isset($new['image'])) {
                    $values += ['image' => $new['image']['file'], 'image_w' => $new['image']['w'], 'image_h' => $new['image']['h']];
                    $old[] = $ad['image'] ?? null;
                }
                $dropMobile = $ad !== null && ($slotChanged || $request->request->getBoolean('remove_mobile') || $format['mobile'] === null);
                if (isset($new['mobile'])) {
                    $values += ['mobile_image' => $new['mobile']['file'], 'mobile_w' => $new['mobile']['w'], 'mobile_h' => $new['mobile']['h']];
                    $old[] = $ad['mobile_image'] ?? null;
                } elseif ($dropMobile && $ad['mobile_image'] !== null) {
                    $values += ['mobile_image' => null, 'mobile_w' => null, 'mobile_h' => null];
                    $old[] = $ad['mobile_image'];
                }
                if ($ad === null) {
                    $id = $this->ads->create($values);
                    $this->addFlash('success', 'Campania „'.$values['name'].'” a fost salvată.'.($this->mode !== 'direct' ? ' Ca să apară pe site, setează ADS_MODE=direct în .env.local pe server.' : ''));
                } else {
                    $id = (int) $ad['id'];
                    $this->ads->update($id, $values);
                    $this->addFlash('success', 'Modificările campaniei „'.$values['name'].'” au fost salvate.');
                }
                array_map($this->images->delete(...), array_filter($old));

                return $this->redirectToRoute('admin_ads');
            }
            // Keep the current images on screen when the form comes back with errors.
            $values += array_intersect_key($ad ?? [], array_flip(['id', 'image', 'image_w', 'image_h', 'mobile_image', 'mobile_w', 'mobile_h']));
        }

        return $this->noindex($this->render('admin/ad_form.html.twig', [
            'section' => 'ads', 'ad' => $ad, 'values' => $values, 'errors' => $errors,
        ], new Response(status: $errors === [] ? 200 : 422)));
    }

    private function upload(Request $request, string $name): ?UploadedFile
    {
        $file = $request->files->get($name);

        return $file instanceof UploadedFile && $file->getError() !== \UPLOAD_ERR_NO_FILE ? $file : null;
    }

    private function noindex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
