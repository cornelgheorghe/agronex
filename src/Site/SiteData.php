<?php

namespace App\Site;

use App\News\NewsFetcher;
use App\Repository\FundingRepository;
use App\Repository\ArticleRepository;
use App\Repository\NewsRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Twig\AppExtension;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * What every page shows around its content (Twig global "site"): the latest
 * official news in the top strip, the number of open calls in the menu, and
 * the open and coming calls used by the "Verifică eligibilitatea" window.
 * Read once per request; a database failure only hides these parts.
 */
class SiteData implements ResetInterface
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        private NewsRepository $news,
        private FundingRepository $funding,
        private NewsFetcher $fetcher,
        private ?LoggerInterface $logger = null,
        private ?ArticleRepository $articles = null,
        private ?UrlGeneratorInterface $urls = null,
    ) {
    }

    /** @return array{title: string, url: string, source: string, published_at: string, internal: bool}|null */
    public function ticker(): ?array
    {
        return $this->remember('ticker', function () {
            $labels = $this->fetcher->labels();
            // The latest APIA release, as our article; before the articles migration, the entry linking to the source.
            try {
                $article = $this->articles?->latest(['sources' => ['apia']], 1)[0] ?? $this->articles?->latest([], 1)[0] ?? null;
                if ($article !== null && $this->urls !== null) {
                    return ['title' => (string) $article['title'], 'url' => $this->urls->generate('article_show', ['id' => $article['id'], 'slug' => $article['slug']]),
                        'source' => $article['source'] !== null ? ($labels[$article['source']] ?? strtoupper((string) $article['source'])) : 'AgroNex',
                        'published_at' => (string) $article['published_at'], 'internal' => true];
                }
            } catch (\Doctrine\DBAL\Exception) {
            }
            $item = $this->news->latest(isset($labels['apia']) ? ['apia'] : array_keys($labels), 1)[0]
                ?? $this->news->latest(array_keys($labels), 1)[0] ?? null;
            if ($item === null) {
                return null;
            }

            return ['title' => (string) $item['title'], 'url' => (string) $item['url'], 'source' => $labels[$item['source']] ?? (string) $item['source'], 'published_at' => (string) $item['published_at'], 'internal' => false];
        });
    }

    /** @return list<array<string, mixed>> open calls, the nearest deadline first */
    public function openCalls(): array
    {
        return $this->remember('open', fn () => $this->funding->calls(FundingRepository::OPEN, 200)) ?? [];
    }

    public function openCount(): ?int
    {
        $open = $this->remember('open', fn () => $this->funding->calls(FundingRepository::OPEN, 200));

        return $open === null ? null : \count($open);
    }

    /** @return list<array<string, mixed>> calls opening soon */
    public function upcomingCalls(): array
    {
        return $this->remember('upcoming', fn () => $this->funding->calls(FundingRepository::UPCOMING, 30)) ?? [];
    }

    /**
     * Open and coming calls in the form the eligibility window searches.
     *
     * @return list<array<string, string|null>>
     */
    public function eligibilityCalls(): array
    {
        $list = [];
        foreach ([...$this->openCalls(), ...$this->upcomingCalls()] as $call) {
            $card = AppExtension::callCard($call);
            $list[] = [
                'title' => (string) $call['title'],
                'url' => (string) $call['url'],
                'text' => trim($call['title'].' '.($call['program'] ?? '').' '.($call['beneficiaries'] ?? '')),
                'beneficiaries' => (string) ($call['beneficiaries'] ?? ''),
                'status' => $card['status'],
                'program' => $card['program'],
            ];
        }

        return $list;
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function remember(string $key, callable $read): mixed
    {
        if (!\array_key_exists($key, $this->cache)) {
            try {
                $this->cache[$key] = $read();
            } catch (\Doctrine\DBAL\Exception $e) {
                $this->logger?->error('Site data unavailable ({part}): {reason}', ['part' => $key, 'reason' => $e->getMessage()]);
                $this->cache[$key] = null;
            }
        }

        return $this->cache[$key];
    }
}
