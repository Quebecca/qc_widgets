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
namespace Qc\QcWidgets\Widgets\LastCreatedPages\Provider;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Qc\QcWidgets\Widgets\ListOfPagesProvider;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class LastCreatedPagesProviderImp extends ListOfPagesProvider
{
    public function __construct(
        string $table,
        string $orderField,
        int $limit,
        string $orderType
    )
    {
        parent::__construct($table,$orderField,$limit, $orderType);
        $tsConfigLimit = intval($this->userTS['qcWidgets.']['lastCreatedPages.']['limit'] ?? 0);
        if($tsConfigLimit && $tsConfigLimit > 0){
            $this->limit = $tsConfigLimit;
        }
    }

    /**
     * This function returns the array of records after rendering results from the database
     * @return array
     * @throws Exception
     */
    public function getItems(): array
    {
        $membersUid = [];
        // get groups
        $groupsUid = GeneralUtility::trimExplode(',', $GLOBALS['BE_USER']->user['usergroup']);
        // get uid of members using QueryBuilder instead of raw SQL
        foreach ($groupsUid as $groupUid){
            $queryBuilder = $this->generateQueryBuilder('be_users');
            $queryBuilder->getRestrictions()->removeAll();
            $rows = $queryBuilder
                ->select('uid')
                ->from('be_users')
                ->where(
                    $queryBuilder->expr()->inSet('usergroup', $queryBuilder->createNamedParameter($groupUid)),
                    $queryBuilder->expr()->eq('disable', 0),
                    $queryBuilder->expr()->eq('deleted', 0)
                )
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                if (!in_array($row['uid'], $membersUid)) {
                    $membersUid[] = $row['uid'];
                }
            }
        }

        if (empty($membersUid)) {
            return [];
        }

        $historyQueryBuilder = $this->generateQueryBuilder("sys_history");
        $historyConstraints = [
            $historyQueryBuilder->expr()->and(
                $historyQueryBuilder->expr()->eq('tablename', $historyQueryBuilder->createNamedParameter("pages")),
                $historyQueryBuilder->expr()->in('userid', $historyQueryBuilder->createNamedParameter($membersUid, ArrayParameterType::INTEGER)),
                $historyQueryBuilder->expr()->eq('actiontype', $historyQueryBuilder->createNamedParameter(RecordHistoryStore::ACTION_ADD, Connection::PARAM_INT))
            )
           ];
        $results = $this->getRecordHistoryByUser($historyQueryBuilder, $historyConstraints, $this->limit);

        $pagesUids = [];
        foreach ($results as $result){
            $pagesUids[] = $result['recuid'];
        }

        if (empty($pagesUids)) {
            return [];
        }

        // return results
        $queryBuilder = $this->generateQueryBuilder($this->table);
        $constraints = [
            $queryBuilder->expr()->and(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pagesUids, ArrayParameterType::INTEGER)),
                $queryBuilder->expr()->eq('t3ver_wsid', 0),
                $queryBuilder->expr()->eq('deleted', 0)
            )
        ];
        $result = $this->renderData($queryBuilder,$constraints);
        return $this->dataMap($result);
    }
}