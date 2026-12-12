<?php

namespace App\Service;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Emails sent after the answer has gone to the visitor (kernel.terminate; under PHP-FPM the
 * connection is already closed by then). Used where sending only in some cases would show in
 * the response time: "forgot password" emails only addresses that have an account, and an SMTP
 * send takes about a second, so sending it inline would tell who has an account.
 */
final class DeferredMail implements EventSubscriberInterface
{
    /** @var list<array{string, string, string, array<string, mixed>}> */
    private array $queue = [];

    public function __construct(private Mailer $mailer)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'flush'];
    }

    /** @param array<string, mixed> $context */
    public function queue(string $to, string $subject, string $template, array $context = []): void
    {
        $this->queue[] = [$to, $subject, $template, $context];
    }

    public function flush(): void
    {
        $jobs = $this->queue;
        $this->queue = [];
        foreach ($jobs as [$to, $subject, $template, $context]) {
            $this->mailer->send($to, $subject, $template, $context);
        }
    }
}
