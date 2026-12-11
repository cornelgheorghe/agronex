<?php

namespace App\Funding;

use App\News\NewsHttp;
use App\News\NewsItem;

/**
 * oportunitati-ue.gov.ro, the government portal of funding opportunities (MIPE).
 *
 * Its public WordPress API lists programmes and calls with their taxonomy
 * (domain, beneficiaries); the details the portal shows on each page (dates,
 * budget, guide, managing authority) are read from that page, whose fields
 * are labelled ("Data închiderii:", "Buget UE:"...).
 */
class FundingPortal
{
    private const HOST = 'oportunitati-ue.gov.ro';
    private const API = 'https://oportunitati-ue.gov.ro/wp-json/wp/v2/';

    /** Portal domains: Agricultură, Acvacultură și pescuit, Zootehnie, Apicol, Dezvoltare rurală. */
    private const AGRI_DOMAINS = [668, 393, 2686, 1827, 394];
    private const CORE_DOMAINS = [668, 393, 2686, 1827];
    private const RURAL = 394;
    private const URBAN = 906;
    /**
     * Research, digitalisation, education, health, public administration,
     * cross-border cooperation, urban development: the EU research calls carry
     * "Agricultură" among a dozen domains and would bury the farming calls.
     */
    private const EXCLUDED_CALL_DOMAINS = [14, 15, 16, 17, 689, 670, 906];

    private const MONTHS = [
        'ianuarie' => 1, 'februarie' => 2, 'martie' => 3, 'aprilie' => 4, 'mai' => 5, 'iunie' => 6,
        'iulie' => 7, 'august' => 8, 'septembrie' => 9, 'octombrie' => 10, 'noiembrie' => 11, 'decembrie' => 12,
    ];

    public function __construct(private NewsHttp $http)
    {
    }

    /** @return list<array{id: int, url: string, title: string, modified: string}> */
    public function calls(): array
    {
        $calls = [];
        for ($page = 1; $page <= 5; ++$page) {
            // Rural development alone (394) brings regional calls for town halls: calls use the farming domains only.
            $batch = $this->api('apel', [
                'domeniu' => implode(',', self::CORE_DOMAINS),
                'domeniu_exclude' => implode(',', self::EXCLUDED_CALL_DOMAINS),
                'per_page' => 100,
                'page' => $page,
                'orderby' => 'date',
                'order' => 'desc',
                '_fields' => 'id,link,title,modified_gmt',
            ]);
            foreach ($batch as $row) {
                // Calls run directly by the European Commission (AGRIP...) link to its own
                // portal and carry no details here: entry() leaves them out.
                if (($entry = $this->entry($row)) !== null) {
                    $calls[] = $entry;
                }
            }
            if (\count($batch) < 100) {
                break;
            }
        }

        return $calls;
    }

    /** @return list<array{id: int, url: string, title: string, modified: string, active: ?bool}> */
    public function programs(): array
    {
        $programs = [];
        foreach ($this->api('program', [
            'domeniu' => implode(',', self::AGRI_DOMAINS),
            'per_page' => 100,
            '_fields' => 'id,link,title,modified_gmt,domeniu,status_program',
        ]) as $row) {
            $domains = array_map('intval', (array) ($row['domeniu'] ?? []));
            $farming = \count($domains) <= 3 && (
                array_intersect($domains, self::CORE_DOMAINS) !== []
                || (\in_array(self::RURAL, $domains, true) && !\in_array(self::URBAN, $domains, true))
            );
            if ($farming && ($entry = $this->entry($row)) !== null) {
                // 485 = "În derulare", 486 = "Inactiv"; many programmes leave it empty.
                $status = array_map('intval', (array) ($row['status_program'] ?? []));
                $entry['active'] = \in_array(485, $status, true) ? true : (\in_array(486, $status, true) ? false : null);
                $programs[] = $entry;
            }
        }

        return $programs;
    }

