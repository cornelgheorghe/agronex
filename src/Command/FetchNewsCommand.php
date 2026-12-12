<?php

namespace App\Command;

use App\News\NewsFetcher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Run from cron (hourly): see docs/stiri.md. */
#[AsCommand(name: 'app:news:fetch', description: 'Fetch the latest funding and APIA news from the official sources')]
class FetchNewsCommand extends Command
{
    public function __construct(private NewsFetcher $fetcher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('source', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only these sources (apia, madr, mipe)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->fetcher->run($input->getOption('source'));

        foreach ($report as $key => $result) {
            if ($result['error'] !== null) {
                $output->writeln(sprintf('<error>%s: %s</error>', $key, $result['error']));
            } else {
                $output->writeln(sprintf('%s: %d new', $key, $result['new']), OutputInterface::VERBOSITY_VERBOSE);
            }
        }

        // Always 0: a source that does not answer is already reported above. A non-zero code makes Symfony's
        // console error listener call escapeshellarg(), which Hostico disables, and print a stack trace in the cron log.
        return Command::SUCCESS;
    }
}
