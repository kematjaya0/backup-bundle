<?php

namespace Kematjaya\BackupBundle\Tests;

use Kematjaya\BackupBundle\Connection\ConnectionInterface;

/**
 * Description of TestConnection
 *
 * @author apple
 */
class TestConnection implements ConnectionInterface
{
    public function getDbName(): string
    {
        return 'test_db';
    }

    public function getHost(): string
    {
        return 'localhost';
    }

    public function getPassword(): ?string
    {
        return null;
    }

    public function getPort(): int
    {
        return 3306;
    }

    public function getUsername(): string
    {
        return 'root';
    }
}
