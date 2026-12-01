<?php

namespace Kematjaya\BackupBundle\Manager;

use Kematjaya\BackupBundle\Builder\FactoryBuilderInterface;
use Kematjaya\BackupBundle\Connection\ConnectionInterface;
use Kematjaya\BackupBundle\Event\AfterDumpEvent;
use Kematjaya\BackupBundle\Event\BackupEvents;
use Kematjaya\BackupBundle\Event\BeforeDumpEvent;
use Kematjaya\BackupBundle\Event\DumpFailedEvent;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;

class BackupManager implements BackupManagerInterface
{
    private readonly array $configs;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly FactoryBuilderInterface $factoryBuilder,
        ParameterBagInterface $bag,
        ?LoggerInterface $logger = null,
    ) {
        $configs = $bag->has('backup') ? $bag->get('backup') : null;
        if (!is_array($configs)) {
            throw new \InvalidArgumentException('Missing "backup" configuration. Add a "backup" section to your Symfony config.');
        }
        foreach (["name", "location"] as $requiredKey) {
            if (!isset($configs[$requiredKey]) || !is_string($configs[$requiredKey]) || $configs[$requiredKey] === '') {
                throw new \InvalidArgumentException(sprintf('Invalid or missing "backup.%s" configuration value.', $requiredKey));
            }
        }
        $this->configs = $configs;
        $this->logger = $logger ?? new NullLogger();
    }


    public function run(?array $runtimeOptions = null): string
    {
        $start = microtime(true);
        $configs = $this->configs;
        if (!empty($runtimeOptions)) {
            $configs = array_merge($configs, array_filter($runtimeOptions, fn($v): bool => $v !== null && $v !== []));
        }

        $fileName = sprintf(
            $this->prepareDir() . DIRECTORY_SEPARATOR . '%s.sql',
            date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 4)
        );

        $dumper = $this->factoryBuilder->getFactory($configs["name"])->create();
        if (strtolower($configs['name']) === 'sqlite') {
            $dumper->setDbName($this->connection->getDbName());
        } else {
            $dumper->setHost($this->connection->getHost())
                    ->setDbName($this->connection->getDbName())
                    ->setPort($this->connection->getPort())
                    ->setUserName($this->connection->getUsername())
                    ->setPassword($this->connection->getPassword() ?? '');
        }

        if (!empty($configs['dump_binary_path']) && method_exists($dumper, 'setDumpBinaryPath')) {
            $dumper->setDumpBinaryPath((string) $configs['dump_binary_path']);
        }
        if (isset($configs['timeout']) && method_exists($dumper, 'setTimeout')) {
            $dumper->setTimeout((int) $configs['timeout']);
        }
        if (!empty($configs['include_tables']) && method_exists($dumper, 'includeTables')) {
            $dumper->includeTables((array) $configs['include_tables']);
        }
        if (!empty($configs['exclude_tables']) && method_exists($dumper, 'excludeTables')) {
            $dumper->excludeTables((array) $configs['exclude_tables']);
        }

        $this->logger->info('Starting database dump', ['database' => $configs['name'], 'file' => $fileName]);

        $this->eventDispatcher->dispatch(
            new BeforeDumpEvent($dumper, $fileName),
            BackupEvents::BEFORE_DUMP
        );

        try {
            $dumper->dumpToFile($fileName);
        } catch (\Throwable $e) {
            $this->logger->error('Database dump failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $this->eventDispatcher->dispatch(
                new DumpFailedEvent($dumper, $fileName, $e),
                BackupEvents::DUMP_FAILED
            );
            throw $e;
        }

        $evt = new AfterDumpEvent($dumper, $fileName);
        $this->logger->info('Database dump completed', [
            'file' => $evt->getFileName(),
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'size_bytes' => is_file($evt->getFileName()) ? (int) filesize($evt->getFileName()) : null,
        ]);

        $this->eventDispatcher->dispatch(
            $evt,
            BackupEvents::AFTER_DUMP
        );

        $this->pruneOldBackups();

        return $evt->getFileName();
    }

    public function getBackupPath(): string
    {
        return $this->configs["location"];
    }

    protected function prepareDir(): string
    {
        $fileSystem = new Filesystem();
        $dumpPath = $this->getBackupPath() . DIRECTORY_SEPARATOR . date('Y-m-d');
        if (!$fileSystem->exists($dumpPath)) {
            $fileSystem->mkdir($dumpPath);
        }

        return $dumpPath;
    }

    private function pruneOldBackups(): void
    {
        $keep = $this->configs['keep'] ?? null;
        $maxAgeDays = $this->configs['max_age_days'] ?? null;
        if (null === $keep && null === $maxAgeDays) {
            return;
        }

        try {
            $backupPath = $this->getBackupPath();
            $fileSystem = new Filesystem();
            if (!is_dir($backupPath) || !$fileSystem->exists($backupPath)) {
                return;
            }
            $entries = scandir($backupPath, SCANDIR_SORT_NONE);
            if (false === $entries) {
                return;
            }
            $dirs = [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entry)) {
                    continue;
                }
                $full = $backupPath . DIRECTORY_SEPARATOR . $entry;
                if (!is_dir($full)) {
                    continue;
                }
                $dirs[] = $entry;
            }
            rsort($dirs, SORT_STRING);
            // keep most recent $keep directories
            if (null !== $keep) {
                $keep = (int) $keep;
                foreach (array_slice($dirs, $keep) as $oldDir) {
                    $fileSystem->remove($backupPath . DIRECTORY_SEPARATOR . $oldDir);
                    $this->logger->info('Pruned old backup {dir}', ['dir' => $oldDir]);
                }
                // after keep pruning, recalc dirs for age filter
                $dirs = array_slice($dirs, 0, $keep);
            }
            if (null !== $maxAgeDays) {
                $threshold = time() - ((int) $maxAgeDays) * 86400;
                foreach ($dirs as $dir) {
                    $full = $backupPath . DIRECTORY_SEPARATOR . $dir;
                    if (filemtime($full) < $threshold) {
                        $fileSystem->remove($full);
                        $this->logger->info('Pruned old backup {dir}', ['dir' => $dir]);
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Backup pruning failed: {message}', ['message' => $e->getMessage()]);
        }
    }
}
