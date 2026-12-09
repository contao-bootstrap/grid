<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Component\ContentElement;

use Contao\CoreBundle\Fragment\Reference\ContentElementReference;
use ContaoBootstrap\Core\Preview\PreviewMode;
use ContaoBootstrap\Core\Preview\PreviewSizeResolver;
use ContaoBootstrap\Grid\Preview\GridLayoutCalculator;
use ContaoBootstrap\Grid\Preview\GridPreviewDataFactory;
use ContaoBootstrap\Grid\Preview\GridPreviewSource;
use ContaoBootstrap\Grid\Preview\GridSchemaBuilder;
use PHPUnit\Framework\TestCase;

/** Tests the backend preparation used by the grid wrapper controller. */
final class GridWrapperElementControllerTest extends TestCase
{
    public function testPassesCellsForResolvedSize(): void
    {
        $vars = $this->builder(
            ['sizes' => ['xs', 'lg'], 'xsSize' => [$this->col('12')], 'lgSize' => [$this->col('6'), $this->col('6')]],
            'lg',
        )->build(1, [$this->fragment(10), $this->fragment(11)]);

        self::assertNotNull($vars);
        self::assertSame('lg', $vars['preview_size']);
        self::assertSame('lg', $vars['preview_source_size']);
        self::assertSame($vars['preview']->layouts['lg'], $vars['preview_cells']);
        self::assertCount(2, $vars['preview_cells']);
        self::assertSame([10, 11], array_keys($vars['fragments_by_id']));
        self::assertFalse($vars['preview_error']);
        self::assertTrue($vars['preview_interactive']);
    }

    public function testRendersErrorWhenGridMissing(): void
    {
        $source = $this->createStub(GridPreviewSource::class);
        $source->method('load')->willReturn(null);

        $vars = (new GridSchemaBuilder(
            new GridPreviewDataFactory($source, new GridLayoutCalculator()),
            $this->resolver('xs'),
            $this->mode(true),
        ))->build(1, []);

        self::assertNotNull($vars);
        self::assertTrue($vars['preview_error']);
        self::assertNull($vars['preview']);
        self::assertSame([], $vars['preview_cells']);
    }

    public function testShowsInheritedLayoutForUndefinedDefaultSize(): void
    {
        $vars = $this->builder(
            ['sizes' => ['xs', 'md'], 'xsSize' => [$this->col('12')], 'mdSize' => [$this->col('7'), $this->col('5')]],
            'lg',
        )->build(1, [$this->fragment(10), $this->fragment(11)]);

        self::assertNotNull($vars);
        self::assertSame('lg', $vars['preview_size']);
        self::assertSame('md', $vars['preview_source_size']);
        self::assertSame($vars['preview']->layouts['lg'], $vars['preview_cells']);
        self::assertSame([7, 5], array_map(static fn ($c): int => $c->span, $vars['preview_cells']));
    }

    public function testSkipsSchemaWhenDisabled(): void
    {
        $source = $this->createMock(GridPreviewSource::class);
        $source->expects(self::never())->method('load');

        $builder = new GridSchemaBuilder(
            new GridPreviewDataFactory($source, new GridLayoutCalculator()),
            $this->resolver('xs'),
            $this->mode(false),
        );

        self::assertNull($builder->build(1, []));
    }

    /** @param array<string,mixed> $grid */
    private function builder(array $grid, string $resolved): GridSchemaBuilder
    {
        $source = $this->createStub(GridPreviewSource::class);
        $source->method('load')->willReturn([
            'grid' => $grid,
            'theme' => ['columns' => 12, 'sizes' => ['xs', 'sm', 'md', 'lg'], 'defaultSize' => 'lg'],
        ]);

        return new GridSchemaBuilder(
            new GridPreviewDataFactory($source, new GridLayoutCalculator()),
            $this->resolver($resolved),
            $this->mode(true),
        );
    }

    private function resolver(string $size): PreviewSizeResolver
    {
        $resolver = $this->createStub(PreviewSizeResolver::class);
        $resolver->method('resolve')->willReturn($size);

        return $resolver;
    }

    private function mode(bool $schema): PreviewMode
    {
        $mode = $this->createStub(PreviewMode::class);
        $mode->method('isSchemaEnabled')->willReturn($schema);
        $mode->method('isInteractive')->willReturn(true);

        return $mode;
    }

    private function fragment(int $id): ContentElementReference
    {
        return new class ($id) extends ContentElementReference {
            public function __construct(private readonly int $id)
            {
            }

            public function getContentModel(): int
            {
                return $this->id;
            }
        };
    }

    /** @return array<string,string> */
    private function col(string $width): array
    {
        return ['width' => $width, 'offset' => '', 'order' => '', 'align' => '', 'reset' => '', 'class' => ''];
    }
}
