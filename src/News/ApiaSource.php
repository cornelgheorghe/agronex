<?php

namespace App\News;

/**
 * APIA press releases and news.
 *
 * apia.org.ro has its RSS feeds and REST API switched off, so the entries are
 * found through its public sitemap (standard XML, allowed by robots.txt) and
 * each new one is read once for the title, summary and date that the page
 * publishes for sharing (Open Graph / schema.org).
 */
class ApiaSource implements NewsSource, FullTextSource
{
    private const INDEX = 'https://apia.org.ro/sitemap_index.xml';
    private const HOST = 'apia.org.ro';
    /** sitemap file prefix => path of the entries it lists */
    private const TYPES = ['comunicat_de_presa' => 'comunicat-de-presa', 'noutate' => 'noutate'];
    private const LATEST_PER_TYPE = 12;
    /** Pages read per run: the first run fills in, later runs only see what is new. */
    private const NEW_PAGES_PER_RUN = 10;

    public function __construct(private NewsHttp $http)
    {
    }

    public function key(): string
    {
        return 'apia';
    }

    public function label(): string
    {
        return 'APIA';
    }

    public function fetch(callable $isKnown): array
    {
        $index = NewsHttp::xml($this->http->get(self::INDEX, extraCa: true), self::INDEX);

        $candidates = [];
        foreach (self::TYPES as $prefix => $path) {
            $entries = [];
            foreach ($index->sitemap ?? [] as $sitemap) {
                $loc = (string) $sitemap->loc;
                if (preg_match('#^https://apia\.org\.ro/'.$prefix.'-sitemap\d*\.xml$#', $loc)) {
                    $entries += $this->sitemapEntries($loc, $path);
                }
            }
            arsort($entries);
            $candidates += \array_slice($entries, 0, self::LATEST_PER_TYPE, true);
        }
        arsort($candidates);

        $items = [];
        $budget = self::NEW_PAGES_PER_RUN;
        foreach (array_keys($candidates) as $url) {
            if ($isKnown($url)) {
                continue;
            }
            if ($budget-- <= 0) {
                break;
            }
            $item = $this->article($url, $candidates[$url]);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** @return array<string, string> url => lastmod */
    private function sitemapEntries(string $loc, string $path): array
    {
        $xml = NewsHttp::xml($this->http->get($loc, extraCa: true), $loc);
        $entries = [];
        foreach ($xml->url ?? [] as $entry) {
            $url = NewsItem::safeUrl((string) $entry->loc, self::HOST);
            if ($url !== null && preg_match('#^https://apia\.org\.ro/'.$path.'/[a-z0-9-]+/?$#', $url)) {
                $entries[$url] = (string) $entry->lastmod;
            }
        }

        return $entries;
    }

    public function body(string $url): ?string
    {
        return NewsItem::safeUrl($url, self::HOST) === null ? null : self::content($this->http->get($url, extraCa: true));
    }

    /** The text of a release: the post content widget of the page (Elementor), without the rest of the page. */
    public static function content(string $html): ?string
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        $node = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' elementor-widget-theme-post-content ')]")->item(0)
            ?? $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' entry-content ')]")->item(0);
        if ($node === null) {
            return null;
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $dom->saveHTML($child);
        }

        return trim($inner) !== '' ? $inner : null;
    }

    private function article(string $url, string $lastmod): ?NewsItem
    {
        $html = $this->http->get($url, extraCa: true);

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);
        $meta = static fn (string $property): string => trim((string) $xpath->evaluate('string(//meta[@property="'.$property.'"]/@content)'));

        $title = preg_replace('/\s+[-–|]\s+APIA\s*$/u', '', $meta('og:title')) ?? '';
        if (trim($title) === '') {
            return null;
        }
        $published = preg_match('/"datePublished"\s*:\s*"([^"]+)"/', $html, $m) ? $m[1] : $meta('article:published_time');
        $date = NewsHttp::date($published !== '' ? $published : $lastmod);
        if ($date === null) {
            return null;
        }

        return new NewsItem($this->key(), $url, $title, $meta('og:description'), $date, self::content($html));
    }
}
