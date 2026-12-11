<?php

namespace App\Command;

use App\Repository\EmailTokenRepository;
use App\Repository\LoginAttemptRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Deletes the personal data whose time is up, as the privacy policy promises:
 * email links and pending sign-ups after 7 days (they work for 48 hours at most),
 * failed sign-in attempts after a day. Run daily from cron: see docs/gdpr.md.
 */
#[AsCommand(name: 'app:privacy:cleanup', description: 'Delete expired email links, pending sign-ups and old sign-in attempts')]
class PrivacyCleanupCommand extends Command
{
    public const TOKEN_DAYS = 7;

    public function __construct(private EmailTokenRepository $tokens, private LoginAttemptRepository $attempts)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = new \DateTimeImmutable();
        $tokens = $this->tokens->purgeOlderThan($now->modify('-'.self::TOKEN_DAYS.' days'));
        $attempts = $this->attempts->purgeOlderThan($now->modify('-1 day'));

        $output->writeln(sprintf('privacy: %d email links and %d sign-in attempts deleted', $tokens, $attempts), OutputInterface::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}
