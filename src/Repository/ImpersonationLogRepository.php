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

use BackOfficeDefaultTwigBundle\Service\ImpersonationLog\ImpersonationLogFilters;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Util\PropelModelPager;
use Thelia\Domain\Sales\Service\PortfolioResolver;
use Thelia\Model\CustomerQuery;
use Thelia\Model\ImpersonationLog;
use Thelia\Model\ImpersonationLogQuery;

/**
 * Reads the impersonation log for its screen: a page at a time, the latest start first, and what
 * is needed to name the customers and the administrators of a page. A sales representative reads
 * their own impersonations only, whatever the filters ask.
 */
final readonly class ImpersonationLogRepository
{
    public const PER_PAGE = 25;

    private const ADMIN_CHOICES_LIMIT = 200;

    public function __construct(private PortfolioResolver $portfolio)
    {
    }

    /**
     * @return array{rows: list<ImpersonationLog>, total: int, current_page: int, last_page: int}
     */
    public function page(ImpersonationLogFilters $filters): array
    {
        $pager = $this->pager($filters, $filters->page);

        // A page past the end shows the last one.
        if ($filters->page > $pager->getLastPage() && $pager->getNbResults() > 0) {
            $pager = $this->pager($filters, $pager->getLastPage());
        }

        $rows = [];
        foreach ($pager->getResults() as $log) {
            $rows[] = $log;
        }

        return [
            'rows' => $rows,
            'total' => $pager->getNbResults(),
            'current_page' => $pager->getPage(),
            'last_page' => max(1, $pager->getLastPage()),
        ];
    }

    private function pager(ImpersonationLogFilters $filters, int $page): PropelModelPager
    {
        return $this->scoped($filters->applyTo(ImpersonationLogQuery::create()))
            ->orderByStartedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->paginate($page, self::PER_PAGE);
    }

    /**
     * The administrators who appear in the log, by the login kept in it (an administrator may be deleted since).
     *
     * @return array<int, string> the login by administrator id
     */
    public function administrators(): array
    {
        $rows = $this->scoped(ImpersonationLogQuery::create())
            ->select(['AdminId', 'AdminLogin'])
            ->distinct()
            ->orderByAdminLogin()
            ->limit(self::ADMIN_CHOICES_LIMIT)
            ->find();

        $logins = [];
        foreach ($rows as $row) {
            $logins[(int) $row['AdminId']] ??= (string) $row['AdminLogin'];
        }

        return $logins;
    }

    /**
     * The customers of a page, in one query.
     *
     * @param list<int> $customerIds
     *
     * @return array<int, array{ref: string, firstname: string, lastname: string, email: string}>
     */
    public function customers(array $customerIds): array
    {
        if ([] === $customerIds) {
            return [];
        }

        $rows = CustomerQuery::create()
            ->filterById(array_values(array_unique($customerIds)), Criteria::IN)
            ->select(['Id', 'Ref', 'Firstname', 'Lastname', 'Email'])
            ->find();

        $customers = [];
        foreach ($rows as $row) {
            $customers[(int) $row['Id']] = [
                'ref' => (string) $row['Ref'],
                'firstname' => (string) $row['Firstname'],
                'lastname' => (string) $row['Lastname'],
                'email' => (string) $row['Email'],
            ];
        }

        return $customers;
    }

    private function scoped(ImpersonationLogQuery $query): ImpersonationLogQuery
    {
        $this->portfolio->restrictImpersonationLog($query);

        return $query;
    }
}
