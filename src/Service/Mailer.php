<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Sends the account emails (plain text, UTF-8) through PHP's mail(), which
 * the hosting provides, so no mailer package is needed. With
 * MAILER_TRANSPORT=log the messages go to var/log/mail.log instead, for
 * local development.
 */
class Mailer
{
    public function __construct(
        private Environment $twig,
        #[Autowire('%env(MAILER_FROM)%')] private string $from,
        #[Autowire('%env(MAILER_TRANSPORT)%')] private string $transport,
        #[Autowire('%kernel.logs_dir%')] private string $logsDir,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function send(string $to, string $subject, string $template, array $context = []): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to.$subject)) {
            throw new \InvalidArgumentException('Invalid email recipient or subject.');
        }
        $body = $this->twig->render($template, $context);

        if ($this->transport === 'log') {
            $entry = sprintf("=== %s\nTo: %s\nSubject: %s\n\n%s\n\n", date('c'), $to, $subject, $body);

            return file_put_contents($this->logsDir.'/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
        }

        $fromAddress = preg_match('/<([^>]+)>/', $this->from, $m) ? $m[1] : $this->from;
        $headers = [
            'From' => $this->from,
            'Reply-To' => $fromAddress,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
            'X-Mailer' => 'AgroNex',
        ];
        $sent = mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B'), chunk_split(base64_encode($body)), $headers, '-f'.$fromAddress);
        if (!$sent) {
            $this->logger?->error('Account email could not be sent', ['subject' => $subject]);
        }

        return $sent;
    }
}
