<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Preview;

use ContaoBootstrap\Grid\Preview\PreviewSizeResolver;
use ContaoBootstrap\Grid\Preview\ThemeDefaultPreviewSizeResolver;
use PHPUnit\Framework\TestCase;

final class ThemeDefaultPreviewSizeResolverTest extends TestCase
{
    public function testIsAPreviewSizeResolver(): void
    {
        self::assertInstanceOf(PreviewSizeResolver::class, new ThemeDefaultPreviewSizeResolver());
    }

    public function testReturnsTheThemeDefault(): void
    {
        self::assertSame('md', (new ThemeDefaultPreviewSizeResolver())->resolve('md', ['xs', 'md', 'lg']));
    }
}
