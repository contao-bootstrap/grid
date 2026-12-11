<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

use ContaoBootstrap\Grid\Exception\GridNotFound;

use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_numeric;

final class GridPreviewDataFactory
{
    private const DEFAULT_COLUMNS = 12;
    private const FALLBACK_SIZE   = 'xs';

    public function __construct(
        private readonly GridPreviewSource $source,
        private readonly GridLayoutCalculator $calculator,
    ) {
    }

    /**
     * @param list<int> $contentIds Child content element ids.
     *
     * @throws GridNotFound When the grid does not exist.
     */
    public function create(int $gridId, array $contentIds): GridPreviewData
    {
        $loaded = $this->source->load($gridId);
        if ($loaded === null) {
            throw GridNotFound::withId($gridId);
        }

        $row   = $loaded['grid'];
        $theme = $loaded['theme'];

        $columns = (int) $theme['columns'];
        if ($columns < 1) {
            $columns = self::DEFAULT_COLUMNS;
        }

        $gridSizes = is_array($row['sizes'] ?? null) ? array_values($row['sizes']) : [];
        // The theme sizes are already resolved against the bundle config. The sizes of the grid itself are no source.
        $sizes = $theme['sizes'];
        if ($sizes === []) {
            // Without any size Bootstrap's mobile first base applies: a single full width pseudo size.
            $sizes = [self::FALLBACK_SIZE];
        }

        $default = $theme['defaultSize'];
        if ($default === null || ! in_array($default, $sizes, true)) {
            $default = $sizes[0];
        }

        $definitions = [];
        foreach ($sizes as $size) {
            $raw = $row[$size . 'Size'] ?? null;
            if (! in_array($size, $gridSizes, true) || ! is_array($raw) || $raw === []) {
                continue;
            }

            $definitions[$size] = array_map($this->buildColumn(...), array_values($raw));
        }

        $layouts      = [];
        $sourceSize   = [];
        $definedSizes = [];
        $lastDefined  = null;

        foreach ($sizes as $size) {
            if (isset($definitions[$size])) {
                $lastDefined    = $size;
                $definedSizes[] = $size;
            }

            if ($lastDefined === null) {
                $sourceSize[$size] = $size;
                $layouts[$size]    = $this->fullWidth($contentIds, $columns);

                continue;
            }

            $sourceSize[$size] = $lastDefined;
            $layouts[$size]    = $this->calculator->place($definitions[$lastDefined], $contentIds, $columns);
        }

        return new GridPreviewData($columns, $sizes, $default, $definedSizes, $layouts, $sourceSize);
    }

    /**
     * @param list<int> $contentIds
     *
     * @return list<PlacedCell>
     */
    private function fullWidth(array $contentIds, int $columns): array
    {
        $column = new ColumnPreview($columns);
        $cells  = [];

        foreach ($contentIds as $index => $contentId) {
            $cells[] = new PlacedCell($contentId, 1, $columns, $index + 1, 0, false, $column);
        }

        return $cells;
    }

    /** @param array<string,mixed> $definition */
    private function buildColumn(array $definition): ColumnPreview
    {
        $width = $definition['width'] ?? null;
        if ($width === null || $width === '' || $width === 'equal') {
            $width = 'auto';
        } elseif ($width === 'null') {
            $width = 0;
        } elseif ($width !== 'variable' && $width !== 'auto') {
            $width = (int) $width;
        }

        $offset = $definition['offset'] ?? null;
        $offset = is_numeric($offset) ? (int) $offset : 0;

        $order = (int) ($definition['order'] ?? 0);

        $align = (string) ($definition['align'] ?? '');

        return new ColumnPreview(
            $width,
            $offset,
            $order !== 0 ? $order : null,
            in_array((string) ($definition['reset'] ?? ''), ['1', '2'], true),
            $align !== '' ? $align : null,
        );
    }
}
