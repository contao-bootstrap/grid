<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

final readonly class ColumnPreview
{
    /** @param int|string $width Number of columns, 'auto' (equal width, `col`) or 'variable' (content width, `col-auto`). */
    public function __construct(
        public int|string $width,
        public int $offset = 0,
        public int|null $order = null,
        public bool $reset = false,
        public string|null $align = null,
    ) {
    }
}
