<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

use Override;

use function in_array;

/**
 * Resolves the preview size from the bundle configuration and falls back to the theme default size.
 */
final class ConfiguredPreviewSizeResolver implements PreviewSizeResolver
{
    /** @param string|null $size The configured preview size, null to use the theme default size */
    public function __construct(private readonly string|null $size = null)
    {
    }

    /** {@inheritDoc} */
    #[Override]
    public function resolve(string $themeDefault, array $availableSizes): string
    {
        if ($this->size !== null && in_array($this->size, $availableSizes, true)) {
            return $this->size;
        }

        return $themeDefault;
    }
}