    /**
     * @return array{program: ?string, program_url: ?string, beneficiaries: ?string, budget: ?string,
     *               call_type: ?string, opens_at: ?string, closes_at: ?string, guide_url: ?string}
     */
    public function callDetails(string $url): array
    {
        $fields = $this->labelledFields($this->page($url));
        $budget = null;
        foreach ($fields as $label => $field) {
            if (str_starts_with($label, 'buget') && $field['text'] !== '') {
                $budget = $field['text'].(str_contains($label, 'național') ? ' (buget național)' : '');
                break;
            }
        }

        return [
            'program' => $this->text($fields['programe pentru care se aplică apelul'] ?? null, 190),
            'program_url' => $this->firstLink($fields['programe pentru care se aplică apelul'] ?? null, self::HOST),
            'beneficiaries' => $this->text($fields['beneficiari eligibili'] ?? null, 500),
            'budget' => $budget !== null ? mb_substr($budget, 0, 100) : null,
            'call_type' => $this->text($fields['tip apel'] ?? null, 120),
            'opens_at' => self::date($fields['data deschiderii']['text'] ?? ''),
            'closes_at' => self::date($fields['data închiderii']['text'] ?? '', endOfDay: true),
            'guide_url' => $this->firstLink($fields['ghid'] ?? null),
        ];
    }

    /** @return array{summary: ?string, budget: ?string, institution: ?string, beneficiaries: ?string} */
    public function programDetails(string $url): array
    {
        $sections = $this->sections($this->page($url));
        $pick = static function (array $names) use ($sections): ?array {
            foreach ($names as $name) {
                if (isset($sections[$name]) && $sections[$name]['text'] !== '') {
                    return $sections[$name];
                }
            }

            return null;
        };

        return [
            'summary' => $this->text($pick(['despre program', 'obiectivul general al programului', 'descriere program']), 420),
            'budget' => $this->text($pick(['buget total', 'buget']), 300),
            'institution' => $this->text($pick(['autoritatea de management', 'instituția finanțatoare', 'instituția coordonatoare']), 300),
            'beneficiaries' => $this->text($pick(['tip beneficiar']), 500),
        ];
    }

    /** "16 noiembrie 2026 16:00" → "2026-11-16 16:00:00"; a bare date or 00:00 closing time means the whole day. */
    public static function date(string $text, bool $endOfDay = false): ?string
    {
        if (!preg_match('/(\d{1,2})\s+([a-zăâîșț]+)\s+(\d{4})(?:\s+(\d{1,2}):(\d{2}))?/u', mb_strtolower(trim($text)), $m)
            || !isset(self::MONTHS[$m[2]]) || !checkdate(self::MONTHS[$m[2]], (int) $m[1], (int) $m[3])) {
            return null;
        }
        [$hour, $minute] = isset($m[4]) && $m[4] !== '' ? [(int) $m[4], (int) $m[5]] : [0, 0];
        if ($endOfDay && $hour === 0 && $minute === 0) {
            [$hour, $minute] = [23, 59];
        }

        return sprintf('%04d-%02d-%02d %02d:%02d:00', $m[3], self::MONTHS[$m[2]], $m[1], min($hour, 23), min($minute, 59));
    }

    /** @return list<array<string, mixed>> */
    private function api(string $type, array $query): array
    {
        $url = self::API.$type.'?'.http_build_query($query);
        $rows = json_decode(ltrim($this->http->get($url), "\xEF\xBB\xBF"), true, 32, JSON_THROW_ON_ERROR);
        if (!\is_array($rows) || !array_is_list($rows)) {
            throw new \RuntimeException(sprintf('Unexpected answer from %s.', $url));
        }

        return $rows;
    }

