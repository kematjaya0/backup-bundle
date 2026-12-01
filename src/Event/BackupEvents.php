<?php
namespace Kematjaya\BackupBundle\Event;

class BackupEvents
{
    const BEFORE_DUMP = "before_dump";
    const AFTER_DUMP = "after_dump";
    const DUMP_FAILED = "dump_failed";
}
