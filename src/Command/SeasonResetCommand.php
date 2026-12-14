<?php

namespace App\Command;

use App\Service\SeasonResetService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:season:reset',
    description: 'Delete all registrations except the configured ones, including all contestants, officials, invoices and queued emails, and reset the ID counters.',
)]
class SeasonResetCommand
{
    public function __construct(private readonly SeasonResetService $seasonResetService)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Only show what would be deleted')]
        bool $dryRun = false,
        #[Option(description: 'Do not ask for confirmation')]
        bool $force = false,
    ): int {
        $io->title('Season reset');
        $io->text('Registrations that are kept:');
        $io->listing($this->seasonResetService->getKeepEmails());

        $missing = $this->seasonResetService->getMissingKeepEmails();
        if ($missing !== []) {
            $io->error('These registrations to keep do not exist: ' . implode(', ', $missing));

            return Command::FAILURE;
        }

        $preview = $this->seasonResetService->preview();
        $io->table(
            ['Table', 'Rows to delete'],
            array_map(null, array_keys($preview), array_values($preview)),
        );

        if ($dryRun) {
            $io->note('Dry run, nothing was deleted.');

            return Command::SUCCESS;
        }

        if (!$force) {
            $io->warning('This cannot be undone. Make a database backup first (e.g. mysqldump).');
            if (!$io->confirm('Delete these rows and reset the ID counters?', false)) {
                $io->note('Aborted, nothing was deleted.');

                return Command::FAILURE;
            }
        }

        $nextIds = $this->seasonResetService->reset();

        $io->table(
            ['Table', 'Next ID'],
            array_map(null, array_keys($nextIds), array_values($nextIds)),
        );
        $io->success('Season reset done.');

        return Command::SUCCESS;
    }
}
