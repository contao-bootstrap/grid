<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Preview;

use ContaoBootstrap\Grid\Preview\ModelGridPreviewSource;
use Netzmacht\Contao\Toolkit\Data\Model\RepositoryManager;
use PHPUnit\Framework\TestCase;

use function serialize;

final class ModelGridPreviewSourceTest extends TestCase
{
    private const CONFIG = [
        'grid' => ['sizes' => ['xs', 'sm', 'md', 'lg', 'xl', 'xxl'], 'columns' => 12, 'default_size' => 'xs'],
    ];

    public function testUsesBundleConfigIfThemeHasNoValues(): void
    {
        $loaded = $this->source(self::CONFIG)->resolveTheme(
            ['bs_grid_sizes' => null, 'bs_grid_columns' => '', 'bs_grid_default_size' => ''],
        );

        self::assertSame(['xs', 'sm', 'md', 'lg', 'xl', 'xxl'], $loaded['sizes']);
        self::assertSame(12, $loaded['columns']);
        self::assertSame('xs', $loaded['defaultSize']);
    }

    public function testThemeValuesWinOverBundleConfig(): void
    {
        $loaded = $this->source(self::CONFIG)->resolveTheme(
            ['bs_grid_sizes' => serialize(['xs', 'md']), 'bs_grid_columns' => '16', 'bs_grid_default_size' => 'md'],
        );

        self::assertSame(['xs', 'md'], $loaded['sizes']);
        self::assertSame('16', $loaded['columns']);
        self::assertSame('md', $loaded['defaultSize']);
    }

    public function testEmptyConfigLeavesThemeEmpty(): void
    {
        $loaded = $this->source([])->resolveTheme(['bs_grid_sizes' => null]);

        self::assertSame([], $loaded['sizes']);
        self::assertNull($loaded['columns']);
        self::assertNull($loaded['defaultSize']);
    }

    /**
     * @param array<string,mixed> $config
     */
    private function source(array $config): ModelGridPreviewSource
    {
        return new ModelGridPreviewSource($this->createStub(RepositoryManager::class), $config);
    }
}
