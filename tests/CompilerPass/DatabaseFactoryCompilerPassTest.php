<?php

namespace Kematjaya\BackupBundle\Tests\CompilerPass;

use Kematjaya\BackupBundle\Builder\FactoryBuilderInterface;
use Kematjaya\BackupBundle\CompilerPass\DatabaseFactoryCompilerPass;
use Kematjaya\BackupBundle\Factory\FactoryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

class DatabaseFactoryCompilerPassTest extends TestCase
{
    public function testProcessAddsMethodCalls(): void
    {
        $container = new ContainerBuilder();
        $builderDef = new Definition();
        $container->setDefinition(FactoryBuilderInterface::class, $builderDef);

        $factoryDef = new Definition();
        $factoryDef->addTag(FactoryInterface::TAG_NAME);
        $container->setDefinition('app.my_factory', $factoryDef);

        $pass = new DatabaseFactoryCompilerPass();
        $pass->process($container);

        $calls = $builderDef->getMethodCalls();
        $this->assertCount(1, $calls);
        $this->assertSame('addFactory', $calls[0][0]);
        $this->assertSame('app.my_factory', (string) $calls[0][1][0]);
    }

    public function testProcessReturnsEarlyWhenFactoryBuilderNotRegistered(): void
    {
        $container = new ContainerBuilder();
        $pass = new DatabaseFactoryCompilerPass();
        $pass->process($container);

        $this->assertFalse($container->hasDefinition(FactoryBuilderInterface::class));
    }
}
