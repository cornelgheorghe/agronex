<?php

namespace App\Controller;

use App\Apia\ApiaCampaign;
use App\Articles\KeyFacts;
use App\Articles\Topics;
use App\News\NewsFetcher;
use App\Repository\ArticleRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The articles: all of them, by category, by tag, and each one. */
final class ArticleController extends AbstractController
{
    private const CATEGORY = 'plati-apia|fonduri-europene|zootehnie|culturi|piata|legislatie|politici-agricole';

    public function __construct(
        private ArticleRepository $articles,
        private NewsFetcher $fetcher,
        private ?LoggerInterface $logger = null,
    ) {
    }

    #[Route('/articole', name: 'articles', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->listing($request, [], [
            'heading' => 'Articole', 'highlight' => 'pentru fermieri',
            'text' => 'Comunicatele oficiale APIA, ale Ministerului Agriculturii și ale Fondurilor UE, publicate integral, cu sursa, categoria și datele importante scoase în evidență.',
        ]);
    }

    #[Route('/articole/eticheta/{tag}', name: 'article_tag', requirements: ['tag' => '[a-z0-9-]{1,80}'], methods: ['GET'])]
    public function tag(string $tag, Request $request): Response
    {
        try {
            $found = $this->articles->tag($tag);
        } catch (\Doctrine\DBAL\Exception) {
            $found = null;
        }
        if ($found === null) {
            throw $this->createNotFoundException();
        }

        return $this->listing($request, ['tag' => $tag], [
            'heading' => '#'.$found['name'], 'text' => 'Toate articolele cu eticheta „'.$found['name'].'”, cele mai noi întâi.', 'tag' => $found,
        ]);
    }

    #[Route('/articole/{category}', name: 'article_category', requirements: ['category' => self::CATEGORY], methods: ['GET'])]
    public function category(string $category, Request $request): Response
    {
        $def = Topics::CATEGORIES[$category];

        return $this->listing($request, ['category' => $category], [
            'heading' => $def['name'], 'text' => $def['text'], 'category' => $category,
        ]);
    }

    /** Our own illustration of a category, used as the picture of its articles. */
    #[Route('/ilustratii/{category}.svg', name: 'article_illustration', requirements: ['category' => self::CATEGORY], methods: ['GET'])]
    public function illustration(string $category): Response
    {
        $response = $this->render('articles/illustration.svg.twig', ['category' => $category]);
        $response->headers->set('Content-Type', 'image/svg+xml; charset=UTF-8');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'");
        $response->setPublic();
        $response->setMaxAge(604800);

        return $response;
    }

    #[Route('/articole/{id}-{slug}', name: 'article_show', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], methods: ['GET'])]
    public function show(int $id, string $slug, ApiaCampaign $apia): Response
    {
        $article = $this->articles->find($id);
        $editor = $this->isGranted('ROLE_SUPER_ADMIN');
        if ($article === null || $article['status'] === 'deleted' || ($article['status'] !== 'published' && !$editor)) {
            throw $this->createNotFoundException();
        }
        if ($slug !== $article['slug']) {
            return $this->redirectToRoute('article_show', ['id' => $id, 'slug' => $article['slug']], 301);
        }
        try {
            $related = $this->articles->related($article, 3);
        } catch (\Doctrine\DBAL\Exception) {
            $related = [];
        }

        $response = $this->render('articles/show.html.twig', [
            'article' => $article,
            'blocks' => self::blocks((string) $article['body']),
            'facts' => json_decode((string) ($article['facts'] ?? ''), true) ?: [],
            'fact_labels' => KeyFacts::LABELS,
            'intro' => self::paragraphs((string) ($article['intro'] ?? '')),
            'minutes' => max(1, (int) ceil((int) $article['words'] / 200)),
            'related' => $related,
            'labels' => $this->fetcher->labels(),
            'apia' => $apia->all(),
            'editor' => $editor,
        ]);
        if ($article['status'] !== 'published') {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }

    /**
     * The text cut into its top-level blocks, with the places of the in-article ads: after the
     * first paragraph, after the fourth (or at the end of a shorter text) and at the end.
     *
     * @return list<array{html: string, ad: int|null}>
     */
    public static function blocks(string $body): array
    {
        preg_match_all('#<(p|h2|h3|ul|ol|blockquote|table)\b[^>]*>.*?</\1>#s', $body, $m);
        $tags = $m[1];
        $count = \count(array_filter($tags, static fn (string $t) => $t === 'p'));
        $blocks = [];
        $paragraphs = 0;
        $due = [];
        foreach ($m[0] as $i => $html) {
            $ad = null;
            if ($tags[$i] === 'p') {
                ++$paragraphs;
                if ($paragraphs === 1 && $count > 1) {
                    $due[] = 1;
                } elseif ($paragraphs === 4 && $count > 4) {
                    $due[] = 2;
                }
                // Never between a paragraph and the list or table it introduces: wait for the next free place.
                $next = $tags[$i + 1] ?? null;
                if ($due !== [] && $next !== null && \in_array($next, ['p', 'h2', 'h3'], true) && !str_ends_with(rtrim(strip_tags($html)), ':')) {
                    $ad = array_shift($due);
                }
            }
            $blocks[] = ['html' => $html, 'ad' => $ad];
        }

        return $blocks;
    }

    /** @return list<string> the editors' introduction, one item per paragraph */
    private static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/u', str_replace("\r", '', $text)) ?: []), static fn (string $p) => $p !== ''));
    }

    /**
     * @param array{category?: string, tag?: string} $filter
     * @param array<string, mixed>                    $page
     */
    private function listing(Request $request, array $filter, array $page): Response
    {
        $number = max(1, min(500, $request->query->getInt('pagina', 1)));
        try {
            $result = $this->articles->page($filter, $number);
            $counts = $this->articles->categoryCounts();
            $tags = $this->articles->popularTags(24);
            $failed = false;
        } catch (\Doctrine\DBAL\Exception $e) {
            $this->logger?->error('Articles unavailable: {reason}', ['reason' => $e->getMessage()]);
            $result = ['items' => [], 'total' => 0];
            $counts = [];
            $tags = [];
            $failed = true;
        }
        $pages = max(1, (int) ceil($result['total'] / ArticleRepository::PER_PAGE));
        if ($number > $pages && $result['total'] > 0) {
            throw $this->createNotFoundException();
        }
        $response = $this->render('articles/index.html.twig', $page + [
            'items' => $result['items'], 'total' => $result['total'], 'page' => $number, 'pages' => $pages,
            'counts' => $counts, 'tags' => $tags, 'labels' => $this->fetcher->labels(), 'failed' => $failed,
            'category' => $page['category'] ?? null, 'tag' => $page['tag'] ?? null,
            'route' => (string) $request->attributes->get('_route'), 'route_params' => (array) $request->attributes->get('_route_params', []),
        ]);
        if ($failed) {
            $response->setStatusCode(503);
        }

        return $response;
    }
}
