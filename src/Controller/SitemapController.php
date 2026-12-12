<?php

namespace App\Controller;

use App\Articles\Topics;
use App\Repository\ArticleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** robots.txt and sitemap.xml, so search engines find the articles as soon as they are published. */
final class SitemapController extends AbstractController
{
    private const PAGES = ['home', 'apia', 'funding', 'market', 'events', 'articles', 'ads', 'info', 'organizations', 'advertise'];

    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function robots(): Response
    {
        $text = "User-agent: *\nDisallow: /admin/\nDisallow: /dashboard\nDisallow: /r/\nDisallow: /cautare\n\nSitemap: https://agronex.ro/sitemap.xml\n";

        return new Response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=86400']);
    }

    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(ArticleRepository $articles): Response
    {
        $urls = [];
        foreach (self::PAGES as $route) {
            $urls[] = ['loc' => $this->generateUrl($route, [], UrlGeneratorInterface::ABSOLUTE_URL), 'lastmod' => null];
        }
        foreach (array_keys(Topics::CATEGORIES) as $category) {
            $urls[] = ['loc' => $this->generateUrl('article_category', ['category' => $category], UrlGeneratorInterface::ABSOLUTE_URL), 'lastmod' => null];
        }
        try {
            foreach ($articles->forSitemap() as $row) {
                $urls[] = [
                    'loc' => $this->generateUrl('article_show', ['id' => $row['id'], 'slug' => $row['slug']], UrlGeneratorInterface::ABSOLUTE_URL),
                    'lastmod' => (new \DateTimeImmutable((string) $row['updated_at']))->format('Y-m-d'),
                ];
            }
        } catch (\Doctrine\DBAL\Exception) {
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url['loc'], \ENT_XML1).'</loc>'.($url['lastmod'] ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '')."</url>\n";
        }

        return new Response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
