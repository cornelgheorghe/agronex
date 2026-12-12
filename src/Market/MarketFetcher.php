<?php

namespace App\Market;

use App\News\NewsHttp;

/**
 * Reads the market and weather data shown on the home page and on /piata:
 * - weekly cereal and oilseed prices that Romania reports to the European
 *   Commission (agri-food data portal, public API);
 * - the euro exchange rate of the European Central Bank;
 * - the 7-day forecast and soil moisture for five farming regions (Open-Meteo, CC BY 4.0).
 */
class MarketFetcher
{
    private const CEREALS = 'https://ec.europa.eu/agrifood/api/cereal/prices?memberStateCodes=RO&beginDate=';
    private const OILSEEDS = 'https://ec.europa.eu/agrifood/api/oilseeds/prices?memberStateCodes=RO&beginDate=';
    private const ECB = 'https://data-api.ecb.europa.eu/service/data/EXR/D.RON.EUR.SP00.A?lastNObservations=1&format=csvdata';
    private const METEO = 'https://api.open-meteo.com/v1/forecast';

    /**
     * Price series shown, in this order: key => [API, product, market, label, note].
     * "Constanta" is the FOB price in the port; "National Average" and the
     * regions are prices on departure from the silo.
     */
    public const SERIES = [
        'wheat' => ['cereal', 'Milling wheat', 'Constanta', 'Grâu panificație', 'Port Constanța, FOB'],
        'maize' => ['cereal', 'Feed maize', 'Constanta', 'Porumb boabe', 'Port Constanța, FOB'],
        'sunflower' => ['oilseeds', 'Sunflower seed', 'National Average', 'Floarea-soarelui', 'Medie națională, plecare siloz'],
        'rapeseed' => ['oilseeds', 'Rapeseed', 'National Average', 'Rapiță', 'Medie națională, plecare siloz'],
        'barley' => ['cereal', 'Feed barley', 'Constanta', 'Orz furajer', 'Port Constanța, FOB'],
        'feed_wheat' => ['cereal', 'Feed wheat', 'Banat', 'Grâu furajer', 'Banat, plecare siloz'],
        'wheat_muntenia' => ['cereal', 'Milling wheat', 'Muntenia', 'Grâu panificație', 'Muntenia, plecare siloz'],
        'wheat_banat' => ['cereal', 'Milling wheat', 'Banat', 'Grâu panificație', 'Banat, plecare siloz'],
        'wheat_oltenia' => ['cereal', 'Milling wheat', 'Oltenia', 'Grâu panificație', 'Oltenia, plecare siloz'],
        'maize_muntenia' => ['cereal', 'Feed maize', 'Muntenia', 'Porumb boabe', 'Muntenia, plecare siloz'],
        'maize_banat' => ['cereal', 'Feed maize', 'Banat', 'Porumb boabe', 'Banat, plecare siloz'],
        'soya' => ['oilseeds', 'Soya beans', 'National Average', 'Soia', 'Medie națională, plecare siloz'],
    ];

    /** Weather points: key => [title, option label, place, latitude, longitude]. */
    public const REGIONS = [
        'muntenia' => ['Regiunea Muntenia (Bărăgan)', 'Muntenia (Călărași / Ialomița)', 'Slobozia', 44.56, 27.36],
        'moldova' => ['Regiunea Moldova', 'Moldova (Iași / Vaslui)', 'Iași', 47.16, 27.59],
        'transilvania' => ['Regiunea Transilvania', 'Transilvania (Cluj / Mureș)', 'Luduș', 46.48, 24.10],
        'banat' => ['Regiunea Banat & Crișana', 'Banat & Crișana (Timiș / Arad)', 'Timișoara', 45.75, 21.23],
        'dobrogea' => ['Regiunea Dobrogea', 'Dobrogea (Constanța / Tulcea)', 'Medgidia', 44.25, 28.27],
    ];

    public function __construct(private NewsHttp $http)
    {
    }

    /** @return list<array<string, mixed>> one entry per series that has prices */
    public function prices(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone(NewsHttp::TIMEZONE));
        $since = $now->modify('-70 days')->format('d/m/Y');
        // One source failing still leaves the other's prices.
        $rows = [];
        $error = null;
        foreach (['cereal' => self::CEREALS, 'oilseeds' => self::OILSEEDS] as $api => $url) {
            try {
                $rows[$api] = $this->json($url.$since);
            } catch (\Throwable $e) {
                $rows[$api] = [];
                $error = $e;
            }
        }
        if ($rows['cereal'] === [] && $rows['oilseeds'] === [] && $error !== null) {
            throw $error;
        }

