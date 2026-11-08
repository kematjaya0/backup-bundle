<?php

namespace Kematjaya\BackupBundle\Tests\DependencyInjection;

use Kematjaya\BackupBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

class ConfigurationTest extends TestCase
{
    public function testDefaultValues(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        $this->assertSame('mysql', $config['name']);
        $this->assertSame('%kernel.project_dir%/var/backup', $config['location']);
        $this->assertNull($config['keep']);
        $this->assertNull($config['max_age_days']);
        $this->assertNull($config['timeout']);
        $this->assertNull($config['dump_binary_path']);
        $this->assertSame([], $config['include_tables']);
        $this->assertSame([], $config['exclude_tables']);
        $this->assertNull($config['connection_name']);
        $this->assertNull($config['security_role']);
        $this->assertTrue($config['compression']['enabled']);
        $this->assertSame('gzip', $config['compression']['format']);
        $this->assertSame(9, $config['compression']['level']);
    }
    public function testCustomRetentionValuesPassThrough(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [
            ['keep' => 5, 'max_age_days' => 30],
        ]);

        $this->assertSame(5, $config['keep']);
        $this->assertSame(30, $config['max_age_days']);
        $this->assertSame('mysql', $config['name']);
    }

    public function testKeepBelowOneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['keep' => 0]]);
    }

    public function testMaxAgeDaysBelowOneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['max_age_days' => 0]]);
    }

    public function testFullEnterpriseConfiguration(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [
            [
                'name' => 'postgresql',
                'location' => '/custom/backup',
                'timeout' => 300,
                'dump_binary_path' => '/usr/bin/pg_dump',
                'include_tables' => ['users', 'orders'],
                'exclude_tables' => ['sessions'],
                'connection_name' => 'customer_db',
                'security_role' => 'ROLE_ADMIN',
                'compression' => [
                    'enabled' => true,
                    'format' => 'zip',
                    'level' => 6,
                ],
            ],
        ]);

        $this->assertSame('postgresql', $config['name']);
        $this->assertSame('/custom/backup', $config['location']);
        $this->assertSame(300, $config['timeout']);
        $this->assertSame('/usr/bin/pg_dump', $config['dump_binary_path']);
        $this->assertSame(['users', 'orders'], $config['include_tables']);
        $this->assertSame(['sessions'], $config['exclude_tables']);
        $this->assertSame('customer_db', $config['connection_name']);
        $this->assertSame('ROLE_ADMIN', $config['security_role']);
        $this->assertSame('zip', $config['compression']['format']);
        $this->assertSame(6, $config['compression']['level']);
    }

    public function testTimeoutBelowOneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['timeout' => 0]]);
    }

    public function testInvalidCompressionFormatIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [
            ['compression' => ['format' => 'rar']],
        ]);
    }
}
