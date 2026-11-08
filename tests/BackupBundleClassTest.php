<?php

namespace Kematjaya\BackupBundle\Tests;

use Kematjaya\BackupBundle\BackupBundle;
use Kematjaya\BackupBundle\CompilerPass\DatabaseFactoryCompilerPass;
use Kematjaya\BackupBundle\Factory\FactoryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class BackupBundleClassTest extends TestCase
{
    public function testBuildRegistersCompilerPassAndAutoconfiguration(): void
    {
        $container = new ContainerBuilder();
        $bundle = new BackupBundle();
        $bundle->build($container);

        $autoconfigured = $container->getAutoconfiguredInstanceof();
        $this->assertArrayHasKey(FactoryInterface::class, $autoconfigured);
        $this->assertTrue($autoconfigured[FactoryInterface::class]->hasTag(FactoryInterface::TAG_NAME));

        $passes = $container->getCompilerPassConfig()->getBeforeOptimizationPasses();
        $found = false;
        foreach ($passes as $pass) {
            if ($pass instanceof DatabaseFactoryCompilerPass) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'DatabaseFactoryCompilerPass should be registered in container');
    }
}
