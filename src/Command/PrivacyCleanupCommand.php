<?php

namespace App\Command;

use App\Repository\AuthEventRepository;
use App\Repository\EmailTokenRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\PostRepository;
use App\Service\PhotoStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Deletes the personal data whose time is up, as the privacy policy promises:
 * email links and pending sign-ups after 7 days (they work for 48 hours at most),
 * failed sign-in attempts after a day, the security log after 90 days, ads expired and posts closed or
 * removed more than 6 months ago, and photo files no post uses any more. Run daily from cron: see docs/gdpr.md.
 */
#[AsCommand(name: 'app:privacy:cleanup', description: 'Delete expired email links, pending sign-ups, old sign-in attempts, old security log entries, old posts and unused photos')]
class PrivacyCleanupCommand extends Command
{
    public const TOKEN_DAYS = 7;
    public const POST_MONTHS = 6;

    public function __construct(private EmailTokenRepository $tokens, private LoginAttemptRepository $attempts, private AuthEventRepository $log, private PostRepository $posts, private PhotoStore $photos)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = new \DateTimeImmutable();
        $tokens = $this->tokens->purgeOlderThan($now->modify('-'.self::TOKEN_DAYS.' days'));
        $attempts = $this->attempts->purgeOlderThan($now->modify('-1 day'));
        $events = $this->log->purgeOlderThan($now->modify('-'.AuthEventRepository::KEEP_DAYS.' days'));
        try {
            $posts = $this->posts->purgeOlderThan($now->modify('-'.self::POST_MONTHS.' months'));
            $photos = $this->photos->deleteUnused($this->posts->allPhotoFiles());
        } catch (\Doctrine\DBAL\Exception) {
            $posts = $photos = 0; // posts tables not created yet (infra/migrations/2026-12-13_posts.sql)
        }

        $output->writeln(sprintf('privacy: %d email links, %d sign-in attempts, %d security log entries, %d posts and %d photo files deleted', $tokens, $attempts, $events, $posts, $photos), OutputInterface::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}
