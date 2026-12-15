<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\View;

use ContaoBootstrap\Grid\View\BackendViewTeaser;
use ContaoBootstrap\Grid\View\BackendViewTeaserExtension;
use PHPUnit\Framework\TestCase;

final class BackendViewTeaserTest extends TestCase
{
    public function testReturnsNoticeOnlyOnce(): void
    {
        $teaser = new BackendViewTeaser();
        $teaser->show('<teaser>');

        self::assertSame('<teaser>', $teaser->take());
        self::assertSame('', $teaser->take());
    }

    public function testResetDropsNotice(): void
    {
        $teaser = new BackendViewTeaser();
        $teaser->show('<teaser>');
        $teaser->reset();

        self::assertSame('', $teaser->take());
    }

    public function testProvidesTwigFunction(): void
    {
        $teaser = new BackendViewTeaser();
        $teaser->show('<teaser>');

        $functions = (new BackendViewTeaserExtension($teaser))->getFunctions();

        self::assertCount(1, $functions);
        self::assertSame('bs_backend_view_teaser', $functions[0]->getName());
        self::assertSame(['html'], $functions[0]->getSafe(new \Twig\Node\Node()));
        self::assertSame('<teaser>', ($functions[0]->getCallable())());
    }
}
