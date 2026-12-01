<?php

namespace Kematjaya\BackupBundle\Manager;

/**
 *
 * @author apple
 */
interface BackupManagerInterface 
{
    public function run(?array $runtimeOptions = null): string;
    public function getBackupPath():string;
}
