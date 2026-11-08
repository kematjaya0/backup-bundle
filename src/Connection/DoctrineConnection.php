<?php

namespace Kematjaya\BackupBundle\Connection;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class DoctrineConnection implements ConnectionInterface
{
    private readonly array $params;

    public function __construct(
        ManagerRegistry $managerRegistry,
        ?ParameterBagInterface $bag = null,
        ?string $connectionName = null
    ) {
        $connName = $connectionName;
        if ($connName === null && $bag !== null && $bag->has('backup')) {
            $config = $bag->get('backup');
            if (is_array($config) && !empty($config['connection_name'])) {
                $connName = (string) $config['connection_name'];
            }
        }

        $this->params = $managerRegistry->getConnection($connName)->getParams();
    }

    public function getDbName(): string
    {
        return $this->params["dbname"] ?? $this->params["path"] ?? "default";
    }

    public function getHost(): string
    {
        return $this->params["host"] ?? "localhost";
    }

    public function getPassword(): ?string
    {
        return $this->params["password"] ?? null;
    }

    public function getPort(): int
    {
        return isset($this->params["port"]) ? (int) $this->params["port"] : 0;
    }

    public function getUsername(): string
    {
        return $this->params["user"] ?? "default";
    }

    public function getParams(): array
    {
        return $this->params;
    }
}
