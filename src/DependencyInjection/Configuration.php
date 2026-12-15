<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\DependencyInjection;

use Override;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

use function is_string;

final class Configuration implements ConfigurationInterface
{
    #[Override]
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('contao_bootstrap_grid');

        $treeBuilder->getRootNode()
            ->children()
                ->booleanNode('enable_wrapper_migration')
                    ->defaultFalse()
                ->end()
                ->booleanNode('enable_legacy_elements')
                    ->defaultTrue()
                ->end()
                ->arrayNode('preview')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('size')
                            ->info('Grid size shown in the backend preview, e.g. "md". Defaults to the theme size.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => $value !== null && ! is_string($value))
                                ->thenInvalid('The preview size has to be a string, e.g. "md".')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
