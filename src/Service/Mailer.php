<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Sends the account emails (plain text, UTF-8) without a mailer package.
 *
 * Transports, chosen by MAILER_TRANSPORT:
 *  - "smtp": through the mailbox in MAILER_HOST/PORT/USER/PASSWORD (the
 *    hosting disables PHP mail(), so this is the one used in production);
 *  - "mail": PHP mail();
 *  - "log":  written to var/log/mail.log, for local development.
 *
 * send() never throws: a failure is logged and reported as false, so a mail
 * problem never turns a page into a 500 error.
 */
class Mailer
{
    private const TIMEOUT = 15;

    public function __construct(
        private Environment $twig,
        #[Autowire('%env(MAILER_FROM)%')] private string $from,
        #[Autowire('%env(MAILER_TRANSPORT)%')] private string $transport,
        #[Autowire('%env(MAILER_HOST)%')] private string $host,
        #[Autowire('%env(MAILER_PORT)%')] private string $port,
        #[Autowire('%env(MAILER_USER)%')] private string $user,
        #[Autowire('%env(MAILER_PASSWORD)%')] private string $password,
        #[Autowire('%kernel.logs_dir%')] private string $logsDir,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function send(string $to, string $subject, string $template, array $context = []): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to.$subject)) {
            $this->logger?->error('Account email refused: invalid recipient or subject.');

            return false;
        }

        try {
            $body = $this->twig->render($template, $context);

            switch ($this->transport) {
                case 'log':
                    $entry = sprintf("=== %s\nTo: %s\nSubject: %s\n\n%s\n\n", date('c'), $to, $subject, $body);

                    return file_put_contents($this->logsDir.'/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
                case 'mail':
                    return $this->sendWithMail($to, $subject, $body);
                case 'smtp':
                    $this->sendWithSmtp($to, $subject, $body);

                    return true;
                default:
                    throw new \RuntimeException(sprintf('Unknown MAILER_TRANSPORT "%s".', $this->transport));
            }
        } catch (\Throwable $e) {
            $this->logger?->error('Account email could not be sent: {reason}', [
                'reason' => $e->getMessage(),
                'subject' => $subject,
                'transport' => $this->transport,
            ]);

            return false;
        }
    }

    private function sendWithMail(string $to, string $subject, string $body): bool
    {
        if (!\function_exists('mail')) {
            throw new \RuntimeException('PHP mail() is disabled on this server: set MAILER_TRANSPORT=smtp.');
        }
        $headers = [
            'From' => $this->from,
            'Reply-To' => $this->fromAddress(),
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
            'X-Mailer' => 'AgroNex',
        ];

        return mail($to, $this->encodedSubject($subject), chunk_split(base64_encode($body)), $headers, '-f'.$this->fromAddress());
    }

    private function sendWithSmtp(string $to, string $subject, string $body): void
    {
        if ($this->host === '' || $this->user === '' || $this->password === '') {
            throw new \RuntimeException('SMTP is not configured: set MAILER_HOST, MAILER_USER and MAILER_PASSWORD.');
        }
        $port = (int) ($this->port !== '' ? $this->port : 465);
        $local = \in_array(strtolower($this->host), ['localhost', '127.0.0.1', '::1'], true);
        $implicitTls = $port === 465;

        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $this->host,
        ]]);
        $address = ($implicitTls ? 'ssl://' : 'tcp://').$this->host.':'.$port;
        $socket = @stream_socket_client($address, $errno, $error, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new \RuntimeException(sprintf('Cannot connect to %s: %s (%d)', $address, $error, $errno));
        }
        stream_set_timeout($socket, self::TIMEOUT);

        try {
            $helo = substr(strrchr($this->fromAddress(), '@') ?: '@localhost', 1);
            $this->expect($socket, 220);
            $features = $this->command($socket, 'EHLO '.$helo, 250);

            if (!$implicitTls) {
                if (preg_match('/^250[ -]STARTTLS\b/mi', $features)) {
                    if ($local) {
                        // The certificate names the public host, not 127.0.0.1;
                        // the connection never leaves this machine anyway.
                        stream_context_set_option($socket, 'ssl', 'verify_peer', false);
                        stream_context_set_option($socket, 'ssl', 'verify_peer_name', false);
                    }
                    $this->command($socket, 'STARTTLS', 220);
                    if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                        throw new \RuntimeException('STARTTLS negotiation failed.');
                    }
                    $features = $this->command($socket, 'EHLO '.$helo, 250);
                } elseif (!$local) {
                    // Credentials never cross the network in clear text.
                    throw new \RuntimeException('The SMTP server does not offer STARTTLS; use port 465.');
                }
            }

            if (preg_match('/^250[ -]AUTH\b/mi', $features)) {
                $this->command($socket, 'AUTH PLAIN '.base64_encode("\0".$this->user."\0".$this->password), 235, 'AUTH PLAIN ***');
            } elseif (!$local) {
                throw new \RuntimeException('The SMTP server does not offer AUTH.');
            }
            $this->command($socket, 'MAIL FROM:<'.$this->fromAddress().'>', 250);
            $this->command($socket, 'RCPT TO:<'.$to.'>', [250, 251]);
            $this->command($socket, 'DATA', 354);
            $this->write($socket, $this->message($to, $subject, $body)."\r\n.\r\n");
            $this->expect($socket, 250);
            $this->write($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
    }

    /** The whole message; base64 lines never start with a dot, so no dot-stuffing is needed. */
    private function message(string $to, string $subject, string $body): string
    {
        $domain = substr(strrchr($this->fromAddress(), '@') ?: '@agronex.ro', 1);
        $headers = [
            'Date: '.date(DATE_RFC2822),
            'From: '.$this->encodedFrom(),
            'To: <'.$to.'>',
            'Subject: '.$this->encodedSubject($subject),
            'Message-ID: <'.bin2hex(random_bytes(16)).'@'.$domain.'>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: AgroNex',
        ];

        return implode("\r\n", $headers)."\r\n\r\n".rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
    }

    /**
     * @param resource      $socket
     * @param int|list<int> $expected
     */
    private function command($socket, string $line, int|array $expected, ?string $logAs = null): string
    {
        $this->write($socket, $line."\r\n");

        return $this->expect($socket, $expected, $logAs ?? $line);
    }

    /**
     * Reads one (possibly multi-line) reply and checks its code.
     *
     * @param resource      $socket
     * @param int|list<int> $expected
     */
    private function expect($socket, int|array $expected, string $after = 'connect'): string
    {
        $reply = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reply .= $line;
            if (\strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!\in_array($code, (array) $expected, true)) {
            throw new \RuntimeException(sprintf('SMTP: unexpected reply to "%s": %s', $after, trim($reply) ?: 'no answer (timeout)'));
        }

        return $reply;
    }

    /** @param resource $socket */
    private function write($socket, string $data): void
    {
        if (fwrite($socket, $data) === false) {
            throw new \RuntimeException('SMTP: write failed.');
        }
    }

    private function fromAddress(): string
    {
        return preg_match('/<([^>]+)>/', $this->from, $m) ? $m[1] : trim($this->from);
    }

    private function encodedFrom(): string
    {
        if (!preg_match('/^\s*(.*?)\s*<([^>]+)>\s*$/', $this->from, $m) || $m[1] === '') {
            return '<'.$this->fromAddress().'>';
        }

        return $this->encodedSubject(trim($m[1], '"')).' <'.$m[2].'>';
    }

    private function encodedSubject(string $text): string
    {
        return preg_match('/[^\x20-\x7E]/', $text) ? mb_encode_mimeheader($text, 'UTF-8', 'B', "\r\n") : $text;
    }
}
