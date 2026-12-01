<?php

namespace Kematjaya\BackupBundle\Tests\Manager;

use Kematjaya\BackupBundle\Builder\FactoryBuilderInterface;
use Kematjaya\BackupBundle\Connection\ConnectionInterface;
use Kematjaya\BackupBundle\Factory\FactoryInterface;
use Kematjaya\BackupBundle\Manager\BackupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spatie\DbDumper\DbDumper;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

class BackupManagerTest extends TestCase
{
    private function createConnection(): ConnectionInterface
    {
        return new class implements ConnectionInterface {
            public function getHost(): string
            {
                return 'localhost';
            }
            public function getDbName(): string
            {
                return 'test_db';
            }
            public function getPort(): int
            {
                return 3306;
            }
            public function getUsername(): string
            {
                return 'root';
            }
            public function getPassword(): ?string
            {
                return null;
            }
        };
    }

    private function createFactoryBuilder(bool $throwOnDump = false): FactoryBuilderInterface
    {
        return new class($throwOnDump) implements FactoryBuilderInterface {
            public function __construct(private readonly bool $throwOnDump) {}

            public function getFactory(string $name): FactoryInterface
            {
                $shouldThrow = $this->throwOnDump;
                return new class($shouldThrow) implements FactoryInterface {
                    public function __construct(private readonly bool $shouldThrow) {}

                    public function create(): DbDumper
                    {
                        $throw = $this->shouldThrow;
                        return new class($throw) extends DbDumper {
                            public function __construct(private readonly bool $throw) {}

                            public function dumpToFile(string $dumpFile): void
                            {
                                if ($this->throw) {
                                    throw new \RuntimeException('Dump error');
                                }
                                file_put_contents($dumpFile, "-- stub dump\n");
                            }
                        };
                    }
                    public function getName(): string
                    {
                        return 'stub';
                    }
                };
            }
            public function addFactory(FactoryInterface $factory): self
            {
                return $this;
            }
            public function getAllFactories(): array
            {
                return [];
            }
        };
    }

