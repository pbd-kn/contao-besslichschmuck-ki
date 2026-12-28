<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Command;

use Pbdkn\ContaoBesslichschmuckKi\Service\SchmuckanalyseService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'besslich:ki:analyse', description: 'Analysiert ein einzelnes Schmuck-Inhaltselement')]
final class SchmuckanalyseCommand extends Command
{
    public function __construct(private readonly SchmuckanalyseService $analysis)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('contentId', InputArgument::REQUIRED, 'ID des Schmuck-Inhaltselements');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $contentId = filter_var($input->getArgument('contentId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($contentId === false) {
            $output->writeln('Ungültige Artikel-ID.');

            return self::INVALID;
        }

        try {
            $this->analysis->analyze($contentId);
        } catch (\RuntimeException $exception) {
            $output->writeln('Analyse fehlgeschlagen: '.$exception->getMessage());

            return self::FAILURE;
        }
        $output->writeln('Schmuckanalyse gespeichert.');

        return self::SUCCESS;
    }
}
