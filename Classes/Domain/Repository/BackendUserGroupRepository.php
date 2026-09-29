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

namespace Qc\QcWidgets\Domain\Repository;

use Doctrine\DBAL\Exception;
use Qc\QcWidgets\Utility\QueryBuilderHelper;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Centralizes read access to the be_groups table so the widget providers
 * do not each build their own QueryBuilder queries against it.
 */
class BackendUserGroupRepository
{
    /**
     * Table handled by this repository.
     */
    protected const TABLE = 'be_groups';

    /**
     * Fetch the title of a group by its uid.
     *
     * @throws Exception
     */
    public function findTitle(int $groupUid): string
    {
        $queryBuilder = QueryBuilderHelper::generateQueryBuilder(self::TABLE);
        $row = $queryBuilder
            ->select('title')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter($groupUid, Connection::PARAM_INT)
                )
            )
            ->executeQuery()
            ->fetchAssociative();

        return $row['title'] ?? '';
    }

    /**
     * Fetch the uids of the direct subgroups of a group.
     *
     * @param int|string $groupUid
     * @return string[]
     * @throws Exception
     */
    public function findSubGroupUids($groupUid): array
    {
        $queryBuilder = QueryBuilderHelper::generateQueryBuilder(self::TABLE);
        $result = $queryBuilder
            ->select('subgroup')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter((int)$groupUid, Connection::PARAM_INT)
                )
            )
            ->executeQuery()
            ->fetchOne();

        if (empty($result)) {
            return [];
        }

        return GeneralUtility::trimExplode(',', $result, true);
    }
}
