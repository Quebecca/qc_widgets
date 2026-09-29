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

namespace Qc\QcWidgets\Widgets\NumberOfRecordsByContentType\Provider;

use Doctrine\DBAL\Exception;
use Qc\QcWidgets\Utility\QueryBuilderHelper;
use Qc\QcWidgets\Widgets\Provider;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Utility\DebugUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class NumberOfRecordsByContentTypeProviderImp extends Provider
{
    const NUMBER_OF_DAYS = 365;

    /**
     * @var int
     */
    protected int $totalRecordsByNumberOfDays = 0;

    /**
     * @var array
     */
    protected array $tablesConstraints = [];

    /**
     * @var int
     */
    protected int $last24h = 0;

    /**
     * @var int
     */
    protected int $numberOfDaysSec = 0;

    public function __construct(string $table, string $orderField, int $limit, string $orderType, ?LocalizationUtility $localizationUtility = null)
    {
        parent::__construct($table, $orderField, $limit, $orderType, $localizationUtility);

        $this->last24h = strtotime(date('Y-m-d', strtotime('-1 day')));
        $this->totalRecordsByNumberOfDays = $this->getTsConfig('columns', 'totalRecordsByNumberOfDays')
            ? intval($this->getTsConfig('columns', 'totalRecordsByNumberOfDays'))
            : self::NUMBER_OF_DAYS;
        $this->numberOfDaysSec = strtotime("-{$this->totalRecordsByNumberOfDays} day");
    }

    /**
     * This function is used to return data to the widget
     * @throws Exception
     */
    public function getItems(): array
    {
        $tables = GeneralUtility::trimExplode(',', $this->getTsConfig('', 'fromTable'), true);
        $data = [];

        foreach ($tables as $table) {
            if (!QueryBuilderHelper::tableExists($table)) {
                continue;
            }
            $columns = $this->getAvailableColumns($table);

            // totalRecords
            if (isset($columns['totalRecords'])) {
                $userOption = $this->getTsConfig('columns', 'totalRecords') != null
                    ? intval($this->getTsConfig('columns', 'totalRecords'))
                    : 1;
                if ($userOption) {
                    $data[$table]['totalRecords'] = $this->countRecords($table, []);
                }
            }

            // totalRecordsForTheLast24h
            $dateColumn = $this->getDateColumn($table, $columns);
            if ($dateColumn !== null) {
                $userOption = $this->getTsConfig('columns', 'totalRecordsForTheLast24h') != null
                    ? intval($this->getTsConfig('columns', 'totalRecordsForTheLast24h'))
                    : 1;
                if ($userOption) {
                    $data[$table]['totalRecordsForTheLast24h'] = $this->countRecordsWithDateConstraint(
                        $table, $dateColumn, $this->last24h
                    );
                }
            }

            // totalRecordsByNumberOfDays
            if ($dateColumn !== null) {
                $userOption = $this->getTsConfig('columns', 'totalRecordsByNumberOfDays') != null
                    ? intval($this->getTsConfig('columns', 'totalRecordsByNumberOfDays'))
                    : $this->numberOfDaysSec;
                if ($userOption >= 1) {
                    $data[$table]['totalRecordsByNumberOfDays'] = $this->countRecordsWithDateConstraint(
                        $table, $dateColumn, $this->numberOfDaysSec
                    );
                }
            }
        }
        return $data;
    }

    /**
     * Get the available date column for the table (crdate or createdon)
     */
    protected function getDateColumn(string $table, array $columns): ?string
    {
        if (in_array('crdate', $columns)) {
            return 'crdate';
        }
        if (in_array('createdon', $columns)) {
            return 'createdon';
        }
        return null;
    }

    /**
     * Get available column names for the given table
     * @throws Exception
     */
    protected function getAvailableColumns(string $table): array
    {
        $columnNames = QueryBuilderHelper::getAvailableColumns($table);
        // Add virtual 'totalRecords' marker
        $columnNames[] = 'totalRecords';
        return $columnNames;
    }

    /**
     * Count records with optional additional constraints from TSconfig.
     * Delegates the generic counting to QueryBuilderHelper and only keeps
     * the widget specific filter constraints here.
     * @throws Exception
     */
    protected function countRecords(string $tableName, array $additionalConstraints): int
    {
        $additionalConstraints[] = fn(QueryBuilder $queryBuilder) => $this->applyFilterConstraints($queryBuilder, $tableName);

        return QueryBuilderHelper::countRecords($tableName, $additionalConstraints);
    }

    /**
     * Count records where date column is greater than the given timestamp
     * @throws Exception
     */
    protected function countRecordsWithDateConstraint(string $tableName, string $dateColumn, int $sinceTimestamp): int
    {
        return QueryBuilderHelper::countRecordsWithDateConstraint(
            $tableName,
            $dateColumn,
            $sinceTimestamp,
            [fn(QueryBuilder $queryBuilder) => $this->applyFilterConstraints($queryBuilder, $tableName)]
        );
    }

    /**
     * Apply TSconfig-based filter constraints (disabled, hidden, deleted).
     * Returns a composite expression so it can be plugged into the shared
     * QueryBuilderHelper::countRecords() as a constraint.
     * @throws Exception
     */
    protected function applyFilterConstraints(QueryBuilder $queryBuilder, string $tableName)
    {
        // Read this widget's TSconfig flags (default: exclude) and let the
        // shared helper build the actual column-aware expressions. Deleted
        // records are always excluded.
        $excludeDisabled = $this->getTsConfig('filter', 'excludeDisabledItems') != null
            ? (bool)intval($this->getTsConfig('filter', 'excludeDisabledItems'))
            : true;
        $excludeHidden = $this->getTsConfig('filter', 'excludeHiddenItems') != null
            ? (bool)intval($this->getTsConfig('filter', 'excludeHiddenItems'))
            : true;

        return QueryBuilderHelper::buildFilterConstraints(
            $queryBuilder,
            $tableName,
            $excludeDisabled,
            $excludeHidden,
            true
        );
    }

    /**
     * This function is used to get tsconfig option
     * @param string $optionType
     * @param string $tsConfigName
     * @return mixed
     */
    public function getTsConfig(string $optionType, string $tsConfigName)
    {
        $tsconfig = $this->getBackendUser()->getTSConfig()['mod.']['qcWidgets.']['numberOfRecordsByType.'] ?? [];
        if ($optionType !== '') {
            return $tsconfig[$optionType . '.'][$tsConfigName] ?? null;
        }
        return $tsconfig[$tsConfigName] ?? null;
    }

    /**
     * @return int
     */
    public function getTotalRecordsByNumberOfDays(): int
    {
        return $this->totalRecordsByNumberOfDays;
    }
}