        $series = [];
        foreach (self::SERIES as $key => [$api, $product, $market, $label, $note]) {
            $points = [];
            foreach ($rows[$api] as $row) {
                if (!\is_array($row)) {
                    continue;
                }
                $name = $row['productName'] ?? $row['product'] ?? null;
                $place = $row['marketName'] ?? $row['market'] ?? null;
                $date = \DateTimeImmutable::createFromFormat('!d/m/Y', (string) ($row['beginDate'] ?? ''));
                $price = self::euro((string) ($row['price'] ?? ''));
                if ($name !== $product || $place !== $market || $date === false || $price === null) {
                    continue;
                }
                $points[$date->format('Y-m-d')] = $price;
            }
            if ($points === []) {
                continue;
            }
            ksort($points);
            $dates = array_keys($points);
            $last = end($dates);
            $previous = \count($dates) > 1 ? $dates[\count($dates) - 2] : null;
            $series[] = [
                'key' => $key,
                'label' => $label,
                'note' => $note,
                'week' => $last,
                'eur' => $points[$last],
                'previous_week' => $previous,
                'previous_eur' => $previous === null ? null : $points[$previous],
            ];
        }

        return $series;
    }

    /** @return array{value: float, date: string} RON for one euro */
    public function rate(): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $this->http->get(self::ECB)))));
        if (\count($lines) < 2) {
            throw new \RuntimeException('ECB: no exchange rate.');
        }
        $head = str_getcsv($lines[0], ',', '"', '');
        $row = array_combine($head, array_pad(str_getcsv($lines[1], ',', '"', ''), \count($head), ''));
        $value = (float) ($row['OBS_VALUE'] ?? 0);
        if ($value < 3 || $value > 10 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($row['TIME_PERIOD'] ?? ''))) {
            throw new \RuntimeException('ECB: unexpected exchange rate.');
        }

        return ['value' => $value, 'date' => (string) $row['TIME_PERIOD']];
    }

    /** @return array<string, array<string, mixed>> region key => current weather and the next 7 days */
    public function weather(): array
    {
        $query = http_build_query([
            'latitude' => implode(',', array_column(self::REGIONS, 3)),
            'longitude' => implode(',', array_column(self::REGIONS, 4)),
            'current' => 'temperature_2m,weather_code,wind_speed_10m',
            'hourly' => 'soil_moisture_3_to_9cm',
            'daily' => 'precipitation_sum,temperature_2m_min,temperature_2m_max,wind_speed_10m_max',
            'forecast_days' => 7,
            'timezone' => NewsHttp::TIMEZONE,
        ]);
        $data = $this->json(self::METEO.'?'.$query);
        $keys = array_keys(self::REGIONS);
        if (\count($data) !== \count($keys)) {
            throw new \RuntimeException('Open-Meteo: unexpected answer.');
        }

        $regions = [];
        foreach ($keys as $i => $key) {
            $point = $data[$i];
            $current = $point['current'] ?? null;
            $daily = $point['daily'] ?? null;
            if (!\is_array($current) || !\is_array($daily) || !isset($current['temperature_2m'], $current['time'])) {
                throw new \RuntimeException('Open-Meteo: missing values for '.$key.'.');
            }
            $hour = substr((string) $current['time'], 0, 13).':00';
            $soilIndex = array_search($hour, (array) ($point['hourly']['time'] ?? []), true);
            $soil = $soilIndex === false ? null : ($point['hourly']['soil_moisture_3_to_9cm'][$soilIndex] ?? null);
            $numbers = static fn (string $field) => array_values(array_filter((array) ($daily[$field] ?? []), 'is_numeric'));
            $rain = $numbers('precipitation_sum');
            $mins = $numbers('temperature_2m_min');
            $maxs = $numbers('temperature_2m_max');
            $winds = $numbers('wind_speed_10m_max');
            $regions[$key] = [
                'time' => (string) $current['time'],
                'temp' => (float) $current['temperature_2m'],
                'code' => (int) ($current['weather_code'] ?? 0),
                'wind' => (float) ($current['wind_speed_10m'] ?? 0),
                'soil' => $soil === null ? null : (float) $soil,
                'rain7' => $rain === [] ? null : round(array_sum($rain), 1),
                'min7' => $mins === [] ? null : (float) min($mins),
                'max7' => $maxs === [] ? null : (float) max($maxs),
                'wind7' => $winds === [] ? null : (float) max($winds),
            ];
        }

        return $regions;
    }

    /** "€246,29" or "€511.28" => 246.29 */
    public static function euro(string $text): ?float
    {
        $number = preg_replace('/[^\d.,]/', '', $text) ?? '';
        if ($number === '') {
            return null;
        }
        if (str_contains($number, ',')) {
            $number = str_replace(['.', ','], ['', '.'], $number);
        }
        $value = (float) $number;

        return $value > 0 ? $value : null;
    }

    /** @return list<mixed> */
    private function json(string $url): array
    {
        $data = json_decode($this->http->get($url), true);
        if (!\is_array($data) || !array_is_list($data)) {
            throw new \RuntimeException(sprintf('%s: unexpected answer.', parse_url($url, PHP_URL_HOST)));
        }

        return $data;
    }
}
