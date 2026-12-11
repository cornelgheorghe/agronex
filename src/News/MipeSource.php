<?php

namespace App\News;

/**
 * Ministry of Investments and European Projects (mfe.gov.ro): EU funding
 * calls, through the site's public WordPress REST API.
 */
class MipeSource implements NewsSource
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
        return 'Fonduri UE (MIPE)';
    }

    public function fetch(callable $isKnown): array
    {
        $url = self::API.'?'.http_build_query([
            'categories' => implode(',', self::CATEGORIES),
            'per_page' => 20,
            '_fields' => 'link,title,excerpt,date_gmt',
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
            $items[] = new NewsItem($this->key(), $link, $title, (string) ($post['excerpt']['rendered'] ?? ''), $date);
        }

        return $items;
    }
}
