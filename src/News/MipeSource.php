<?php

namespace App\News;

/**
 * Ministry of Investments and European Projects (mfe.gov.ro): EU funding
 * calls, through the site's public WordPress REST API.
 */
class MipeSource implements NewsSource, FullTextSource
{
    private const HOST = 'mfe.gov.ro';
    private const API = 'https://mfe.gov.ro/wp-json/wp/v2/posts';
    /**
     * 2800 = "Ultimele apeluri" (calls for projects, all programmes),
     * 2736 = "Anunțuri AMPDD 2021-2027" (Programul Dezvoltare Durabilă).
     */
    private const CATEGORIES = [2800, 2736];
    /** Routine payment lists ("Plăți PDDTJ la data de …") are not news for farmers. */
    private const SKIP_TITLE = '/^(list[aă]\s+)?pl[aă][tț]i\b/iu';

    public function __construct(private NewsHttp $http)
    {
    }

    public function key(): string
    {
        return 'mipe';
    }

    public function label(): string
    {
        return 'Fonduri UE';
    }

    public function fetch(callable $isKnown): array
    {
        $url = self::API.'?'.http_build_query([
            'categories' => implode(',', self::CATEGORIES),
            'per_page' => 20,
            '_fields' => 'link,title,excerpt,content,date_gmt',
        ]);
        $posts = json_decode(ltrim($this->http->get($url), "\xEF\xBB\xBF"), true, 16, JSON_THROW_ON_ERROR);
        if (!\is_array($posts)) {
            throw new \RuntimeException('Unexpected answer from the MIPE API.');
        }

        $items = [];
        foreach ($posts as $post) {
            $link = NewsItem::safeUrl((string) ($post['link'] ?? ''), self::HOST);
            $title = NewsItem::clean((string) ($post['title']['rendered'] ?? ''));
            $gmt = (string) ($post['date_gmt'] ?? '');
            $date = preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/', $gmt) ? NewsHttp::date($gmt.'Z') : null;
            if ($link === null || $title === '' || $date === null || preg_match(self::SKIP_TITLE, $title)) {
                continue;
            }
            $items[] = new NewsItem($this->key(), $link, $title, (string) ($post['excerpt']['rendered'] ?? ''), $date, (string) ($post['content']['rendered'] ?? ''));
        }

        return $items;
    }

    /** One post again, found by the last part of its link (WordPress slug). */
    public function body(string $url): ?string
    {
        if (NewsItem::safeUrl($url, self::HOST) === null || !preg_match('#/([a-z0-9%-]+)/?$#i', $url, $m)) {
            return null;
        }
        $posts = json_decode(ltrim($this->http->get(self::API.'?'.http_build_query(['slug' => urldecode($m[1]), '_fields' => 'link,content'])), "\xEF\xBB\xBF"), true);
        foreach (\is_array($posts) ? $posts : [] as $post) {
            if (rtrim((string) ($post['link'] ?? ''), '/') === rtrim($url, '/')) {
                $content = (string) ($post['content']['rendered'] ?? '');

                return trim($content) !== '' ? $content : null;
            }
        }

        return null;
    }
}
