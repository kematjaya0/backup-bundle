<?php

namespace Kematjaya\BackupBundle\Tests\Factory;
use Kematjaya\BackupBundle\Factory\FactoryInterface;
use Kematjaya\BackupBundle\Factory\MariaDB;
use Kematjaya\BackupBundle\Factory\MySQL;
use Kematjaya\BackupBundle\Factory\PostgresSQL;
use Kematjaya\BackupBundle\Factory\Sqlite;
use PHPUnit\Framework\TestCase;
use Spatie\DbDumper\DbDumper;

class FactoryTest extends TestCase
{
    public function testMySQLFactory(): void
    {
        $factory = new MySQL();
        $this->assertSame('mysql', $factory->getName());
        $dumper = $factory->create();
        $this->assertInstanceOf(DbDumper::class, $dumper);
    }

    public function testPostgresSQLFactory(): void
    {
        $factory = new PostgresSQL();
        $this->assertSame('postgresql', $factory->getName());
        $dumper = $factory->create();
        $this->assertInstanceOf(DbDumper::class, $dumper);
    }

    public function testMariaDBFactory(): void
    {
        $factory = new MariaDB();
        $this->assertSame('mariadb', $factory->getName());
        $dumper = $factory->create();
        $this->assertInstanceOf(DbDumper::class, $dumper);
    }

    public function testSqliteFactory(): void
    {
        $factory = new Sqlite();
        $this->assertSame('sqlite', $factory->getName());
        $dumper = $factory->create();
        $this->assertInstanceOf(DbDumper::class, $dumper);
    }

    public function testTagNameConstant(): void
    {
        $this->assertSame('db_dumper.factory', FactoryInterface::TAG_NAME);
    }
}
