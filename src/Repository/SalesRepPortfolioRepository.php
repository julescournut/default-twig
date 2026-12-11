<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BackOfficeDefaultTwigBundle\Repository;

use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Admin;
use Thelia\Model\AdminQuery;
use Thelia\Model\CompanyQuery;
use Thelia\Model\CustomerQuery;
use Thelia\Model\SalesRepPortfolioQuery;

/**
 * The reads of the portfolio tab of an administrator: one bounded page of assignments, and the
 * names of what they point at, one query per kind for the whole page.
 */
final readonly class SalesRepPortfolioRepository
{
    public const PAGE_SIZE = 20;

    public function findAdministrator(int $administratorId): ?Admin
    {
        return AdminQuery::create()->findPk($administratorId);
    }

    /**
     * @return array{rows: list<array{id: int, customer_id: ?int, customer_group_id: ?int, company_id: ?int}>, total: int, page: int, lastPage: int}
     */
    public function page(int $administratorId, int $page): array
    {
        $total = SalesRepPortfolioQuery::create()->filterByAdminId($administratorId)->count();
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $lastPage);

        $found = SalesRepPortfolioQuery::create()
            ->filterByAdminId($administratorId)
            ->orderById(Criteria::DESC)
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->limit(self::PAGE_SIZE)
            ->find();

        $rows = [];
        foreach ($found as $assignment) {
            $rows[] = [
                'id' => (int) $assignment->getId(),
                'customer_id' => null === $assignment->getCustomerId() ? null : (int) $assignment->getCustomerId(),
                'customer_group_id' => null === $assignment->getCustomerGroupId() ? null : (int) $assignment->getCustomerGroupId(),
                'company_id' => null === $assignment->getCompanyId() ? null : (int) $assignment->getCompanyId(),
            ];
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    /**
     * @param list<int> $customerIds
     *
     * @return array<int, array{name: string, email: string}>
     */
    public function customersByIds(array $customerIds): array
    {
        if ([] === $customerIds) {
            return [];
        }

        $customers = [];
        foreach (CustomerQuery::create()->filterById($customerIds, Criteria::IN)->select(['Id', 'Firstname', 'Lastname', 'Email'])->find() as $row) {
            $customers[(int) $row['Id']] = [
                'name' => trim(((string) $row['Firstname']).' '.((string) $row['Lastname'])),
                'email' => (string) $row['Email'],
            ];
        }

        return $customers;
    }

    /**
     * @param list<int> $companyIds
     *
     * @return array<int, string>
     */
    public function companyNamesByIds(array $companyIds): array
    {
        if ([] === $companyIds) {
            return [];
        }

        $names = [];
        foreach (CompanyQuery::create()->filterById($companyIds, Criteria::IN)->select(['Id', 'Name'])->find() as $row) {
            $names[(int) $row['Id']] = (string) $row['Name'];
        }

        return $names;
    }
}
