<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

final readonly class GridPreviewData
{
    /**
     * @param list<string>                    $sizes        Theme sizes.
     * @param list<string>                    $definedSizes Sizes defined by the grid.
     * @param array<string, list<PlacedCell>> $layouts      Key is every theme size.
     * @param array<string, string>           $sourceSize   Size => size whose definition applies.
     */
    public function __construct(
        public int $columns,
        public array $sizes,
        public string $defaultSize,
        public array $definedSizes,
        public array $layouts,
        public array $sourceSize,
    ) {
    }
}
