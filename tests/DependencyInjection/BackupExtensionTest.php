<?php

namespace Kematjaya\BackupBundle\Tests\DependencyInjection;

use Kematjaya\BackupBundle\DependencyInjection\BackupExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class BackupExtensionTest extends TestCase
{
    public function testLoadSetsBackupParameter(): void
    {
        $container = new ContainerBuilder();
        $extension = new BackupExtension();

        $config = [
            'backup' => [
                'name' => 'postgresql',
                'location' => '/var/data/backup',
                'keep' => 14,
                'max_age_days' => 60,
            ],
        ];

        $extension->load($config, $container);

        $this->assertTrue($container->hasParameter('backup'));
        $params = $container->getParameter('backup');
        $this->assertSame('postgresql', $params['name']);
        $this->assertSame('/var/data/backup', $params['location']);
        $this->assertSame(14, $params['keep']);
        $this->assertSame(60, $params['max_age_days']);
    }
}
