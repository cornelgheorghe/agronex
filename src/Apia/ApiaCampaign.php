<?php

namespace App\Apia;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * The APIA campaign shown on /apia and in the calculator: amounts per hectare,
 * payment stages and documents, from config/apia.yaml (updated by hand when
 * MADR publishes the order with the amounts).
 */
class ApiaCampaign
{
    /** @var array<string, mixed>|null */
    private ?array $data = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/apia.yaml')] private string $file,
    ) {
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $data = is_file($this->file) ? Yaml::parseFile($this->file) : [];
        $data = \is_array($data) ? $data : [];
        $advance = (float) ($data['advance_percent'] ?? 0);
        $schemes = [];
        foreach ((array) ($data['schemes'] ?? []) as $scheme) {
            if (!\is_array($scheme) || !isset($scheme['code'], $scheme['name'], $scheme['rate'])) {
                continue;
            }
            $scheme['rate'] = (float) $scheme['rate'];
            $scheme['advance'] = round($scheme['rate'] * $advance / 100, 4);
            $schemes[] = $scheme;
        }
        $data['schemes'] = $schemes;
        $data['documents'] = array_values(array_filter((array) ($data['documents'] ?? []), 'is_array'));

        return $this->data = $data;
    }

    /** @return array<string, mixed>|null */
    public function scheme(string $code): ?array
    {
        foreach ($this->all()['schemes'] as $scheme) {
            if ($scheme['code'] === $code) {
                return $scheme;
            }
        }

        return null;
    }

    /**
     * The payment stages with their state at $now (Romanian time): done,
     * running or upcoming, and the share of the payment period already passed.
     *
     * @return list<array{label: string, from: string, to: string, state: string, percent: int}>
     */
    public function payments(?\DateTimeImmutable $now = null): array
    {
        $zone = new \DateTimeZone('Europe/Bucharest');
        $now ??= new \DateTimeImmutable('now', $zone);
        $stages = [];
        foreach ((array) ($this->all()['payments'] ?? []) as $stage) {
            if (!\is_array($stage) || !isset($stage['label'], $stage['from'], $stage['to'])) {
                continue;
            }
            $from = new \DateTimeImmutable((string) $stage['from'].' 00:00:00', $zone);
            $to = new \DateTimeImmutable((string) $stage['to'].' 23:59:59', $zone);
            if ($now > $to) {
                [$state, $percent] = ['done', 100];
            } elseif ($now < $from) {
                [$state, $percent] = ['upcoming', 0];
            } else {
                $span = max(1, $to->getTimestamp() - $from->getTimestamp());
                $percent = (int) max(1, min(99, floor(($now->getTimestamp() - $from->getTimestamp()) * 100 / $span)));
                $state = 'running';
            }
            $stages[] = ['label' => (string) $stage['label'], 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'state' => $state, 'percent' => $percent];
        }

        return $stages;
    }
}
