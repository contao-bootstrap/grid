<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Preview;

use ContaoBootstrap\Grid\Exception\GridNotFound;
use ContaoBootstrap\Grid\Preview\GridLayoutCalculator;
use ContaoBootstrap\Grid\Preview\GridPreviewDataFactory;
use ContaoBootstrap\Grid\Preview\GridPreviewSource;
use ContaoBootstrap\Grid\Preview\PlacedCell;
use PHPUnit\Framework\TestCase;

use function array_map;

final class GridPreviewDataFactoryTest extends TestCase
{
    public function testUsesThemeSizesAndColumnFallback(): void
    {
        $data = $this->factory(
            ['sizes' => ['md'], 'mdSize' => [$this->col('6'), $this->col('6')]],
            ['columns' => null, 'sizes' => ['xs', 'md', '3xl'], 'defaultSize' => null],
        )->create(1, [1, 2]);

        self::assertSame(12, $data->columns);
        self::assertSame(['xs', 'md', '3xl'], $data->sizes);
        self::assertSame('xs', $data->defaultSize);
        self::assertSame(['md'], $data->definedSizes);
        self::assertSame(['xs' => 'xs', 'md' => 'md', '3xl' => 'md'], $data->sourceSize);
        self::assertSame([12, 12], $this->spans($data->layouts['xs']));
        self::assertSame([6, 6], $this->spans($data->layouts['3xl']));
    }

    public function testFallsBackToFullWidthPseudoSizeWithoutAnySize(): void
    {
        $data = $this->factory(
            ['sizes' => []],
            ['columns' => 12, 'sizes' => [], 'defaultSize' => null],
        )->create(1, [1, 2]);

        self::assertSame(['xs'], $data->sizes);
        self::assertSame('xs', $data->defaultSize);
        self::assertSame([], $data->definedSizes);
        self::assertSame([12, 12], $this->spans($data->layouts['xs']));
    }

    public function testDoesNotFallBackToTheSizesOfTheGrid(): void
    {
        $data = $this->factory(
            ['sizes' => ['md'], 'mdSize' => [$this->col('6'), $this->col('6')]],
            ['columns' => 12, 'sizes' => [], 'defaultSize' => null],
        )->create(1, [1, 2]);

        self::assertSame(['xs'], $data->sizes);
        self::assertSame([], $data->definedSizes);
    }

    public function testGridWithOnlyXsInheritsFromXsAtLargerSize(): void
    {
        $data = $this->factory(
            ['sizes' => ['xs'], 'xsSize' => [$this->col('6'), $this->col('6')]],
            ['columns' => 12, 'sizes' => ['xs', 'sm', 'md', 'lg', 'xl', 'xxl'], 'defaultSize' => 'lg'],
        )->create(1, [1, 2]);

        self::assertSame('lg', $data->defaultSize);
        self::assertSame('xs', $data->sourceSize['lg']);
        self::assertSame([6, 6], $this->spans($data->layouts['lg']));
    }

    public function testUndefinedDefaultSizeUsesNextSmallerDefinition(): void
    {
        $data = $this->factory(
            [
                'sizes' => ['xs', 'md'],
                'xsSize' => [$this->col('12'), $this->col('12')],
                'mdSize' => [$this->col('7'), $this->col('5')],
            ],
            ['columns' => '12', 'sizes' => ['xs', 'sm', 'md', 'lg', 'xl'], 'defaultSize' => 'lg'],
        )->create(1, [1, 2]);

        self::assertSame('lg', $data->defaultSize);
        self::assertSame('md', $data->sourceSize['lg']);
        self::assertSame('xs', $data->sourceSize['sm']);
        self::assertSame([1, 8], array_map(static fn (PlacedCell $c): int => $c->start, $data->layouts['lg']));
        self::assertSame([7, 5], $this->spans($data->layouts['lg']));
        self::assertEquals($data->layouts['md'], $data->layouts['lg']);
    }

    public function testSizesBelowFirstDefinitionAreFullWidth(): void
    {
        $data = $this->factory(
            ['sizes' => ['md'], 'mdSize' => [$this->col('4'), $this->col('8')]],
            ['columns' => 12, 'sizes' => ['xs', 'sm', 'md'], 'defaultSize' => 'md'],
        )->create(1, [1, 2, 3]);

        self::assertSame([12, 12, 12], $this->spans($data->layouts['xs']));
        self::assertSame([12, 12, 12], $this->spans($data->layouts['sm']));
        self::assertSame([1, 2, 3], array_map(static fn (PlacedCell $c): int => $c->row, $data->layouts['xs']));
    }

    public function testConvertsColumnDefinitions(): void
    {
        $data = $this->factory(
            [
                'sizes' => ['xs'],
                'xsSize' => [
                    ['width' => 'variable', 'offset' => 'null', 'order' => '', 'align' => '', 'reset' => ''],
                    ['width' => 'equal', 'offset' => '2', 'order' => '3', 'align' => 'end', 'reset' => '2'],
                    ['width' => 'null', 'offset' => '', 'order' => '', 'align' => '', 'reset' => '1'],
                ],
            ],
            ['columns' => 12, 'sizes' => ['xs'], 'defaultSize' => 'xs'],
        )->create(1, [1, 2, 3]);

        $columns = array_map(static fn (PlacedCell $c) => $c->column, $data->layouts['xs']);

        self::assertSame('variable', $columns[0]->width);
        self::assertSame(0, $columns[0]->offset);
        self::assertNull($columns[0]->order);
        self::assertSame('auto', $columns[2]->width);
        self::assertSame(2, $columns[2]->offset);
        self::assertSame(3, $columns[2]->order);
        self::assertSame('end', $columns[2]->align);
        self::assertTrue($columns[2]->reset);
        self::assertSame(0, $columns[1]->width);
        self::assertTrue($columns[1]->reset);
    }

    public function testThrowsIfGridDoesNotExist(): void
    {
        $source = $this->createStub(GridPreviewSource::class);
        $source->method('load')->willReturn(null);

        $this->expectException(GridNotFound::class);

        (new GridPreviewDataFactory($source, new GridLayoutCalculator()))->create(5, []);
    }

    /**
     * @param array<string,mixed>                                                                  $grid
     * @param array{columns: int|string|null, sizes: list<string>, defaultSize: string|null} $theme
     */
    private function factory(array $grid, array $theme): GridPreviewDataFactory
    {
        $source = $this->createStub(GridPreviewSource::class);
        $source->method('load')->willReturn(['grid' => $grid, 'theme' => $theme]);

        return new GridPreviewDataFactory($source, new GridLayoutCalculator());
    }

    /** @return array<string,string> */
    private function col(string $width): array
    {
        return ['width' => $width, 'offset' => '', 'order' => '', 'align' => '', 'reset' => '', 'class' => ''];
    }

    /**
     * @param list<PlacedCell> $cells
     *
     * @return list<int>
     */
    private function spans(array $cells): array
    {
        return array_map(static fn (PlacedCell $c): int => $c->span, $cells);
    }
}
