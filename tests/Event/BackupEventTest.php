<?php

namespace Kematjaya\BackupBundle\Tests\Event;
use Kematjaya\BackupBundle\Event\AfterDumpEvent;
use Kematjaya\BackupBundle\Event\BackupEvents;
use Kematjaya\BackupBundle\Event\BeforeDumpEvent;
use Kematjaya\BackupBundle\Event\DumpFailedEvent;
use PHPUnit\Framework\TestCase;
use Spatie\DbDumper\DbDumper;

class BackupEventTest extends TestCase
{
    public function testEventsAndMutators(): void
    {
        $dumper = $this->createMock(DbDumper::class);

        $before = new BeforeDumpEvent($dumper, '/tmp/before.sql');
        $this->assertSame($dumper, $before->getDumper());
        $this->assertSame('/tmp/before.sql', $before->getFileName());

        $after = new AfterDumpEvent($dumper, '/tmp/after.sql');
        $this->assertSame($dumper, $after->getDumper());
        $this->assertSame('/tmp/after.sql', $after->getFileName());

        $after->setFileName('/tmp/after.sql.gz');
        $this->assertSame('/tmp/after.sql.gz', $after->getFileName());

        $this->assertSame('before_dump', BackupEvents::BEFORE_DUMP);
        $this->assertSame('after_dump', BackupEvents::AFTER_DUMP);
        $this->assertSame('dump_failed', BackupEvents::DUMP_FAILED);

        $exception = new \RuntimeException('Dump error');
        $failed = new DumpFailedEvent($dumper, '/tmp/failed.sql', $exception);
        $this->assertSame($dumper, $failed->getDumper());
        $this->assertSame('/tmp/failed.sql', $failed->getFileName());
        $this->assertSame($exception, $failed->getException());
    }
}
