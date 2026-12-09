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

final class ModelGridPreviewSource implements GridPreviewSource
{
    public function __construct(private readonly RepositoryManager $repositories)
    {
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

        $theme = [
            'columns'     => null,
            'sizes'       => [],
            'defaultSize' => null,
        ];

        $themeModel = $this->repositories->getRepository(ThemeModel::class)->find((int) $model->pid);
        if ($themeModel instanceof ThemeModel) {
            $themeSizes = StringUtil::deserialize($themeModel->bs_grid_sizes, true);

            $theme['columns']     = $themeModel->bs_grid_columns;
            $theme['sizes']       = array_values(array_filter($themeSizes));
            $theme['defaultSize'] = $themeModel->bs_grid_default_size ?: null;
        }

        return ['grid' => $grid, 'theme' => $theme];
    }
}