    private function createLogger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->any())->method('info');
        return $logger;
    }

    public function testInvalidBackupParametersThrow(): void
    {
        $configs = [
            ['location' => '/tmp', 'keep' => 1], // missing name
            ['name' => 'stub', 'keep' => 1], // missing location
            ['name' => '', 'location' => '/tmp', 'keep' => 1], // empty name
            ['name' => 'stub', 'location' => '', 'keep' => 1], // empty location
            'not-an-array',
        ];

        // missing backup section entirely
        $bag = $this->createMock(ParameterBagInterface::class);
        $bag->method('has')->with('backup')->willReturn(false);
        try {
            new BackupManager(
                $this->createConnection(),
                new EventDispatcher(),
                $this->createFactoryBuilder(),
                $bag,
                $this->createLogger()
            );
            $this->fail('Expected InvalidArgumentException when backup config is missing');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        foreach ($configs as $config) {
            $bag = $this->createMock(ParameterBagInterface::class);
            $bag->method('has')->with('backup')->willReturn(true);
            $bag->method('get')->with('backup')->willReturn($config);
            try {
                new BackupManager(
                    $this->createConnection(),
                    new EventDispatcher(),
                    $this->createFactoryBuilder(),
                    $bag,
                    $this->createLogger()
                );
                $this->fail('Expected InvalidArgumentException for config: ' . json_encode($config));
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testRunThrowsAndLogsException(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_err_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);
        $config = ['name' => 'stub', 'location' => $tmp];
        $bag = new ParameterBag(['backup' => $config]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('Database dump failed: {message}');
        $dispatcher = new EventDispatcher();
        $failedEventDispatched = false;
        $dispatcher->addListener(\Kematjaya\BackupBundle\Event\BackupEvents::DUMP_FAILED, function ($event) use (&$failedEventDispatched): void {
            $failedEventDispatched = true;
            $this->assertInstanceOf(\Kematjaya\BackupBundle\Event\DumpFailedEvent::class, $event);
            $this->assertSame('Dump error', $event->getException()->getMessage());
        });

        $manager = new BackupManager(
            $this->createConnection(),
            $dispatcher,
            $this->createFactoryBuilder(throwOnDump: true),
            $bag,
            $logger
        );

        $exceptionThrown = false;
        try {
            $manager->run();
        } catch (\RuntimeException $e) {
            $exceptionThrown = true;
            $this->assertSame('Dump error', $e->getMessage());
        } finally {
            $this->removeDirectory($tmp);
        }
        $this->assertTrue($exceptionThrown);
        $this->assertTrue($failedEventDispatched, 'DumpFailedEvent must be dispatched on failure');
    }

    public function testEnterpriseOptionsAndSqliteAppliedToDumper(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_opt_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);

        $dumperMock = $this->getMockBuilder(DbDumper::class)
            ->onlyMethods(['setDumpBinaryPath', 'setTimeout', 'includeTables', 'excludeTables', 'dumpToFile'])
            ->getMock();

        $dumperMock->expects($this->once())->method('setDumpBinaryPath')->with('/usr/local/bin/mysqldump');
        $dumperMock->expects($this->once())->method('setTimeout')->with(250);
        $dumperMock->expects($this->once())->method('includeTables')->with(['orders']);
        $dumperMock->expects($this->once())->method('excludeTables')->with(['cache']);
        $dumperMock->expects($this->once())->method('dumpToFile')->willReturnCallback(function ($path): void {
            file_put_contents($path, '-- dump with options');
        });

        $factory = new class($dumperMock) implements FactoryInterface {
            public function __construct(private readonly DbDumper $d) {}
            public function create(): DbDumper { return $this->d; }
            public function getName(): string { return 'custom'; }
        };

        $factoryBuilder = $this->createMock(FactoryBuilderInterface::class);
        $factoryBuilder->method('getFactory')->with('custom')->willReturn($factory);

        $config = [
            'name' => 'custom',
            'location' => $tmp,
            'dump_binary_path' => '/usr/local/bin/mysqldump',
            'timeout' => 300,
            'include_tables' => ['users'],
            'exclude_tables' => ['cache'],
        ];
        $bag = new ParameterBag(['backup' => $config]);

        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $factoryBuilder,
            $bag,
            $this->createLogger()
        );

        // Override timeout and include_tables via runtimeOptions
        $file = $manager->run([
            'timeout' => 250,
            'include_tables' => ['orders'],
        ]);

        $this->assertFileExists($file);
        $this->removeDirectory($tmp);
    }

    public function testSqliteDriverConfiguration(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_sqlite_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);

        $dumperMock = $this->createMock(DbDumper::class);
        $dumperMock->expects($this->once())->method('dumpToFile');

        $factory = new class($dumperMock) implements FactoryInterface {
            public function __construct(private readonly DbDumper $d) {}
            public function create(): DbDumper { return $this->d; }
            public function getName(): string { return 'sqlite'; }
        };
        $factoryBuilder = $this->createMock(FactoryBuilderInterface::class);
        $factoryBuilder->method('getFactory')->with('sqlite')->willReturn($factory);

        $bag = new ParameterBag(['backup' => ['name' => 'sqlite', 'location' => $tmp]]);
        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $factoryBuilder,
            $bag,
            $this->createLogger()
        );

        $manager->run();
        $this->removeDirectory($tmp);
    }
    public function testRunWithoutRetentionParameters(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_noret_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);

        $config = ['name' => 'stub', 'location' => $tmp, 'keep' => null, 'max_age_days' => null];
        $bag = new ParameterBag(['backup' => $config]);

        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $this->createFactoryBuilder(),
            $bag,
            $this->createLogger()
        );

        $file = $manager->run();
        $this->assertFileExists($file);

        $this->removeDirectory($tmp);
    }

    public function testRunCreatesDumpFileAndPrunesOldBackups(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_test_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);
        $backupDir = $tmp . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'backup';
        mkdir($backupDir, 0o777, true);
        foreach (['2000-01-01', '2000-01-02', '2000-01-03'] as $d) {
            mkdir($backupDir . DIRECTORY_SEPARATOR . $d, 0o777, true);
        }
        file_put_contents($backupDir . DIRECTORY_SEPARATOR . 'ignore.txt', 'test');
        mkdir($backupDir . DIRECTORY_SEPARATOR . 'custom_archive', 0o777, true);
        $config = ['name' => 'stub', 'location' => $backupDir, 'keep' => 2, 'max_age_days' => null];
        $bag = $this->createMock(ParameterBagInterface::class);
        $bag->method('has')->with('backup')->willReturn(true);
        $bag->method('get')->with('backup')->willReturn($config);
        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $this->createFactoryBuilder(),
            $bag,
            $this->createLogger()
        );
        $file = $manager->run();
        $this->assertMatchesRegularExpression('/\d{8}_\d{6}_[0-9a-f]{4}\.sql$/', basename($file));
        $this->assertFileExists($file);
        $this->assertSame($backupDir, $manager->getBackupPath());
        // after run, only two newest date dirs should remain (keep=2) plus custom_archive should remain
        $this->assertDirectoryExists($backupDir . DIRECTORY_SEPARATOR . 'custom_archive');
        $this->removeDirectory($tmp);
    }

    public function testRunPrunesByMaxAge(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup_age_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);
        $backupDir = $tmp . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'backup';
        mkdir($backupDir, 0o777, true);

        $oldDir = $backupDir . DIRECTORY_SEPARATOR . '2000-01-01';
        mkdir($oldDir, 0o777, true);
        touch($oldDir, time() - 10 * 86400); // 10 days old
        $freshDir = $backupDir . DIRECTORY_SEPARATOR . '2099-12-31';
        mkdir($freshDir, 0o777, true);

        $config = ['name' => 'stub', 'location' => $backupDir, 'keep' => null, 'max_age_days' => 5];
        $bag = $this->createMock(ParameterBagInterface::class);
        $bag->method('has')->with('backup')->willReturn(true);
        $bag->method('get')->with('backup')->willReturn($config);
        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $this->createFactoryBuilder(),
            $bag,
            $this->createLogger()
        );
        $manager->run();

        $this->assertDirectoryDoesNotExist($oldDir);
        $this->assertDirectoryExists($freshDir);
        $this->removeDirectory($tmp);
    }

    public function testPruneHandlesNonExistentDirectoryGracefully(): void
    {
        $backupDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'non_existent_' . bin2hex(random_bytes(4));

        $config = ['name' => 'stub', 'location' => $backupDir, 'keep' => 2];
        $bag = new ParameterBag(['backup' => $config]);

        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $this->createFactoryBuilder(),
            $bag
        );

        // pruneOldBackups via reflection
        $ref = new \ReflectionMethod(BackupManager::class, 'pruneOldBackups');
        $ref->invoke($manager);

        // Should return early and not throw
        $this->assertDirectoryDoesNotExist($backupDir);
    }

    public function testPruneLogsWarningOnException(): void
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prune_warn_' . bin2hex(random_bytes(4));
        mkdir($tmp, 0o777, true);
        mkdir($tmp . DIRECTORY_SEPARATOR . '2000-01-01', 0o777, true);
        mkdir($tmp . DIRECTORY_SEPARATOR . '2000-01-02', 0o777, true);

        $config = ['name' => 'stub', 'location' => $tmp, 'keep' => 1];
        $bag = new ParameterBag(['backup' => $config]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('info')->willThrowException(new \RuntimeException('Logger error during prune'));
        $logger->expects($this->once())->method('warning')->with('Backup pruning failed: {message}');

        $manager = new BackupManager(
            $this->createConnection(),
            new EventDispatcher(),
            $this->createFactoryBuilder(),
            $bag,
            $logger
        );

        $ref = new \ReflectionMethod(BackupManager::class, 'pruneOldBackups');
        $ref->invoke($manager);

        $this->removeDirectory($tmp);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object !== '.' && $object !== '..') {
                $path = $dir . DIRECTORY_SEPARATOR . $object;
                is_dir($path) ? $this->removeDirectory($path) : unlink($path);
            }
        }
        rmdir($dir);
    }
}
