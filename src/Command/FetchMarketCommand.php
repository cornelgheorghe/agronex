<?php

namespace App\Command;

use App\Market\MarketData;
use App\Market\MarketFetcher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Hourly (cron): cereal prices, the euro rate and the regional weather, saved to var/data/market.json. */
#[AsCommand(name: 'app:market:fetch', description: 'Fetch cereal prices, the ECB euro rate and the regional weather')]
class FetchMarketCommand extends Command
{
    public function __construct(private MarketFetcher $fetcher, private MarketData $data)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = 0;
        foreach (['prices' => fn () => $this->fetcher->prices(), 'rate' => fn () => $this->fetcher->rate(), 'weather' => fn () => $this->fetcher->weather()] as $part => $read) {
            try {
                $value = $read();
                if ($value === []) {
                    throw new \RuntimeException('no data');
                }
                $this->data->save([$part => $value]);
                $output->writeln(sprintf('%s: saved', $part), OutputInterface::VERBOSITY_VERBOSE);
            } catch (\Throwable $e) {
                ++$failed;
                $output->writeln(sprintf('<error>%s: %s</error>', $part, $e->getMessage()));
            }
        }

        return $failed === 3 ? Command::FAILURE : Command::SUCCESS;
    }
}
