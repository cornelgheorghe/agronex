<?php

namespace App\Command;

use App\Funding\FundingSync;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Run from cron (hourly, with app:news:fetch): see docs/stiri.md. */
#[AsCommand(name: 'app:funding:fetch', description: 'Copy farming funding programmes and calls from oportunitati-ue.gov.ro')]
class FetchFundingCommand extends Command
{
    public function __construct(private FundingSync $sync)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->sync->run();

        foreach ($report['errors'] as $error) {
            $output->writeln('<error>funding: '.$error.'</error>');
        }
        $output->writeln(sprintf(
            'funding: %d programmes and %d calls updated, %d left for the next run',
            $report['programs'],
            $report['calls'],
            $report['pending']
        ), OutputInterface::VERBOSITY_VERBOSE);

        // Always 0: a source that does not answer is already reported above. A non-zero code makes Symfony's
        // console error listener call escapeshellarg(), which Hostico disables, and print a stack trace in the cron log.
        return Command::SUCCESS;
    }
}
