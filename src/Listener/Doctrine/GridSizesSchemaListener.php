<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Listener\Doctrine;

use Contao\StringUtil;
use ContaoBootstrap\Core\Environment;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

use function array_keys;
use function array_push;
use function array_values;
use function is_string;
use function str_ends_with;
use function strtolower;

/**
 * Adds the dynamic grid size columns to the database schema.
 *
 * The size columns depend on the configured grid sizes and the sizes defined in the themes. Contao compares the
 * database against the cached DCA extract. If this extract was created before the grid table existed, it lacks the
 * size columns and the database update would drop them again and again. Adding them to the schema directly makes the
 * schema independent of the state of the DCA extract cache.
 *
 * Existing size columns are kept to prevent data loss.
 */
final class GridSizesSchemaListener
{
    private const TABLE = 'tl_bs_grid';

    public function __construct(private readonly Connection $connection, private readonly Environment $environment)
    {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $schema = $event->getSchema();
        if (! $schema->hasTable(self::TABLE)) {
            return;
        }

        $table = $schema->getTable(self::TABLE);

        foreach ($this->getColumnNames() as $columnName) {
            if ($table->hasColumn($columnName)) {
                continue;
            }

            $table->addColumn(
                $columnName,
                Types::BLOB,
                ['notnull' => false, 'length' => AbstractMySQLPlatform::LENGTH_LIMIT_BLOB],
            );
        }
    }

    /**
     * Get the names of all size columns, the existing and the configured ones.
     *
     * @return list<string>
     */
    private function getColumnNames(): array
    {
        $columnNames = [];

        foreach ($this->getSizes() as $size) {
            $columnNames[strtolower($size . 'Size')] = $size . 'Size';
        }

        // Column names are compared case-insensitively, so the lower cased name of an existing column is sufficient.
        foreach ($this->getExistingColumnNames() as $columnName) {
            $columnNames[$columnName] ??= $columnName;
        }

        return array_values($columnNames);
    }

    /**
     * Get the lower cased names of the size columns which already exist in the database.
     *
     * @return list<string>
     */
    private function getExistingColumnNames(): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        if (! $schemaManager->tablesExist([self::TABLE])) {
            return [];
        }

        $columnNames = [];

        foreach (array_keys($schemaManager->listTableColumns(self::TABLE)) as $columnName) {
            $columnName = strtolower($columnName);
            if (! str_ends_with($columnName, 'size') || $columnName === 'size') {
                continue;
            }

            $columnNames[] = $columnName;
        }

        return $columnNames;
    }

    /**
     * Get all configured sizes.
     *
     * @return list<string>
     */
    private function getSizes(): array
    {
        $sizes = [];

        foreach ((array) $this->environment->getConfig()->get(['grid', 'sizes'], []) as $size) {
            if (! is_string($size) || $size === '') {
                continue;
            }

            $sizes[] = $size;
        }

        foreach ($this->getThemeSizes() as $size) {
            if (! is_string($size) || $size === '') {
                continue;
            }

            $sizes[] = $size;
        }

        return $sizes;
    }

    /**
     * Get the sizes defined in the themes.
     *
     * @return list<mixed>
     */
    private function getThemeSizes(): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        if (! $schemaManager->tablesExist(['tl_theme'])) {
            return [];
        }

        $columns = $schemaManager->listTableColumns('tl_theme');
        if (! isset($columns['bs_grid_sizes'])) {
            return [];
        }

        $sizes = [];

        foreach ($this->connection->executeQuery('SELECT bs_grid_sizes FROM tl_theme')->fetchFirstColumn() as $value) {
            array_push($sizes, ...array_values(StringUtil::deserialize($value, true)));
        }

        return $sizes;
    }
}
