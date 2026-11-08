<?php

namespace Kematjaya\BackupBundle\Factory;

use Spatie\DbDumper\Databases\Sqlite as Dumper;
use Spatie\DbDumper\DbDumper;

class Sqlite implements FactoryInterface
{
    public function create(): DbDumper
    {
        return Dumper::create();
    }

    public function getName(): string
    {
        return "sqlite";
    }
}
