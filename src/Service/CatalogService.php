<?php

namespace App\Service;

use App\Microservice\CatalogClient;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads organizations, funding and events from the catalog microservice.
 *
 * The catalog is a separate service: when it is down or answers with an
 * error, the lists come back empty and isUnavailable() is true, so the pages
 * still render (with a notice) instead of failing with a 500 error.
 */
class CatalogService implements ResetInterface
{
    private bool $unavailable = false;

    public function __construct(private CatalogClient $client, private ?LoggerInterface $logger = null)
    {
    }

    public function list(string $kind, string $q = '', string $region = ''): array
    {
        return array_values(array_filter(
            $this->fetch($kind),
            fn ($x) => ($q === '' || mb_stripos(($x['name'] ?? '').' '.($x['description'] ?? ''), $q) !== false)
                && ($region === '' || ($x['region'] ?? '') === $region)
        ));
    }

    public function find(string $kind, int $id): ?array
    {
        foreach ($this->list($kind) as $item) {
            if (($item['id'] ?? null) === $id) {
                return $item;
            }
        }

        return null;
    }

    /** True once a call in this request failed to reach the catalog. */
    public function isUnavailable(): bool
    {
        return $this->unavailable;
    }

    public function reset(): void
    {
        $this->unavailable = false;
    }

    /** @return list<array<string, mixed>> */
    private function fetch(string $kind): array
    {
        try {
            $items = $this->client->get($kind);
        } catch (HttpClientException $e) {
            $this->unavailable = true;
            $this->logger?->warning('Catalog unavailable: {reason}', ['reason' => $e->getMessage(), 'kind' => $kind]);

            return [];
        }

        return array_values(array_filter($items, 'is_array'));
    }
}
