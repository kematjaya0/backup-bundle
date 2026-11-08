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

    public function testSqlitePathExtraction(): void
    {
        $dbalConnection = $this->createMock(Connection::class);
        $dbalConnection->method('getParams')->willReturn(['path' => '/var/data/database.sqlite']);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getConnection')->willReturn($dbalConnection);

        $connection = new DoctrineConnection($registry);
        $this->assertSame('/var/data/database.sqlite', $connection->getDbName());
        $this->assertArrayHasKey('path', $connection->getParams());
    }

    public function testCustomConnectionNameFromParameterBag(): void
    {
        $dbalConnection = $this->createMock(Connection::class);
        $dbalConnection->method('getParams')->willReturn(['dbname' => 'tenant_db']);

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects($this->once())
            ->method('getConnection')
            ->with('tenant_connection')
            ->willReturn($dbalConnection);

        $bag = new \Symfony\Component\DependencyInjection\ParameterBag\ParameterBag([
            'backup' => ['connection_name' => 'tenant_connection'],
        ]);

        $connection = new DoctrineConnection($registry, $bag);
        $this->assertSame('tenant_db', $connection->getDbName());
    }
}
