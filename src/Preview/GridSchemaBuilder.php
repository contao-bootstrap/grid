<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

use Contao\CoreBundle\Fragment\Reference\ContentElementReference;
use ContaoBootstrap\Core\Preview\PreviewMode;
use ContaoBootstrap\Core\Preview\PreviewSizeResolver;
use ContaoBootstrap\Grid\Exception\GridNotFound;

use function array_keys;
use function array_values;
use function is_int;

/**
 * Prepares the template variables of the static grid schema in the backend.
 */
final class GridSchemaBuilder
{
    public function __construct(
        private readonly GridPreviewDataFactory $factory,
        private readonly PreviewSizeResolver $sizeResolver,
        private readonly PreviewMode $mode,
    ) {
    }

    /**
     * @param list<ContentElementReference> $fragments
     *
     * @return array{
     *     preview: GridPreviewData|null,
     *     preview_size: string,
     *     preview_source_size: string,
     *     preview_cells: list<PlacedCell>,
     *     fragments_by_id: array<int, ContentElementReference>,
     *     preview_interactive: bool,
     *     preview_error: bool
     * }|null Null if the schema preview is disabled.
     */
    public function build(int $gridId, array $fragments): array|null
    {
        if (! $this->mode->isSchemaEnabled()) {
            return null;
        }

        $byId = [];
        foreach ($fragments as $fragment) {
            $model     = $fragment->getContentModel();
            $contentId = is_int($model) ? $model : (int) $model->id;

            $byId[$contentId] = $fragment;
        }

        try {
            $preview = $this->factory->create($gridId, array_keys($byId));
        } catch (GridNotFound) {
            return [
                'preview'             => null,
                'preview_size'        => '',
                'preview_source_size' => '',
                'preview_cells'       => [],
                'fragments_by_id'     => $byId,
                'preview_interactive' => $this->mode->isInteractive(),
                'preview_error'       => true,
            ];
        }

        $size = $this->sizeResolver->resolve($preview->defaultSize, $preview->sizes);

        return [
            'preview'             => $preview,
            'preview_size'        => $size,
            'preview_source_size' => $preview->sourceSize[$size] ?? $size,
            'preview_cells'       => array_values($preview->layouts[$size] ?? []),
            'fragments_by_id'     => $byId,
            'preview_interactive' => $this->mode->isInteractive(),
            'preview_error'       => false,
        ];
    }
}
