<?php

namespace App\Ads;

use App\Repository\AdRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Chooses the ad for each slot of a page (ADS_MODE=direct) and counts displays and clicks.
 *
 * - A campaign is shown when it is active, its period includes today, it is booked for the
 *   page's section (or for all) and it has not appeared already on the same page. Among several,
 *   the choice is random, in proportion to their weights.
 * - Counts are per campaign and day, without any visitor data and without cookies. Robots,
 *   link previews, prefetches and the site's own administrators are not counted.
 * - Displays are written after the page has been sent (kernel.terminate), so they cost the
 *   visitor nothing. Without the tables (migration not run), no ad is shown and nothing breaks.
 */
class AdServer implements EventSubscriberInterface, ResetInterface
{
    private const ROBOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|monitor|lighthouse|headless|curl|wget|python|java\/|httpclient|go-http/i';

    /** @var list<array<string, mixed>>|null */
    private ?array $live = null;
    /** @var array<int, true> */
    private array $shown = [];
    /** @var array<int, int> */
    private array $pending = [];

    public function __construct(
        private AdRepository $ads,
        private RequestStack $requests,
        private ?Security $security = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'flush'];
    }

    /** @return array<string, mixed>|null the campaign for this slot on the current page */
    public function pick(string $slot): ?array
    {
        $request = $this->requests->getMainRequest();
        $section = AdFormats::ROUTES[(string) $request?->attributes->get('_route')] ?? null;
        if ($section === null || !isset(AdFormats::SLOTS[$slot])) {
            return null;
        }
        $candidates = array_values(array_filter($this->live(), fn (array $ad) => $ad['slot'] === $slot
            && !isset($this->shown[(int) $ad['id']])
            && ($ad['pages'] === '' || in_array($section, explode(',', (string) $ad['pages']), true))));
        if ($candidates === []) {
            return null;
        }

        $total = array_sum(array_map(static fn (array $ad) => max(1, (int) $ad['weight']), $candidates));
        $roll = random_int(1, $total);
        foreach ($candidates as $ad) {
            $roll -= max(1, (int) $ad['weight']);
            if ($roll <= 0) {
                break;
            }
        }
        $id = (int) $ad['id'];
        $this->shown[$id] = true;
        if ($request !== null && $this->countable($request)) {
            $this->pending[$id] = ($this->pending[$id] ?? 0) + 1;
        }

        return $ad;
    }

    public function click(int $id, Request $request): void
    {
        if (!$this->countable($request)) {
            return;
        }
        try {
            $this->ads->addClick($id, new \DateTimeImmutable());
        } catch (\Doctrine\DBAL\Exception $e) {
            $this->logger?->warning('Ad click not counted: {reason}', ['reason' => $e->getMessage()]);
        }
    }

    /** Between requests in a long-running process: forget the page's campaigns. */
    public function reset(): void
    {
        $this->flush();
        $this->live = null;
        $this->shown = [];
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }
        try {
            $this->ads->addImpressions($this->pending, new \DateTimeImmutable());
        } catch (\Doctrine\DBAL\Exception $e) {
            $this->logger?->warning('Ad impressions not counted: {reason}', ['reason' => $e->getMessage()]);
        }
        $this->pending = [];
    }

    /** Whether a request comes from a person who is not one of the site's administrators. */
    public function countable(Request $request): bool
    {
        $agent = (string) $request->headers->get('User-Agent', '');
        $purpose = strtolower((string) ($request->headers->get('Sec-Purpose') ?? $request->headers->get('Purpose') ?? ''));

        return $agent !== '' && !preg_match(self::ROBOTS, $agent) && !str_contains($purpose, 'prefetch')
            && !($this->security?->isGranted('ROLE_ADMIN') ?? false);
    }

    /** @return list<array<string, mixed>> */
    private function live(): array
    {
        if ($this->live === null) {
            try {
                $this->live = $this->ads->live(new \DateTimeImmutable('today'));
            } catch (\Doctrine\DBAL\Exception $e) {
                $this->logger?->warning('Ads unavailable: {reason}', ['reason' => $e->getMessage()]);
                $this->live = [];
            }
        }

        return $this->live;
    }
}
