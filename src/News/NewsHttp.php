<?php

namespace App\News;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Polite, bounded HTTP for the news sources. */
class NewsHttp
{
    public const TIMEZONE = 'Europe/Bucharest';
    private const MAX_BYTES = 4_000_000;

    public function __construct(
        private HttpClientInterface $http,
        #[Autowire('%kernel.project_dir%/config/certs/news-ca.pem')] private string $extraCaFile,
    ) {
    }

    /**
     * @param bool $extraCa trust config/certs/news-ca.pem instead of the system
     *                      store: for sites that send an incomplete certificate chain
     */
    public function get(string $url, bool $extraCa = false): string
    {
        $options = [
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (compatible; AgroNexBot/1.0; +https://agronex.ro)',
                'Accept-Language' => 'ro-RO,ro;q=0.9',
            ],
            'timeout' => 20,
            'max_duration' => 40,
            'max_redirects' => 3,
        ];
        if ($extraCa) {
            $options['cafile'] = $this->extraCaFile;
        }

        $response = $this->http->request('GET', $url, $options);
        $length = (int) ($response->getHeaders()['content-length'][0] ?? 0);
        if ($length > self::MAX_BYTES) {
            throw new \RuntimeException(sprintf('%s is too large (%d bytes).', $url, $length));
        }
        $body = $response->getContent();
        if (\strlen($body) > self::MAX_BYTES) {
            throw new \RuntimeException(sprintf('%s is too large.', $url));
        }

        return $body;
    }

    /** Parses XML without network access or entity expansion. */
    public static function xml(string $body, string $url): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string(ltrim($body, "\xEF\xBB\xBF \t\r\n"), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($xml === false) {
            throw new \RuntimeException(sprintf('%s is not valid XML.', $url));
        }

        return $xml;
    }

    public static function date(string $value): ?\DateTimeImmutable
    {
        if (trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable(trim($value)))->setTimezone(new \DateTimeZone(self::TIMEZONE));
        } catch (\Exception) {
            return null;
        }
    }
}
