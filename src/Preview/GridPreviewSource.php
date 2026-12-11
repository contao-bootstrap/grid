<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

/**
 * Reads the raw data required for a grid preview. Abstracts the database access.
 */
interface GridPreviewSource
{
    /**
     * Load the raw grid row (`sizes` and `<size>Size` fields, already deserialized) and the theme settings.
     *
     * @return array{
     *     grid: array<string,mixed>,
     *     theme: array{columns: int|string|null, sizes: list<string>, defaultSize: string|null}
     * }|null Null if the grid does not exist.
     */
    public function load(int $gridId): array|null;
}
