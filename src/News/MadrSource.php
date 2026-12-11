<?php

namespace App\News;

/** Ministry of Agriculture press releases: the official RSS feed of madr.ro. */
class MadrSource implements NewsSource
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
            $items[] = new NewsItem($this->key(), $url, $title, (string) $entry->description, $date);
        }

        return $items;
    }
}
