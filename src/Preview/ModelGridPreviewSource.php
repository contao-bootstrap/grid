<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Preview;

use Contao\StringUtil;
use Contao\ThemeModel;
use ContaoBootstrap\Grid\Model\GridModel;
use Netzmacht\Contao\Toolkit\Data\Model\RepositoryManager;
use Override;

use function array_filter;
use function array_values;
use function is_array;
use function is_int;
use function is_string;

final class ModelGridPreviewSource implements GridPreviewSource
{
    /** @param array<string,mixed> $config The `contao_bootstrap.config` bundle configuration. */
    public function __construct(
        private readonly RepositoryManager $repositories,
        private readonly array $config = [],
    ) {
    }

    /** {@inheritDoc} */
    #[Override]
    public function load(int $gridId): array|null
    {
        $model = $this->repositories->getRepository(GridModel::class)->find($gridId);
        if (! $model instanceof GridModel) {
            return null;
        }

        $grid  = $model->row();
        $sizes = array_values(array_filter(StringUtil::deserialize($model->sizes, true)));

        $grid['sizes'] = $sizes;
        foreach ($sizes as $size) {
            $field        = $size . 'Size';
            $grid[$field] = array_values(StringUtil::deserialize($grid[$field] ?? null, true));
        }

        $themeModel = $this->repositories->getRepository(ThemeModel::class)->find((int) $model->pid);

        return [
            'grid'  => $grid,
            'theme' => $this->resolveTheme($themeModel instanceof ThemeModel ? $themeModel->row() : []),
        ];
    }

    /**
     * Resolves the theme settings with the same fallback chain as the frontend: theme value, otherwise bundle config.
     *
     * @param array<string,mixed> $themeRow Raw theme row, empty if the theme does not exist.
     *
     * @return array{columns: int|string|null, sizes: list<string>, defaultSize: string|null}
     */
    public function resolveTheme(array $themeRow): array
    {
        $themeSizes = array_values(array_filter(StringUtil::deserialize($themeRow['bs_grid_sizes'] ?? null, true)));

        $configSizes = $this->configValue('sizes');
        $configSizes = is_array($configSizes) ? array_values(array_filter($configSizes)) : [];

        $default = $themeRow['bs_grid_default_size'] ?? null;
        if ($default === null || $default === '') {
            $default = $this->configValue('default_size');
        }

        $columns = $themeRow['bs_grid_columns'] ?? null;
        if ($columns === null || $columns === '' || $columns === '0' || $columns === 0) {
            $columns = $this->configValue('columns');
        }

        return [
            'columns'     => is_int($columns) || is_string($columns) ? $columns : null,
            'sizes'       => $themeSizes !== [] ? $themeSizes : $configSizes,
            'defaultSize' => is_string($default) && $default !== '' ? $default : null,
        ];
    }

    private function configValue(string $key): mixed
    {
        $grid = $this->config['grid'] ?? null;

        return is_array($grid) ? ($grid[$key] ?? null) : null;
    }
}
