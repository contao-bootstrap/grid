<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\View;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Provides the Twig function `bs_backend_view_teaser` which outputs the notice about the backend view extension.
 */
final class BackendViewTeaserExtension extends AbstractExtension
{
    public function __construct(private readonly BackendViewTeaser $teaser)
    {
    }

    /** {@inheritDoc} */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('bs_backend_view_teaser', $this->teaser->take(...), ['is_safe' => ['html']]),
        ];
    }
}
