<?php

namespace Kematjaya\BackupBundle\Command;

use Kematjaya\BackupBundle\Manager\BackupManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'database:dump', description: 'Dump database to a backup file')]
class DumpCommand extends Command
{
    public function __construct(private readonly BackupManagerInterface $backupManager, ?string $name = null)
    {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this
            ->addOption('timeout', null, InputOption::VALUE_REQUIRED, 'Override dump process timeout in seconds')
            ->addOption('exclude-table', null, InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Exclude specific table(s) from dump')
            ->addOption('include-table', null, InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Include only specific table(s) in dump');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title("backup database");
        try {
            $options = [];
            if ($input->getOption('timeout') !== null) {
                $options['timeout'] = (int) $input->getOption('timeout');
            }
            if (!empty($input->getOption('exclude-table'))) {
                $options['exclude_tables'] = (array) $input->getOption('exclude-table');
            }
            if (!empty($input->getOption('include-table'))) {
                $options['include_tables'] = (array) $input->getOption('include-table');
            }

            $path = $this->backupManager->run($options);

            $io->success(
                sprintf("backup date %s : '%s'", date('d/m/Y H:i:s'), $path)
            );
        } catch (\Throwable $ex) {
            $io->error(
                sprintf('backup date %s : %s', date('d/m/Y H:i:s'), $ex->getMessage())
            );

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
