<?php

namespace App\Market;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The market and weather data saved by app:market:fetch (var/data/market.json),
 * ready for the pages. Each part keeps its last good copy when a source fails.
 */
class MarketData
{
    /** A part older than this is not shown: better nothing than stale figures. */
    private const MAX_AGE = ['prices' => 21 * 86400, 'rate' => 7 * 86400, 'weather' => 12 * 3600];

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/data/market.json')] private string $file,
    ) {
    }

    /** @param array<string, mixed> $parts prices, rate and/or weather, as MarketFetcher returns them */
    public function save(array $parts, ?int $now = null): void
    {
        $now ??= time();
        $data = $this->raw();
        foreach ($parts as $name => $value) {
            $data[$name] = ['saved_at' => $now, 'value' => $value];
        }
        $dir = \dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create '.$dir);
        }
        $tmp = $this->file.'.'.bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        rename($tmp, $this->file);
        $this->data = $data;
    }

    /** RON for one euro, from the ECB. @return array{value: float, date: string}|null */
    public function rate(?int $now = null): ?array
    {
        return $this->part('rate', $now);
    }

    /**
     * Prices with the lei value (at the ECB rate) and the change from the
     * previous reported week.
     *
     * @return list<array<string, mixed>>
     */
    public function prices(?int $now = null): array
    {
        $series = $this->part('prices', $now) ?? [];
        $rate = $this->rate($now)['value'] ?? null;
        $list = [];
        foreach ($series as $row) {
            if (!\is_array($row) || !isset($row['eur'], $row['label'])) {
                continue;
            }
            $previous = $row['previous_eur'] ?? null;
            $row['lei'] = $rate === null ? null : (int) round($row['eur'] * $rate);
            $row['change_eur'] = $previous === null ? null : round($row['eur'] - $previous, 2);
            $row['change_lei'] = $previous === null || $rate === null ? null : (int) round(($row['eur'] - $previous) * $rate);
            $row['change_pct'] = $previous ? round(($row['eur'] - $previous) * 100 / $previous, 1) : null;
            $row['trend'] = $row['change_pct'] === null ? 'flat' : ($row['change_pct'] >= 0.5 ? 'up' : ($row['change_pct'] <= -0.5 ? 'down' : 'flat'));
            $list[] = $row;
        }

        return $list;
    }

    /** @return array<string, mixed>|null */
    public function price(string $key, ?int $now = null): ?array
    {
        foreach ($this->prices($now) as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The weather of each region, with words for the sky and the soil and a
     * note for farm work drawn from the 7-day forecast.
     *
     * @return array<string, array<string, mixed>>
     */
    public function weather(?int $now = null): array
    {
        $regions = [];
        foreach ((array) ($this->part('weather', $now) ?? []) as $key => $w) {
            if (!\is_array($w) || !isset(MarketFetcher::REGIONS[$key])) {
                continue;
            }
            [$title, $option, $place] = MarketFetcher::REGIONS[$key];
            [$sky, $icon] = self::sky((int) $w['code']);
            $regions[$key] = $w + [
                'title' => $title,
                'option' => $option,
                'place' => $place,
                'sky' => $sky,
                'icon' => $icon,
                'soil_label' => self::soil($w['soil'] ?? null),
                'advice' => self::advice($w),
            ];
        }

        return $regions;
    }

    /** @return array{0: string, 1: string} words and icon for a WMO weather code */
    public static function sky(int $code): array
    {
        return match (true) {
            $code === 0 => ['Senin', 'sun'],
            $code === 1 => ['Predominant senin', 'cloud-sun'],
            $code === 2 => ['Cer parțial noros', 'cloud-sun'],
            $code === 3 => ['Cer acoperit', 'cloud'],
            \in_array($code, [45, 48], true) => ['Ceață', 'cloud-fog'],
            \in_array($code, [51, 53, 55], true) => ['Burniță', 'cloud-drizzle'],
            \in_array($code, [56, 57, 66, 67], true) => ['Ploaie care îngheață', 'cloud-snow'],
            \in_array($code, [61, 80], true) => ['Ploaie slabă', 'cloud-rain'],
            \in_array($code, [63, 65, 81, 82], true) => ['Ploaie', 'cloud-rain'],
            \in_array($code, [71, 73, 75, 77, 85, 86], true) => ['Ninsoare', 'cloud-snow'],
            $code >= 95 => ['Furtună', 'cloud-lightning'],
            default => ['Variabil', 'cloud-sun'],
        };
    }

    /**
     * Words for the volumetric water content of the soil at 3–9 cm.
     *
     * @return array{0: string, 1: string}|null text and tone (low, ok, high)
     */
    public static function soil(?float $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $percent = (int) round($value * 100);

        return match (true) {
            $value < 0.15 => ['Scăzută ('.$percent.'%)', 'low'],
            $value < 0.25 => ['Moderată ('.$percent.'%)', 'ok'],
            $value <= 0.40 => ['Bună ('.$percent.'%)', 'ok'],
            default => ['Ridicată ('.$percent.'%)', 'high'],
        };
    }

    /** @param array<string, mixed> $w */
    public static function advice(array $w): string
    {
        $num = static fn (float $v) => str_replace('.', ',', (string) round($v, 1));
        $min = $w['min7'] ?? null;
        $rain = $w['rain7'] ?? null;
        $wind = $w['wind7'] ?? null;
        $soil = $w['soil'] ?? null;

        return match (true) {
            $min !== null && $min <= -10 => 'Ger puternic prognozat (până la '.$num($min).'°C). Verificați adăposturile animalelor și protejați instalațiile de apă.',
            $min !== null && $min <= -2 => 'Nopți cu îngheț în următoarele 7 zile (până la '.$num($min).'°C). Culturile de toamnă intră în repaus; amânați fertilizările și tratamentele.',
            $rain !== null && $rain >= 30 => 'Precipitații însemnate în următoarele 7 zile ('.$num($rain).' l/mp). Evitați intrarea cu utilaje grele pe terenurile umede și verificați drenajul.',
            $wind !== null && $wind >= 40 => 'Vânt puternic prognozat (până la '.$num($wind).' km/h). Nu se recomandă tratamentele fitosanitare în zilele cu vânt.',
            $soil !== null && $soil < 0.15 => 'Rezerva de apă din stratul de suprafață este scăzută. Lucrările minime ale solului ajută la păstrarea umidității.',
            default => 'Fără fenomene deosebite în următoarele 7 zile'.($min !== null ? ' (minima: '.$num($min).'°C'.($rain !== null ? ', '.$num($rain).' l/mp' : '').')' : '').'. Condiții potrivite pentru lucrările de sezon.',
        };
    }

    /** When the part was saved (Unix time), or null. */
    public function savedAt(string $part): ?int
    {
        $saved = $this->raw()[$part]['saved_at'] ?? null;

        return \is_int($saved) ? $saved : null;
    }

    private function part(string $name, ?int $now): mixed
    {
        $now ??= time();
        $part = $this->raw()[$name] ?? null;
        if (!\is_array($part) || !\is_int($part['saved_at'] ?? null) || $now - $part['saved_at'] > self::MAX_AGE[$name]) {
            return null;
        }

        return $part['value'] ?? null;
    }

    /** @return array<string, mixed> */
    private function raw(): array
    {
        if ($this->data === null) {
            $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
            $this->data = \is_array($data) ? $data : [];
        }

        return $this->data;
    }
}