    /** @return array{id: int, url: string, title: string, modified: string}|null */
    private function entry(array $row): ?array
    {
        $url = NewsItem::safeUrl((string) ($row['link'] ?? ''), self::HOST);
        $title = NewsItem::clean((string) ($row['title']['rendered'] ?? ''));
        $modified = (string) ($row['modified_gmt'] ?? '');
        if ($url === null || $title === '' || !isset($row['id']) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/', $modified)) {
            return null;
        }

        return ['id' => (int) $row['id'], 'url' => $url, 'title' => mb_substr($title, 0, 400), 'modified' => str_replace('T', ' ', $modified)];
    }

    private function page(string $url): \DOMXPath
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$this->http->get($url), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($dom);
    }

    /**
     * "<p class="label"><strong>Label:</strong></p><p>value</p>" pairs.
     *
     * @return array<string, array{text: string, links: list<string>}>
     */
    private function labelledFields(\DOMXPath $xpath): array
    {
        $fields = [];
        foreach ($xpath->query('//div[contains(@class,"programs-content")]//p[contains(@class,"label")]') as $label) {
            $key = mb_strtolower(rtrim(trim(preg_replace('/\s+/u', ' ', $label->textContent) ?? ''), ':'));
            $value = $label->nextSibling;
            while ($value !== null && $value->nodeType !== XML_ELEMENT_NODE) {
                $value = $value->nextSibling;
            }
            if ($key === '' || $value === null || isset($fields[$key])) {
                continue;
            }
            $fields[$key] = ['text' => $this->nodeText($value), 'links' => $this->links($xpath, $value)];
        }

        return $fields;
    }

    /**
     * "<div class="programs-content--item"><h3>Title</h3>…</div>" blocks.
     *
     * @return array<string, array{text: string, links: list<string>}>
     */
    private function sections(\DOMXPath $xpath): array
    {
        $sections = [];
        foreach ($xpath->query('//div[contains(@class,"programs-content--item")][h3]') as $item) {
            $heading = $xpath->query('h3', $item)->item(0);
            $key = mb_strtolower(rtrim(trim(preg_replace('/\s+/u', ' ', $heading->textContent) ?? ''), ':'));
            $item->removeChild($heading);
            $sections[$key] ??= ['text' => $this->nodeText($item), 'links' => $this->links($xpath, $item)];
        }

        return $sections;
    }

    /** Text with list items and links separated by commas instead of run together. */
    private function nodeText(\DOMNode $node): string
    {
        $items = [];
        foreach ((new \DOMXPath($node->ownerDocument))->query('.//li | .//a', $node) as $item) {
            $items[] = NewsItem::clean($item->textContent);
        }
        $items = array_values(array_filter($items, static fn (string $t) => $t !== ''));
        $plain = NewsItem::clean($node->textContent);
        // A bare list of links or items (beneficiary types, documents): join them.
        if (\count($items) >= 2 && trim(str_replace($items, '', $plain), " ,;") === '') {
            return implode(', ', array_unique($items));
        }
        // Separator commas only: "a , b" → "a, b"; "31.046.202,25" keeps its decimal comma.
        $plain = preg_replace(['/\s+,/u', '/,(\s*,)+/u'], [',', ','], $plain) ?? $plain;

        return trim($plain, ', ');
    }

    /** @return list<string> */
    private function links(\DOMXPath $xpath, \DOMNode $node): array
    {
        $links = [];
        foreach ($xpath->query('.//a/@href', $node) as $href) {
            $links[] = trim($href->value);
        }

        return $links;
    }

    private function text(?array $field, int $max): ?string
    {
        $text = $field['text'] ?? '';
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1), " ,.;:").'…';
        }

        return $text;
    }

    /** First https link, optionally only on one host; portal search links (?_sft_) are not documents. */
    private function firstLink(?array $field, ?string $host = null): ?string
    {
        foreach ($field['links'] ?? [] as $link) {
            $parts = parse_url($link);
            if (($parts['scheme'] ?? '') !== 'https' || str_contains($link, '_sft_') || \strlen($link) > 700) {
                continue;
            }
            if ($host === null || strtolower($parts['host'] ?? '') === $host) {
                return $link;
            }
        }

        return null;
    }
}
