<?php

namespace App\Command;

use App\Repository\AuthEventRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The security log in the terminal: a summary and the latest events.
 *   php bin/console app:auth:audit                    last 7 days
 *   php bin/console app:auth:audit --days=1 --failed  failed attempts of the last day
 *   php bin/console app:auth:audit --email=x@y.ro     one account
 *   php bin/console app:auth:audit --ip=1.2.3.4       one address
 */
#[AsCommand(name: 'app:auth:audit', description: 'Show the security log: sign-ins, failed attempts and account changes')]
class AuthAuditCommand extends Command
{
    public function __construct(private AuthEventRepository $log)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'How many days back', '7')
            ->addOption('failed', null, InputOption::VALUE_NONE, 'Only failed sign-in attempts')
            ->addOption('event', null, InputOption::VALUE_REQUIRED, 'Only this event ('.implode(', ', array_keys(AuthEventRepository::EVENTS)).')')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Only this account')
            ->addOption('ip', null, InputOption::VALUE_REQUIRED, 'Only this IP address')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'At most this many events', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = max(1, min((int) $input->getOption('days'), AuthEventRepository::KEEP_DAYS));
        $since = new \DateTimeImmutable(sprintf('-%d days', $days));
        $event = $input->getOption('failed') ? 'login_failed' : $input->getOption('event');
        if ($event !== null && !isset(AuthEventRepository::EVENTS[$event])) {
            $io->error('Unknown event: '.$event);

            return Command::INVALID;
        }

        try {
            $summary = $this->log->summary($since);
            $rows = $this->log->recent($since, $event, $input->getOption('email'), $input->getOption('ip'), (int) $input->getOption('limit'));
        } catch (\Doctrine\DBAL\Exception $e) {
            $io->error('The security log cannot be read. Was infra/migrations/2026-12-12d_auth_events.sql run? '.$e->getMessage());

            return Command::FAILURE;
        }

        $io->title(sprintf('Security log, last %d %s', $days, $days === 1 ? 'day' : 'days'));
        $io->table(['Event', 'Count'], array_map(
            static fn (string $key, string $label): array => [$label, $summary['events'][$key] ?? 0],
            array_keys(AuthEventRepository::EVENTS),
            AuthEventRepository::EVENTS
        ));
        if ($summary['failing_ips'] !== []) {
            $io->section('Addresses with most failed attempts');
            $io->table(['IP', 'Failures', 'Accounts tried', 'Last'], array_map(
                static fn (array $r): array => [$r['ip'], $r['failures'], $r['accounts'], $r['last']],
                $summary['failing_ips']
            ));
        }

        $io->section('Latest events');
        if ($rows === []) {
            $io->text('None.');

            return Command::SUCCESS;
        }
        $io->table(['When', 'Event', 'Method', 'Account', 'IP', 'Device'], array_map(static fn (array $r): array => [
            $r['created_at'],
            $r['event'].($r['detail'] ? ' ('.$r['detail'].')' : ''),
            $r['method'] ?? '',
            $r['email'] ?? ($r['user_id'] ? '#'.$r['user_id'] : '-'),
            $r['ip'] ?? '',
            AuthEventRepository::device($r['user_agent']),
        ], $rows));

        return Command::SUCCESS;
    }
}
