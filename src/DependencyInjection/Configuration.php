<?php

namespace Kematjaya\BackupBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('backup');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->scalarNode('name')->defaultValue('mysql')->info('Dumper name (mysql, postgresql, mariadb, sqlite)')->end()
                ->scalarNode('location')->defaultValue('%kernel.project_dir%/var/backup')->info('Target backup directory')->end()
                ->integerNode('keep')->defaultNull()->min(1)->info('Maximum number of daily backup folders to keep (null = unlimited).')->end()
                ->integerNode('max_age_days')->defaultNull()->min(1)->info('Delete backup folders older than N days (null = never delete).')->end()
                ->integerNode('timeout')->defaultNull()->min(1)->info('Process timeout in seconds for database dump (null = default 60s).')->end()
                ->scalarNode('dump_binary_path')->defaultNull()->info('Custom path to dump binary (e.g. mysqldump, pg_dump).')->end()
                ->arrayNode('include_tables')->scalarPrototype()->end()->defaultValue([])->info('Specific tables to dump (empty = all).')->end()
                ->arrayNode('exclude_tables')->scalarPrototype()->end()->defaultValue([])->info('Tables to exclude from dump.')->end()
                ->scalarNode('connection_name')->defaultNull()->info('Doctrine DBAL connection name to use (null = default connection).')->end()
                ->scalarNode('security_role')->defaultNull()->info('Security role required to view/download backups via BackupController (null = open).')->end()
                ->arrayNode('compression')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->info('Enable automatic post-dump compression.')->end()
                        ->enumNode('format')->values(['gzip', 'zip'])->defaultValue('gzip')->info('Compression format (gzip or zip).')->end()
                        ->integerNode('level')->defaultValue(9)->min(1)->max(9)->info('Gzip compression level (1-9).')->end()
                    ->end()
                ->end()
            ->end();
        return $treeBuilder;
    }
}
