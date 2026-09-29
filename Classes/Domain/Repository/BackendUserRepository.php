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

/**
 * Centralizes read access to the be_users table so the widget providers
 * do not each build their own QueryBuilder queries against it.
 */
class BackendUserRepository
{
    /**
     * Table handled by this repository.
     */
    protected const TABLE = 'be_users';

    /**
     * Default columns returned for a "member" style listing.
     *
     * @var string[]
     */
    protected const MEMBER_FIELDS = ['uid', 'username', 'realName', 'email', 'lastlogin'];

    /**
     * Fetch active (not disabled, not deleted) users belonging to a group.
     *
     * @param int      $groupUid Group uid to look up in the usergroup set
     * @param string[] $fields   Columns to select
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    public function findActiveUsersByGroup(int $groupUid, array $fields = self::MEMBER_FIELDS): array
    {
        $queryBuilder = QueryBuilderHelper::generateQueryBuilder(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select(...$fields)
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->inSet('usergroup', $queryBuilder->createNamedParameter($groupUid)),
                $queryBuilder->expr()->eq('disable', 0),
                $queryBuilder->expr()->eq('deleted', 0)
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Fetch the uids of active users belonging to a group.
     *
     * @param int|string $groupUid Group uid to look up in the usergroup set
     * @return int[]
     * @throws Exception
     */
    public function findActiveUserUidsByGroup($groupUid): array
    {
        $rows = $this->findActiveUsersByGroup((int)$groupUid, ['uid']);

        return array_map(static fn(array $row) => (int)$row['uid'], $rows);
    }

    /**
     * Fetch not-deleted users matching a set of equality conditions.
     * Intended for the admin listing (e.g. ['admin' => 1, 'disable' => 0]).
     *
     * @param array<string, int> $conditions Field => value equality constraints
     * @param string[]           $fields     Columns to select
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    public function findUsersByConditions(array $conditions, array $fields = self::MEMBER_FIELDS): array
    {
        $queryBuilder = QueryBuilderHelper::generateQueryBuilder(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder
            ->select(...$fields)
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('deleted', 0));

        foreach ($conditions as $field => $value) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    $field,
                    $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)
                )
            );
        }

        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }
}
