<?php

namespace Kematjaya\BackupBundle\Factory;

use Spatie\DbDumper\Databases\MariaDb as Dumper;
use Spatie\DbDumper\DbDumper;

class MariaDB implements FactoryInterface
{
    public function create(): DbDumper
    {
        return Dumper::create();
    }

    public function getName(): string
    {
        return "mariadb";
    }
}
