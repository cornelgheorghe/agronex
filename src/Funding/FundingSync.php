<?php

namespace App\Funding;

use App\Repository\FundingRepository;
use Psr\Log\LoggerInterface;

/**
 * Copies farming programmes and calls from the portal. Each page is read only
 * when the portal reports it changed, and at most PAGES_PER_RUN pages per run,
 * so the first full copy takes a few runs and later runs are a few requests.
 */
class FundingSync
{
    private const PAGES_PER_RUN = 30;

    public function __construct(
        private FundingPortal $portal,
        private FundingRepository $funding,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /** @return array{programs: int, calls: int, pending: int, errors: list<string>} */
    public function run(): array
    {
        $report = ['programs' => 0, 'calls' => 0, 'pending' => 0, 'errors' => []];
        $budget = self::PAGES_PER_RUN;

        foreach (['program' => fn () => $this->portal->programs(), 'call' => fn () => $this->portal->calls()] as $kind => $list) {
            try {
                $entries = $list();
            } catch (\Throwable $e) {
                $report['errors'][] = sprintf('%s list: %s', $kind, $e->getMessage());
                $this->logger?->warning('Funding portal {kind} list failed: {reason}', ['kind' => $kind, 'reason' => $e->getMessage()]);
                continue;
            }

            $known = $this->funding->modifiedTimes($kind);
            foreach ($entries as $entry) {
                if (($known[$entry['id']] ?? null) === $entry['modified'].'') {
                    continue;
                }
                if ($budget <= 0) {
                    ++$report['pending'];
                    continue;
                }
                --$budget;
                try {
                    if ($kind === 'program') {
                        $this->funding->saveProgram($entry + $this->portal->programDetails($entry['url']));
                        ++$report['programs'];
                    } else {
                        $this->funding->saveCall($entry + $this->portal->callDetails($entry['url']));
                        ++$report['calls'];
                    }
                } catch (\Throwable $e) {
                    $report['errors'][] = sprintf('%s %s: %s', $kind, $entry['url'], $e->getMessage());
                    $this->logger?->warning('Funding portal page failed: {reason}', ['url' => $entry['url'], 'reason' => $e->getMessage()]);
                }
            }
            $this->funding->removeOthers($kind, array_column($entries, 'id'));
        }

        return $report;
    }
}
