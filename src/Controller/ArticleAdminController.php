<?php

namespace App\Controller;

use App\Articles\ArticleHtml;
use App\Articles\ArticleImporter;
use App\Articles\KeyFacts;
use App\Articles\Topics;
use App\Repository\ArticleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The editors' side of the articles: the list (imported and own), hide / publish / delete,
 * and the form. An imported article keeps the text of its source; the editors change its
 * title, introduction, category and tags. Their own articles are written here in full.
 */
#[IsGranted('ROLE_SUPER_ADMIN')]
final class ArticleAdminController extends AbstractController
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    #[Route('/admin/articole', name: 'admin_articles', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = \in_array($s = $request->query->getString('stare'), ['published', 'hidden'], true) ? $s : '';
        $source = \in_array($s = $request->query->getString('sursa'), ['apia', 'madr', 'mipe', 'agronex'], true) ? $s : '';
        $page = max(1, $request->query->getInt('pagina', 1));
        try {
            $result = $this->articles->forEditors($status, $source, $page);
            $error = false;
        } catch (\Doctrine\DBAL\Exception) {
            $result = ['items' => [], 'total' => 0];
            $error = true;
        }

        return $this->noindex($this->render('admin/articles.html.twig', [
            'section' => 'articles', 'items' => $result['items'], 'total' => $result['total'], 'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / 30)), 'status' => $status, 'source' => $source, 'error' => $error,
        ]));
    }

    #[Route('/admin/articole/nou', name: 'admin_article_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->form(null, $request);
    }

    #[Route('/admin/articole/{id}/editare', name: 'admin_article_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $article = $this->articles->find($id);

        return $this->form($article !== null && $article['status'] !== 'deleted' ? $article : throw $this->createNotFoundException(), $request);
    }

    #[Route('/admin/articole/{id}/{action}', name: 'admin_article_action', requirements: ['id' => '\d+', 'action' => 'ascunde|publica|sterge'], methods: ['POST'])]
    public function action(int $id, string $action, Request $request): Response
    {
        $article = $this->articles->find($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('article'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Formularul a expirat. Te rugăm să încerci din nou.');
        } elseif ($action === 'sterge') {
            if ($article['source'] !== null) {
                // An imported release stays as an empty marker, or the next fetch would bring it back.
                $this->articles->update($id, ['status' => 'deleted', 'body' => '', 'excerpt' => '', 'intro' => null, 'facts' => null], []);
            } else {
                $this->articles->delete($id);
            }
            $this->addFlash('success', 'Articolul „'.$article['title'].'” a fost șters.'.($article['source'] !== null ? ' Nu va mai fi preluat din sursă.' : ''));
        } else {
            $this->articles->setStatus($id, $action === 'ascunde' ? 'hidden' : 'published');
            $this->addFlash('success', $action === 'ascunde' ? 'Articolul a fost ascuns: nu mai apare pe site.' : 'Articolul este din nou pe site.');
        }
        $back = $request->request->getString('back');

        return $this->redirect(str_starts_with($back, '/admin/articole') ? $back : $this->generateUrl('admin_articles'));
    }

    /** @param array<string, mixed>|null $article */
    private function form(?array $article, Request $request): Response
    {
        $own = $article === null || $article['source'] === null;
        $values = $article === null
            ? ['title' => '', 'intro' => '', 'category' => '', 'tags' => '', 'body_markup' => '', 'published_at' => date('Y-m-d\TH:i')]
            : ['title' => $article['title'], 'intro' => (string) $article['intro'], 'category' => $article['category'],
                'tags' => implode(', ', array_column($article['tags'], 'name')), 'body_markup' => (string) ($article['body_markup'] ?? ''),
                'published_at' => (new \DateTimeImmutable((string) $article['published_at']))->format('Y-m-d\TH:i')];
        $errors = [];

        if ($request->isMethod('POST')) {
            $in = $request->request;
            $values = [
                'title' => trim((string) preg_replace('/\s+/u', ' ', $in->getString('title'))),
                'intro' => trim(str_replace("\r", '', $in->getString('intro'))),
                'category' => $in->getString('category'),
                'tags' => $in->getString('tags'),
                'body_markup' => trim(str_replace("\r", '', $in->getString('body_markup'))),
                'published_at' => $in->getString('published_at'),
            ];
            if (!$this->isCsrfTokenValid('article-form', $in->getString('_token'))) {
                $errors[] = 'Formularul a expirat. Te rugăm să trimiți din nou.';
            }
            $length = mb_strlen($values['title']);
            if ($length < 10 || $length > 200) {
                $errors[] = 'Titlul trebuie să aibă între 10 și 200 de caractere.';
            }
            if (!isset(Topics::CATEGORIES[$values['category']])) {
                $errors[] = 'Alege categoria.';
            }
            if (mb_strlen($values['intro']) > 2000) {
                $errors[] = 'Introducerea poate avea cel mult 2.000 de caractere.';
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $values['published_at']) ?: null;
            if ($date === null) {
                $errors[] = 'Alege data publicării.';
            }
            $body = $own ? ArticleHtml::fromMarkup($values['body_markup']) : null;
            if ($own && mb_strlen(ArticleHtml::text((string) $body)) < 300) {
                $errors[] = 'Textul articolului e prea scurt: scrie cel puțin 300 de caractere.';
            }

            if ($errors === []) {
                $columns = [
                    'title' => $values['title'], 'slug' => Topics::slug($values['title']), 'title_key' => Topics::titleKey($values['title']),
                    'intro' => $values['intro'] !== '' ? $values['intro'] : null, 'category' => $values['category'],
                    'published_at' => $date->format('Y-m-d H:i:s'),
                ];
                if ($own) {
                    $text = ArticleHtml::text((string) $body);
                    $facts = KeyFacts::extract($text);
                    $columns += ['body' => $body, 'body_markup' => $values['body_markup'], 'excerpt' => ArticleImporter::excerpt($values['intro'] !== '' ? $values['intro'] : $text),
                        'words' => ArticleImporter::words($values['intro'].' '.$text), 'facts' => $facts !== [] ? json_encode($facts, \JSON_UNESCAPED_UNICODE) : null];
                } elseif ($values['intro'] !== '') {
                    $columns['excerpt'] = ArticleImporter::excerpt($values['intro']);
                }
                $tags = Topics::parseTags($values['tags']);
                if ($article === null) {
                    $id = $this->articles->create($columns + ['source' => null, 'full_text' => 1, 'status' => 'published'], $tags);
                    $this->addFlash('success', 'Articolul a fost publicat.');
                } else {
                    $id = (int) $article['id'];
                    $this->articles->update($id, $columns, $tags);
                    $this->addFlash('success', 'Modificările au fost salvate.');
                }

                return $this->redirectToRoute('article_show', ['id' => $id, 'slug' => $columns['slug']]);
            }
        }

        return $this->noindex($this->render('admin/article_form.html.twig', [
            'section' => 'articles', 'article' => $article, 'own' => $own, 'values' => $values, 'errors' => $errors,
        ], new Response(status: $errors === [] ? 200 : 422)));
    }

    private function noindex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
