<?php

namespace App\Controller;

use App\Events\EventCalendar;
use App\News\NewsFetcher;
use App\Repository\FundingRepository;
use App\Repository\ArticleRepository;
use App\Repository\NewsRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The header search: news, calls, programmes and events, by words in their titles and summaries. */
final class SearchController extends AbstractController
{
    public const MAX_WORDS = 6;

    /** Words that would match nearly everything. */
    private const STOP = ['de', 'la', 'si', 'și', 'in', 'în', 'cu', 'pe', 'un', 'una', 'al', 'ai', 'ale', 'din', 'pt', 'sau', 'mai', 'ca', 'că', 'se', 'sa', 'să', 'pentru', 'privind', 'prin', 'care'];

    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    #[Route('/cautare', name: 'search', methods: ['GET'])]
    public function search(Request $request, NewsRepository $news, NewsFetcher $fetcher, FundingRepository $funding, EventCalendar $calendar, ArticleRepository $articles): Response
    {
        $query = trim(preg_replace('/\s+/u', ' ', mb_substr($request->query->getString('q'), 0, 100)) ?? '');
        $words = self::words($query);
        $results = null;
        $failed = false;
        if ($words !== []) {
            $results = ['calls' => [], 'news' => [], 'events' => [], 'programs' => []];
            // Each part on its own: one table missing or down does not hide the others.
            try {
                $results['calls'] = $funding->searchCalls($words);
                $results['programs'] = $funding->searchPrograms($words);
            } catch (\Doctrine\DBAL\Exception $e) {
                $this->logger?->error('Search unavailable (funding): {reason}', ['reason' => $e->getMessage()]);
                $failed = true;
            }
            try {
                $results['news'] = $articles->search($words);
            } catch (\Doctrine\DBAL\Exception) {
                try {
                    $results['news'] = $news->search($words);
                } catch (\Doctrine\DBAL\Exception $e) {
                    $this->logger?->error('Search unavailable (news): {reason}', ['reason' => $e->getMessage()]);
                    $failed = true;
                }
            }
            $results['events'] = $calendar->search($words);
        }

        return $this->render('search.html.twig', [
            'query' => $query,
            'too_short' => $query !== '' && $words === [],
            'results' => $results,
            'total' => $results === null ? 0 : array_sum(array_map('count', $results)),
            'failed' => $failed,
            'labels' => $fetcher->labels(),
        ]);
    }

    /**
     * The words worth looking for: at least 2 letters, not a STOP word, without duplicates,
     * at most MAX_WORDS of them; none when the whole query is under 3 letters.
     *
     * @return list<string>
     */
    public static function words(string $query): array
    {
        if (mb_strlen($query) < 3) {
            return [];
        }
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (mb_strlen($word) >= 2 && !\in_array($word, self::STOP, true) && !\in_array($word, $words, true)) {
                $words[] = $word;
            }
        }

        return \array_slice($words, 0, self::MAX_WORDS);
    }
}
