<?php

namespace App\Articles;

use App\News\FullTextSource;
use App\News\NewsItem;
use App\Repository\ArticleRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Turns the official releases into AgroNex articles: the text as published (cleaned), with
 * its source, a category, tags and the key facts quoted from it. Published at once.
 *
 * The same release, published by both MADR and APIA, becomes one article (the first one
 * seen). An article is never imported twice, so the editors' changes stay.
 */
class ArticleImporter
{
    /** below this, the "text" is only a summary: the article says so and links to the source */
    private const MIN_TEXT = 200;

    /** @var array<string, FullTextSource> */
    private array $fullText = [];

    /** @param iterable<\App\News\NewsSource> $sources */
    public function __construct(
        private ArticleRepository $articles,
        #[AutowireIterator('app.news_source')] iterable $sources,
        private ?LoggerInterface $logger = null,
    ) {
        foreach ($sources as $source) {
            if ($source instanceof FullTextSource) {
                $this->fullText[$source->key()] = $source;
            }
        }
    }

    /** @return int|null the new article, or null when it already exists */
    public function import(NewsItem $item): ?int
    {
        if ($this->articles->sourceKnown(hash('sha256', $item->url)) || $this->articles->titleKnown(Topics::titleKey($item->title))) {
            return null;
        }
        [$values, $tags] = self::build($item);

        return $this->articles->create($values, $tags);
    }

    /** @var list<string> the releases the last backfill() could not make into articles, with the reason */
    public array $errors = [];

    /** @var array{found: int, same_title: int} what the last backfill() saw: releases without an article, and those skipped as already published under another link */
    public array $seen = ['found' => 0, 'same_title' => 0];

    /**
     * Articles for the news entries that have none yet, reading their full text again.
     *
     * @return int articles created
     */
    public function backfill(int $limit = 5, int $days = 120): int
    {
        $this->errors = [];
        $this->seen = ['found' => 0, 'same_title' => 0];
        $created = 0;
        $reads = 0;
        foreach ($this->articles->missingFromNews($days, $limit * 6) as $row) {
            if ($reads >= $limit) {
                break;
            }
            ++$this->seen['found'];
            if ($this->articles->titleKnown(Topics::titleKey((string) $row['title']))) {
                ++$this->seen['same_title'];
                continue;
            }
            $body = null;
            if (isset($this->fullText[$row['source']])) {
                ++$reads;
                try {
                    $body = $this->fullText[$row['source']]->body((string) $row['url']);
                } catch (\Throwable $e) {
                    $this->errors[] = $row['url'].': textul nu s-a putut citi ('.$e->getMessage().')';
                    $this->logger?->warning('Full text of {url} not read: {reason}', ['url' => $row['url'], 'reason' => $e->getMessage()]);
                    continue;
                }
            }
            try {
                $item = new NewsItem((string) $row['source'], (string) $row['url'], (string) $row['title'], (string) ($row['summary'] ?? ''), new \DateTimeImmutable((string) $row['published_at']), $body);
                if ($this->import($item) !== null) {
                    ++$created;
                }
            } catch (\Doctrine\DBAL\Exception $e) {
                throw $e;
            } catch (\Throwable $e) {
                // One release that cannot be made into an article does not stop the others.
                $this->errors[] = $row['url'].': '.$e->getMessage();
                $this->logger?->warning('Article from {url} not created: {reason}', ['url' => $row['url'], 'reason' => $e->getMessage()]);
            }
        }

        return $created;
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} the article's columns and its tags */
    public static function build(NewsItem $item): array
    {
        $body = $item->body !== null ? ArticleHtml::clean($item->body, $item->url) : '';
        $text = ArticleHtml::text($body);
        $full = mb_strlen($text) >= self::MIN_TEXT;
        if (!$full) {
            $text = $item->summary;
            $body = $text !== '' ? '<p>'.htmlspecialchars($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8').'</p>' : '';
        }

        return [[
            'slug' => Topics::slug($item->title),
            'title' => $item->title,
            'title_key' => Topics::titleKey($item->title),
            'body' => $body,
            'excerpt' => self::excerpt($text),
            'facts' => $full && ($facts = KeyFacts::extract($text)) !== [] ? json_encode($facts, \JSON_UNESCAPED_UNICODE) : null,
            'category' => Topics::category($item->title, $text, $item->source),
            'source' => $item->source,
            'source_url' => $item->url,
            'source_hash' => hash('sha256', $item->url),
            'full_text' => $full ? 1 : 0,
            'words' => self::words($text),
            'status' => 'published',
            'published_at' => $item->publishedAt->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'),
        ], Topics::tags($item->title, $text)];
    }

    public static function excerpt(string $text, int $max = 300): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:–-').'…';
    }

    public static function words(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }
}
