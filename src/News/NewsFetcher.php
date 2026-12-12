<?php

namespace App\News;

use App\Articles\ArticleImporter;
use App\Repository\NewsRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Collects the latest entries from every source; one failing source does not stop the others. */
class NewsFetcher
{
    /** @var array<string, NewsSource> */
    private array $sources = [];

    /** @param iterable<NewsSource> $sources */
    public function __construct(
        #[AutowireIterator('app.news_source')] iterable $sources,
        private NewsRepository $news,
        private ?LoggerInterface $logger = null,
        private ?ArticleImporter $articles = null,
    ) {
        foreach ($sources as $source) {
            $this->sources[$source->key()] = $source;
        }
    }

    /** @return array<string, string> key => label, in display order */
    public function labels(): array
    {
        $labels = [];
        foreach (['apia', 'madr', 'mipe'] as $key) {
            if (isset($this->sources[$key])) {
                $labels[$key] = $this->sources[$key]->label();
            }
        }
        foreach ($this->sources as $key => $source) {
            $labels[$key] ??= $source->label();
        }

        return $labels;
    }

    /**
     * @param list<string> $only source keys; empty = all
     *
     * @return array<string, array{new: int, error: ?string}>
     */
    public function run(array $only = []): array
    {
        $report = [];
        $tomorrow = new \DateTimeImmutable('+1 day');
        // APIA's sitemap still lists announcements older than we keep: saving them only for prune() to delete
        // them again made every run report them as new.
        $oldest = new \DateTimeImmutable('-'.NewsRepository::KEEP_DAYS.' days');
        foreach ($this->sources as $key => $source) {
            if ($only !== [] && !\in_array($key, $only, true)) {
                continue;
            }
            $new = 0;
            try {
                foreach ($source->fetch($this->news->isKnown(...)) as $item) {
                    if ($item->publishedAt <= $tomorrow && $item->publishedAt >= $oldest && $this->news->save($item)) {
                        ++$new;
                        $this->article($item);
                    }
                }
                $report[$key] = ['new' => $new, 'error' => null];
            } catch (\Throwable $e) {
                $this->logger?->warning('News source {source} failed: {reason}', ['source' => $key, 'reason' => $e->getMessage()]);
                $report[$key] = ['new' => $new, 'error' => $e->getMessage()];
            }
        }
        $this->news->prune();
        // A few older entries per run, until every saved release has its article.
        try {
            $this->articles?->backfill();
        } catch (\Throwable $e) {
            $this->logger?->warning('Articles not completed: {reason}', ['reason' => $e->getMessage()]);
        }

        return $report;
    }

    /** Every new release becomes an article at once; a failure here never stops the news. */
    private function article(NewsItem $item): void
    {
        try {
            $this->articles?->import($item);
        } catch (\Throwable $e) {
            $this->logger?->warning('Article from {url} not created: {reason}', ['url' => $item->url, 'reason' => $e->getMessage()]);
        }
    }
}
