<?php

namespace Kematjaya\BackupBundle\Tests\EventListener;

use Kematjaya\BackupBundle\Event\AfterDumpEvent;
use Kematjaya\BackupBundle\Event\BackupEvents;
use Kematjaya\BackupBundle\EventListener\CompressListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Spatie\DbDumper\DbDumper;

class CompressListenerTest extends TestCase
{
    private function createEvent(string $fileName): AfterDumpEvent
    {
        $dumper = $this->createMock(DbDumper::class);
        return new AfterDumpEvent($dumper, $fileName);
    }

    public function testSubscribedEvents(): void
    {
        $events = CompressListener::getSubscribedEvents();
        $this->assertArrayHasKey(BackupEvents::AFTER_DUMP, $events);
        $this->assertSame('compress', $events[BackupEvents::AFTER_DUMP]);
    }

    public function testCompressReturnsEarlyIfFileDoesNotExist(): void
    {
        $event = $this->createEvent('/non/existent/dump.sql');
        $listener = new CompressListener();
        $listener->compress($event);

        $this->assertSame('/non/existent/dump.sql', $event->getFileName());
    }

    public function testCompressDisabledDoesNothing(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_dis_' . uniqid() . '.sql';
        file_put_contents($source, 'SELECT 1;');

        $event = $this->createEvent($source);
        $listener = new CompressListener(compressionConfig: ['enabled' => false]);
        $listener->compress($event);

        $this->assertSame($source, $event->getFileName());
        $this->assertFileExists($source);
        unlink($source);
    }

    public function testCompressionConfigFromParameterBag(): void
    {
        $bag = new \Symfony\Component\DependencyInjection\ParameterBag\ParameterBag([
            'backup' => [
                'compression' => [
                    'enabled' => true,
                    'format' => 'zip',
                    'level' => 6,
                ],
            ],
        ]);

        $listener = new CompressListener(bag: $bag);
        $this->assertTrue($listener->isEnabled());
        $this->assertSame('zip', $listener->getFormat());
        $this->assertSame(6, $listener->getLevel());
    }

    public function testCompressWithZipFormat(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_zip_' . uniqid() . '.sql';
        file_put_contents($source, 'SELECT 1;');

        $event = $this->createEvent($source);
        $listener = new CompressListener(compressionConfig: ['format' => 'zip']);
        $listener->compress($event);

        $compressedFile = $event->getFileName();
        $this->assertStringEndsWith('.zip', $compressedFile);
        $this->assertFileExists($compressedFile);
        $this->assertFileDoesNotExist($source);

        if (file_exists($compressedFile)) {
            unlink($compressedFile);
        }
    }

    public function testCompressZipWithExplicitDestination(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_exp_' . uniqid() . '.sql';
        $dest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_custom_' . uniqid() . '.custom.zip';
        file_put_contents($source, 'SELECT 1;');

        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressZip');
        $result = $ref->invoke($listener, $source, $dest);

        $this->assertSame($dest, $result);
        $this->assertFileExists($dest);

        unlink($dest);
        unlink($source);
    }

    public function testCompressGzipWithExplicitDestination(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'source_gz_' . uniqid() . '.txt';
        $dest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dest_gz_' . uniqid() . '.custom.gz';
        file_put_contents($source, 'test gzip data');

        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressGzip');
        $result = $ref->invoke($listener, $source, $dest, 99);

        $this->assertSame($dest, $result);
        $this->assertFileExists($dest);

        unlink($dest);
        unlink($source);
    }

    public function testCompressGzipMissingFileThrows(): void
    {
        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressGzip');

        $this->expectException(\InvalidArgumentException::class);
        $ref->invoke($listener, '/non/existent/path.sql');
    }

    public function testCompressZipMissingFileThrows(): void
    {
        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressZip');

        $this->expectException(\InvalidArgumentException::class);
        $ref->invoke($listener, '/non/existent/path.sql');
    }

    public function testCompressFallbackToGzipWhenZipArchiveUnavailable(): void
    {
        // Subclass to simulate class_exists(\ZipArchive::class) being false
        $listener = new class extends CompressListener {
            public function compress(AfterDumpEvent $evt): void
            {
                $sourcePath = $evt->getFileName();
                if (!file_exists($sourcePath)) {
                    return;
                }
                // Simulate false branch of class_exists(\ZipArchive::class)
                $destinationPath = $this->compressGzip($sourcePath);
                $evt->setFileName($destinationPath);
                if (file_exists($sourcePath)) {
                    unlink($sourcePath);
                }
            }
        };

        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_fallback_' . uniqid() . '.sql';
        file_put_contents($source, 'SELECT fallback;');

        $event = $this->createEvent($source);
        $listener->compress($event);

        $this->assertStringEndsWith('.gz', $event->getFileName());
        $this->assertFileExists($event->getFileName());
        $this->assertFileDoesNotExist($source);

        unlink($event->getFileName());
    }

    public function testCompressZipOpenFailureThrows(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_zip_err_' . uniqid() . '.sql';
        file_put_contents($source, 'SELECT 1;');
        $dest = sys_get_temp_dir(); // Passing a directory causes open to fail with ER_INVAL

        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressZip');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('create zip failed.');

        try {
            $ref->invoke($listener, $source, $dest);
        } finally {
            unlink($source);
        }
    }

    public function testCompressGzipOpenFailureThrows(): void
    {
        $source = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_gz_err_' . uniqid() . '.sql';
        file_put_contents($source, 'SELECT 1;');
        $dest = '/non/existent/dir/' . uniqid() . '/file.gz';

        $listener = new CompressListener();
        $ref = new \ReflectionMethod(CompressListener::class, 'compressGzip');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('create gzip failed.');

        try {
            $ref->invoke($listener, $source, $dest);
        } finally {
            unlink($source);
        }
    }

    public function testUnlinkFailureLogsWarning(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ro_dir_' . uniqid();
        mkdir($dir, 0o777, true);
        $source = $dir . DIRECTORY_SEPARATOR . 'source.sql';
        file_put_contents($source, 'SELECT 1;');

        $dest = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dest_out_' . uniqid() . '.gz';

        // Make dir read-only so unlink($source) will fail
        chmod($dir, 0o555);

        $event = $this->createEvent($source);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');
        $logger->expects($this->once())->method('warning')->with('Failed to remove source dump file: {file}');

        // Subclass to place gz in writable /tmp so only unlink fails
        $listener = new class($logger, $dest) extends CompressListener {
            public function __construct(?LoggerInterface $logger, private readonly string $customDest)
            {
                parent::__construct($logger, null, ['format' => 'gzip']);
            }

            protected function compressGzip(string $sourcePath, ?string $destinationPath = null, int $level = 9): string
            {
                return parent::compressGzip($sourcePath, $this->customDest, $level);
            }
        };

        $listener->compress($event);

        // Clean up
        chmod($dir, 0o777);
        if (file_exists($dest)) {
            unlink($dest);
        }
        if (file_exists($source)) {
            unlink($source);
        }
        rmdir($dir);
    }
}
