<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

use function count;
use function intdiv;
use function max;
use function min;
use function usort;

final class GridLayoutCalculator
{
    /**
     * @param list<ColumnPreview> $definitions Column definitions, repeated modulo their count.
     * @param list<int>           $contentIds  Child content element ids.
     *
     * @return list<PlacedCell>
     */
    public function place(array $definitions, array $contentIds, int $columns): array
    {
        $count = count($definitions);
        if ($count === 0) {
            return [];
        }

        $children = [];
        $hasOrder = false;
        foreach ($contentIds as $index => $contentId) {
            $column     = $definitions[$index % $count];
            $hasOrder   = $hasOrder || $column->order !== null;
            $children[] = [$contentId, $column, $index >= $count];
        }

        if ($hasOrder) {
            usort(
                $children,
                static fn (array $left, array $right): int => ($left[1]->order ?? 0) <=> ($right[1]->order ?? 0),
            );
        }

        $cells = [];
        $cur   = 0;
        $row   = 1;

        foreach ($children as [$contentId, $column, $repeated]) {
            $span   = $this->span($column, $count, $columns);
            $offset = max(0, $column->offset);

            if (($column->reset && $cur > 0) || $cur + $offset + $span > $columns) {
                $row++;
                $cur = 0;
            }

            $cells[] = new PlacedCell($contentId, $cur + $offset + 1, $span, $row, $offset, $repeated, $column);

            $cur += $offset + $span;
            if ($cur < $columns) {
                continue;
            }

            $row++;
            $cur = 0;
        }

        return $cells;
    }

    private function span(ColumnPreview $column, int $count, int $columns): int
    {
        $width = $column->width;

        if ($width === 'auto' || $width === 'equal') {
            return max(1, intdiv($columns, $count));
        }

        if ($width === 'variable') {
            return 1;
        }

        if ($width === 'null' || $width === 0) {
            return $columns;
        }

        return max(1, min($columns, (int) $width));
    }
}
