<?php

namespace Kematjaya\BackupBundle\Event;

use Spatie\DbDumper\DbDumper;

class DumpFailedEvent extends BackupEvent
{
    public function __construct(
        DbDumper $dumper,
        string $fileName,
        private readonly ?\Throwable $exception = null
    ) {
        parent::__construct($dumper, $fileName);
    }

    public function getException(): ?\Throwable
    {
        return $this->exception;
    }
}
