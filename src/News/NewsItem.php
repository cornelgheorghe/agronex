<?php

namespace App\News;

/** One news entry from an official source: title, short summary, link and, when it can be read, the full text for the article. */
final class NewsItem
{
    private const SUMMARY_LENGTH = 300;

    public readonly string $title;
    public readonly string $summary;

    public function __construct(
        public readonly string $source,
        public readonly string $url,
        string $title,
        string $summary,
        public readonly \DateTimeImmutable $publishedAt,
        /** the full text as the source publishes it (HTML), for the article; null when it could not be read */
        public readonly ?string $body = null,
    ) {
        $this->title = self::shorten(self::clean($title), 400);
        $this->summary = self::shorten(self::clean($summary), self::SUMMARY_LENGTH);
    }

    /** HTML or entity-laden text to one plain line. */
    public static function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>'], [' <br', ' </p>'], $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text) ?? $text;
        $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\[(…|&hellip;|\.\.\.)\]\s*$/u', '…', $text) ?? $text;

        return trim($text);
    }

    private static function shorten(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:–-").'…';
    }

    /** Only https links on the source's own host are kept (no javascript:, no redirects elsewhere). */
    public static function safeUrl(string $url, string $host): ?string
    {
        $parts = parse_url(trim($url));

        return ($parts['scheme'] ?? '') === 'https' && strtolower($parts['host'] ?? '') === $host && \strlen($url) <= 700
            ? trim($url)
            : null;
    }
}
