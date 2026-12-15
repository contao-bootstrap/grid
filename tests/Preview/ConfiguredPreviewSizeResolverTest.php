<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Preview;

use ContaoBootstrap\Grid\Preview\ConfiguredPreviewSizeResolver;
use ContaoBootstrap\Grid\Preview\PreviewSizeResolver;
use PHPUnit\Framework\TestCase;

final class ConfiguredPreviewSizeResolverTest extends TestCase
{
    public function testIsAPreviewSizeResolver(): void
    {
        self::assertInstanceOf(PreviewSizeResolver::class, new ConfiguredPreviewSizeResolver());
    }

    public function testReturnsTheThemeDefaultWithoutConfiguredSize(): void
    {
        self::assertSame('md', (new ConfiguredPreviewSizeResolver())->resolve('md', ['xs', 'md', 'lg']));
    }

    public function testReturnsTheConfiguredSize(): void
    {
        self::assertSame('lg', (new ConfiguredPreviewSizeResolver('lg'))->resolve('md', ['xs', 'md', 'lg']));
    }

    public function testFallsBackToTheThemeDefaultIfTheConfiguredSizeIsNotAvailable(): void
    {
        self::assertSame('md', (new ConfiguredPreviewSizeResolver('xxl'))->resolve('md', ['xs', 'md', 'lg']));
    }
}
