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
            $seen = $this->importer->seen;
            $output->writeln(sprintf('Comunicate din ultimele %d zile verificate, fără articol: %d (din care %d au deja articol sub alt link, cu același titlu).', (int) $input->getOption('days'), $seen['found'], $seen['same_title']));
            $output->writeln(sprintf('%d articole create.', $created));
            foreach ($this->importer->errors as $error) {
                $output->writeln('Nu s-a putut crea: '.$error);
            }
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            $output->writeln('<error>Tabelele articolelor lipsesc: rulează infra/migrations/2026-12-15_articles.sql.</error>');
        } catch (\Throwable $e) {
            // Shown here: an error left to the console would be hidden behind "escapeshellarg" (disabled on Hostico).
            $output->writeln(sprintf('<error>Eroare: %s</error>', $e->getMessage()));
            $output->writeln(sprintf('%s, %s:%d', $e::class, $e->getFile(), $e->getLine()));
        }

        // Always 0, as app:news:fetch: Hostico disables escapeshellarg(), used on errors by the console.
        return Command::SUCCESS;
    }
}
