<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Preview;

use ContaoBootstrap\Grid\Preview\ColumnPreview;
use ContaoBootstrap\Grid\Preview\GridLayoutCalculator;
use ContaoBootstrap\Grid\Preview\PlacedCell;
use PHPUnit\Framework\TestCase;

use function array_map;

final class GridLayoutCalculatorTest extends TestCase
{
    public function testRepeatsDefinitionsAndSkipsNothingButGivenChildren(): void
    {
        $cells = (new GridLayoutCalculator())->place([new ColumnPreview(7), new ColumnPreview(5)], [11, 12, 13, 14], 12);

        self::assertSame(
            [[11, 1, 7, 1, false], [12, 8, 5, 1, false], [13, 1, 7, 2, true], [14, 8, 5, 2, true]],
            array_map(
                static fn (PlacedCell $c): array => [$c->contentId, $c->start, $c->span, $c->row, $c->repeated],
                $cells,
            ),
        );
    }

    public function testOffsetAndResetBreakRows(): void
    {
        $cells = (new GridLayoutCalculator())->place(
            [
                new ColumnPreview(5, 1),
                new ColumnPreview(6),
                new ColumnPreview(4, 2, null, true),
                new ColumnPreview(4),
            ],
            [1, 2, 3, 4],
            12,
        );

        self::assertSame([2, 7, 3, 7], array_map(static fn (PlacedCell $c): int => $c->start, $cells));
        self::assertSame([1, 1, 2, 2], array_map(static fn (PlacedCell $c): int => $c->row, $cells));
    }

    public function testOrderChangesPlacement(): void
    {
        $cells = (new GridLayoutCalculator())->place(
            [new ColumnPreview(4, 0, 2), new ColumnPreview(4, 0, 1), new ColumnPreview(4, 0, 3)],
            [1, 2, 3],
            12,
        );

        self::assertSame([2, 1, 3], array_map(static fn (PlacedCell $c): int => $c->contentId, $cells));
        self::assertSame([1, 5, 9], array_map(static fn (PlacedCell $c): int => $c->start, $cells));
    }

    public function testScalesWithColumnCount(): void
    {
        $cells = (new GridLayoutCalculator())->place([new ColumnPreview(10), new ColumnPreview(14)], [1, 2], 24);

        self::assertSame([1, 11], array_map(static fn (PlacedCell $c): int => $c->start, $cells));
        self::assertSame([1, 1], array_map(static fn (PlacedCell $c): int => $c->row, $cells));
    }

    public function testAutoVariableAndNullWidths(): void
    {
        $cells = (new GridLayoutCalculator())->place(
            [new ColumnPreview('auto'), new ColumnPreview('variable'), new ColumnPreview(0)],
            [1, 2, 3],
            12,
        );

        self::assertSame([4, 1, 12], array_map(static fn (PlacedCell $c): int => $c->span, $cells));
    }

    public function testNoDefinitionsYieldNoCells(): void
    {
        self::assertSame([], (new GridLayoutCalculator())->place([], [1, 2], 12));
    }
}
