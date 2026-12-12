<?php

namespace App\News;

/** Ministry of Agriculture press releases: the official RSS feed of madr.ro. */
class MadrSource implements NewsSource, FullTextSource
{
    private const FEED = 'https://www.madr.ro/comunicare.html?format=feed&type=rss';
    private const HOST = 'www.madr.ro';

    public function __construct(private NewsHttp $http)
    {
    }

    public function key(): string
    {
        return 'madr';
    }

    public function label(): string
    {
        return 'MADR';
    }

    public function fetch(callable $isKnown): array
    {
        $xml = NewsHttp::xml($this->http->get(self::FEED, extraCa: true), self::FEED);

        $items = [];
        foreach ($xml->channel->item ?? [] as $entry) {
            $url = NewsItem::safeUrl((string) $entry->link, self::HOST);
            $date = NewsHttp::date((string) $entry->pubDate);
            $title = (string) $entry->title;
            if ($url === null || $date === null || trim($title) === '') {
                continue;
            }
            $items[] = new NewsItem($this->key(), $url, $title, (string) $entry->description, $date, (string) $entry->description);
        }

        return $items;
    }

    /** Older releases, no longer in the feed: the article body of their page (Joomla). */
    public function body(string $url): ?string
    {
        if (NewsItem::safeUrl($url, self::HOST) === null) {
            return null;
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$this->http->get($url, extraCa: true), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $node = (new \DOMXPath($dom))->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' com-content-article__body ') or @itemprop='articleBody']")->item(0);
        if ($node === null) {
            return null;
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $dom->saveHTML($child);
        }

        return trim($inner) !== '' ? $inner : null;
    }
}
