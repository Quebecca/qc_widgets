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

namespace Qc\QcWidgets\Widgets\ListOfMembers\Provider;

use Doctrine\DBAL\Exception;
use Qc\QcWidgets\Widgets\ListOfMembers\Provider\Entities\ListOfMemebers;
use Qc\QcWidgets\Widgets\ListOfMembers\Provider\Entities\Member;
use Qc\QcWidgets\Widgets\Provider;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ListOfMembersProviderImp extends Provider
{
    /**
     * @var string
     */
    const LANG_FILE = 'LLL:EXT:qc_widgets/Resources/Private/Language/Module/ListOfMembers/locallang.xlf:';

    /**
     * @var int
     */
    private int $numberOfUsers = 0;

    public function __construct(
        string $table,
        string $orderField,
        int $limit,
        string $orderType
    )
    {
        parent::__construct($table, $orderField, $limit, $orderType);
        // check if the current user is admin
        if ($GLOBALS['BE_USER']->isAdmin()) {
            $this->setWidgetTitle($this->localizationUtility->translate(self::LANG_FILE . 'listOfAdminsMembers'));
        } else {
            $this->setWidgetTitle($this->localizationUtility->translate(self::LANG_FILE . 'listOfMyTeamsMembers'));
        }
    }

    /**
     * This function returns the array of records after rendering results from the database
     * @return ListOfMemebers
     * @throws Exception
     */
    public function getItems(): ListOfMemebers
    {
        $users = [];
        $members = new ListOfMemebers();
        $members->setIsAdmin($GLOBALS['BE_USER']->isAdmin());

        if ($GLOBALS['BE_USER']->isAdmin()) {
            // if the current user is an admin, we return the list of admins
            $userData = $this->fetchUsers(['admin' => 1, 'disable' => 0]);
            $users[] = [
                'groupName' => '',
                'users' => $userData
            ];
        } else {
            // if the current user is not an admin, we return the users in the same groups as the current user
            $groupsUid = GeneralUtility::trimExplode(',', $GLOBALS['BE_USER']->user['usergroup'], true);
            $dontLookintoSubgroups = intval($this->userTS['qcWidgets.']['listOfmembers.']['dontLookintoSubgroups'] ?? 0);
            if ($dontLookintoSubgroups == 0) {
                $subgroups = [];
                foreach ($groupsUid as $groupUid) {
                    $subgroups = array_merge($subgroups, $this->getSubGroupsUid($groupUid));
                }
                $groupsUid = array_unique(array_merge($subgroups, $groupsUid));
            }

            foreach ($groupsUid as $groupUid) {
                if (empty($groupUid)) {
                    continue;
                }
                $groupName = $this->getGroupTitle((int)$groupUid);
                $userData = $this->fetchUsersByGroup((int)$groupUid);
                $users[] = [
                    'groupName' => $groupName,
                    'users' => $userData
                ];
            }
        }
        $members->setMembers($users);
        $members->setNumberOfMembers($this->numberOfUsers);
        return $members;
    }

    /**
     * Fetch the group title by uid
     * @throws Exception
     */
    protected function getGroupTitle(int $groupUid): string
    {
        $queryBuilder = $this->generateQueryBuilder('be_groups');
        $row = $queryBuilder
            ->select('title')
            ->from('be_groups')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($groupUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row['title'] ?? '';
    }

    /**
     * Fetch users matching given conditions (for admin listing)
     * @throws Exception
     */
    protected function fetchUsers(array $conditions): array
    {
        $queryBuilder = $this->generateQueryBuilder('be_users');
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->select('uid', 'username', 'realName', 'email', 'lastlogin')
            ->from('be_users')
            ->where($queryBuilder->expr()->eq('deleted', 0));

        foreach ($conditions as $field => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($field, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)));
        }

        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
        $users = [];
        foreach ($rows as $item) {
            $this->numberOfUsers++;
            $users[] = $this->memberMap($item);
        }
        return $users;
    }

    /**
     * Fetch users belonging to a specific group
     * @throws Exception
     */
    protected function fetchUsersByGroup(int $groupUid): array
    {
        $queryBuilder = $this->generateQueryBuilder('be_users');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('uid', 'username', 'realName', 'email', 'lastlogin')
            ->from('be_users')
            ->where(
                $queryBuilder->expr()->inSet('usergroup', $queryBuilder->createNamedParameter($groupUid)),
                $queryBuilder->expr()->eq('disable', 0),
                $queryBuilder->expr()->eq('deleted', 0)
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $users = [];
        foreach ($rows as $item) {
            $this->numberOfUsers++;
            $users[] = $this->memberMap($item);
        }
        return $users;
    }

    /**
     * This function return the subgroups of a group
     * @param string|int $groupUid
     * @return array
     * @throws Exception
     */
    public function getSubGroupsUid($groupUid): array
    {
        $queryBuilder = $this->generateQueryBuilder('be_groups');
        $result = $queryBuilder
            ->select('subgroup')
            ->from('be_groups')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter((int)$groupUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
        if (empty($result)) {
            return [];
        }
        return GeneralUtility::trimExplode(',', $result, true);
    }

    /**
     * @param array $data
     * @return Member
     */
    public function memberMap(array $data): Member
    {
        $member = new Member();
        $member->setUid($data['uid']);
        $member->setUsername($data['username']);
        $member->setRealName($data['realName']);
        $member->setEmail($data['email']);
        if ($data['lastlogin'] === 0) {
            $member->setLastLogin(
                $this->localizationUtility->translate(self::LANG_FILE . 'userHasNeverLoggedIn')
            );
        } else {
            $member->setLastLogin(date("Y-m-d H:i:s", $data['lastlogin']));
        }
        return $member;
    }
}
