<?php

namespace App\Command;

use App\Articles\ArticleImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Articles for the releases saved before articles existed. app:news:fetch already does a few
 * per run; this does many at once, after the migration (docs/articole.md).
 */
#[AsCommand(name: 'app:articles:import', description: 'Create the articles of the saved official releases that have none yet')]
class ImportArticlesCommand extends Command
{
    public function __construct(private ArticleImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'How many source pages to read at most', '60')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Only releases from the last N days', '120');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $created = $this->importer->backfill(max(1, (int) $input->getOption('limit')), max(1, (int) $input->getOption('days')));
            $output->writeln(sprintf('%d articole create.', $created));
        } catch (\Doctrine\DBAL\Exception $e) {
            $output->writeln('<error>Tabelele articolelor lipsesc: rulează infra/migrations/2026-12-15_articles.sql.</error>');
        }

        // Always 0, as app:news:fetch: Hostico disables escapeshellarg(), used on errors by the console.
        return Command::SUCCESS;
    }
}
