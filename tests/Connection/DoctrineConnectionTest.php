<?php

namespace Kematjaya\BackupBundle\Tests\Connection;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Kematjaya\BackupBundle\Connection\DoctrineConnection;
use PHPUnit\Framework\TestCase;

class DoctrineConnectionTest extends TestCase
{
    public function testConnectionParametersExtraction(): void
    {
        $params = [
            'dbname' => 'my_db',
            'host' => '127.0.0.1',
            'password' => 'secret',
            'port' => '5432',
            'user' => 'postgres',
        ];

        $dbalConnection = $this->createMock(Connection::class);
        $dbalConnection->method('getParams')->willReturn($params);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getConnection')->willReturn($dbalConnection);

        $connection = new DoctrineConnection($registry);

        $this->assertSame('my_db', $connection->getDbName());
        $this->assertSame('127.0.0.1', $connection->getHost());
        $this->assertSame('secret', $connection->getPassword());
        $this->assertSame(5432, $connection->getPort());
        $this->assertSame('postgres', $connection->getUsername());
    }

    public function testDefaultConnectionParameters(): void
    {
        $dbalConnection = $this->createMock(Connection::class);
        $dbalConnection->method('getParams')->willReturn([]);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getConnection')->willReturn($dbalConnection);

        $connection = new DoctrineConnection($registry);

        $this->assertSame('default', $connection->getDbName());
        $this->assertSame('localhost', $connection->getHost());
        $this->assertNull($connection->getPassword());
        $this->assertSame(0, $connection->getPort());
        $this->assertSame('default', $connection->getUsername());
    }
}
