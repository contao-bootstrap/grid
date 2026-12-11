<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\View;

/**
 * Keeps the rendered notice about the backend view extension until the list view template outputs it.
 */
final class BackendViewTeaser
{
    private string $html = '';

    public function show(string $html): void
    {
        $this->html = $html;
    }

    /** Returns the notice once, so it is never shown twice. */
    public function take(): string
    {
        $html       = $this->html;
        $this->html = '';

        return $html;
    }

    /** Drops a notice which was not shown, e.g. between requests of a long running process. */
    public function reset(): void
    {
        $this->html = '';
    }
}
