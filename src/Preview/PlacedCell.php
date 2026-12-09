<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

final readonly class PlacedCell
{
    public function __construct(
        public int $contentId,
        public int $start,
        public int $span,
        public int $row,
        public int $offset,
        public bool $repeated,
        public ColumnPreview $column,
    ) {
    }
}
