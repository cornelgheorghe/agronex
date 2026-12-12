<?php

namespace App\Command;

use App\Events\PortalCalendar;
use App\Repository\EventRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/** Run from cron (hourly, with app:news:fetch and app:funding:fetch): see docs/stiri.md. */
#[AsCommand(name: 'app:events:fetch', description: 'Copy the farming events of the oportunitati-ue.gov.ro calendar')]
class FetchEventsCommand extends Command
{
    public function __construct(private PortalCalendar $calendar, private EventRepository $events)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $found = $this->calendar->farmingEvents();
        } catch (HttpException|\JsonException|\RuntimeException $e) {
            $output->writeln('<error>events: calendar: '.$e->getMessage().'</error>');

            // Always 0: a source that does not answer is already reported above. A non-zero code makes Symfony's
            // console error listener call escapeshellarg(), which Hostico disables, and print a stack trace in the cron log.
            return Command::SUCCESS;
        }

        foreach ($found as $event) {
            $this->events->save($event);
        }
        $removed = $this->events->removeOthers(array_map(static fn (array $e) => $e['id'], $found));

        $output->writeln(sprintf('events: %d farming events saved, %d removed', \count($found), $removed), OutputInterface::VERBOSITY_VERBOSE);

        return Command::SUCCESS;
    }
}
