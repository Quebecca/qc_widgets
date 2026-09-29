<?php

/***
 *
 * This file is part of Qc Widgets project.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 *  (c) 2022 <techno@quebec.ca>
 *
 ***/

namespace Qc\QcWidgets\Utility;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Shared helper for building and running generic QueryBuilder operations
 * so the same low level DB logic can be reused across widgets/providers.
 */
class QueryBuilderHelper
{
    /**
     * Build a fresh QueryBuilder for the given table.
     */
    public static function generateQueryBuilder(string $tableName): QueryBuilder
    {
        $connectionPool = GeneralUtility::makeInstance(ConnectionPool::class);
        return $connectionPool->getQueryBuilderForTable($tableName);
    }

    /**
     * Generic record counter.
     *
     * Counts the rows of $tableName, optionally applying a list of additional
     * constraints. Each constraint can either be a raw where expression
     * (string) or a callable that receives the QueryBuilder and returns an
     * expression, which lets callers use named parameters safely.
     *
     * @param string $tableName            Table to count records from
     * @param array  $additionalConstraints List of string expressions or
     *                                       callables (fn(QueryBuilder): mixed)
     * @param bool   $removeRestrictions    Whether to remove default restrictions
     * @throws Exception
     */
    public static function countRecords(
        string $tableName,
        array $additionalConstraints = [],
        bool $removeRestrictions = true
    ): int {
        $queryBuilder = self::generateQueryBuilder($tableName);

        if ($removeRestrictions) {
            $queryBuilder->getRestrictions()->removeAll();
        }

        $queryBuilder->count('*')->from($tableName);

        foreach ($additionalConstraints as $constraint) {
            $queryBuilder->andWhere(
                is_callable($constraint) ? $constraint($queryBuilder) : $constraint
            );
        }

        return (int)$queryBuilder->executeQuery()->fetchOne();
    }

    /**
     * Get the available column names for the given table.
     *
     * @return string[]
     * @throws Exception
     */
    public static function getAvailableColumns(string $tableName): array
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable($tableName);
        $tableColumns = $connection->createSchemaManager()
            ->introspectTableByQuotedName($tableName)
            ->getColumns();

        $columnNames = [];
        foreach ($tableColumns as $column) {
            $columnNames[] = $column->getName();
        }
        return $columnNames;
    }

    /**
     * Check if a table exists in the database.
     * @throws Exception
     */
    public static function tableExists(string $tableName): bool
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable($tableName);
        return $connection->createSchemaManager()->tablesExist([$tableName]);
    }

    /**
     * Build a composite AND expression that filters out disabled, hidden and/or
     * deleted records, depending on which columns actually exist on the table.
     *
     * This is the generic, TSconfig agnostic part of a widget filter: callers
     * decide (e.g. from their own TSconfig) whether each exclusion applies and
     * pass simple booleans. The result can be plugged straight into
     * countRecords()/countRecordsWithDateConstraint() as a constraint.
     *
     * Returns a CompositeExpression when at least one filter applies, or the
     * string '1=1' when nothing needs filtering (keeps the query valid).
     *
     * @return \TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression|string
     * @throws Exception
     */
    public static function buildFilterConstraints(
        QueryBuilder $queryBuilder,
        string $tableName,
        bool $excludeDisabled = true,
        bool $excludeHidden = true,
        bool $excludeDeleted = true
    ) {
        $columns = self::getAvailableColumns($tableName);
        $expressions = [];

        // excludeDisabledItems (column may be named 'disabled' or 'disable')
        if ($excludeDisabled) {
            if (in_array('disabled', $columns, true)) {
                $expressions[] = $queryBuilder->expr()->eq('disabled', 0);
            } elseif (in_array('disable', $columns, true)) {
                $expressions[] = $queryBuilder->expr()->eq('disable', 0);
            }
        }

        // excludeHiddenItems
        if ($excludeHidden && in_array('hidden', $columns, true)) {
            $expressions[] = $queryBuilder->expr()->eq('hidden', 0);
        }

        // excludeDeleted
        if ($excludeDeleted && in_array('deleted', $columns, true)) {
            $expressions[] = $queryBuilder->expr()->eq('deleted', 0);
        }

        return $expressions === []
            ? '1=1'
            : $queryBuilder->expr()->and(...$expressions);
    }
}
