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

use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioAccess;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\CompanyQuery;
use Thelia\Model\CustomerGroupQuery;
use Thelia\Model\CustomerQuery;
use Thelia\Model\Map\CustomerTableMap;
use Thelia\Model\TradeTerms;
use Thelia\Model\TradeTermsAssignmentQuery;
use Thelia\Model\TradeTermsModuleQuery;
use Thelia\Model\TradeTermsQuery;

/**
 * The sets of trade terms, their modules allowed or denied and their assignments, for the screens
 * that list and edit them. The queries of the lists run in the database, a page at a time.
 */
final readonly class TradeTermsRepository
{
    public const PAGE_SIZE = 25;
    public const ASSIGNMENTS_PAGE_SIZE = 25;
    public const SORTABLE_FIELDS = ['code', 'payment_delay_days', 'credit_limit', 'priority', 'active'];

    public function __construct(
        private ?PortfolioAccess $portfolio = null,
    ) {
    }

    public function find(int $id): ?TradeTerms
    {
        return TradeTermsQuery::create()->findPk($id);
    }

    public function isCodeTaken(string $code, ?int $exceptId): bool
    {
        $query = TradeTermsQuery::create()->filterByCode($code);
        if (null !== $exceptId) {
            $query->filterById($exceptId, Criteria::NOT_EQUAL);
        }

        return $query->exists();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, lastPage: int}
     */
    public function search(?string $term, ?bool $active, string $sortField, string $direction, int $page, string $locale): array
    {
        $query = TradeTermsQuery::create();

        $term = trim((string) $term);
        if ('' !== $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->filterByCode($like, Criteria::LIKE);
        }
        if (null !== $active) {
            $query->filterByActive($active ? 1 : 0);
        }

        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $lastPage);
        $criteria = 'DESC' === strtoupper($direction) ? Criteria::DESC : Criteria::ASC;

        match ($sortField) {
            'payment_delay_days' => $query->orderByPaymentDelayDays($criteria),
            'credit_limit' => $query->orderByCreditLimit($criteria),
            'priority' => $query->orderByPriority($criteria),
            'active' => $query->orderByActive($criteria),
            default => $query->orderByCode($criteria),
        };
        $query->orderById();

        $sets = $query->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE)->find();
        $ids = [];
        foreach ($sets as $set) {
            $ids[] = (int) $set->getId();
        }
        $assigned = $this->assignmentCounts($ids);

        $rows = [];
        foreach ($sets as $set) {
            $set->setLocale($locale);
            $rows[] = [
                'id' => (int) $set->getId(),
                'code' => (string) $set->getCode(),
                'title' => (string) $set->getTitle(),
                'delay' => (int) $set->getPaymentDelayDays(),
                'start' => $set->paymentDelayStart()->value,
                'limit' => $set->getCreditLimit(),
                'priority' => (int) $set->getPriority(),
                'active' => 1 === $set->getActive(),
                'assignments' => $assigned[(int) $set->getId()] ?? 0,
            ];
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    public function countAssignments(int $id): int
    {
        return TradeTermsAssignmentQuery::create()->filterByTradeTermsId($id)->count();
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, int>
     */
    private function assignmentCounts(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $counts = [];
        $rows = TradeTermsAssignmentQuery::create()
            ->filterByTradeTermsId($ids, Criteria::IN)
            ->withColumn('COUNT(*)', 'assignment_count')
            ->groupByTradeTermsId()
            ->select(['TradeTermsId', 'assignment_count'])
            ->find();
        foreach ($rows as $row) {
            $counts[(int) $row['TradeTermsId']] = (int) $row['assignment_count'];
        }

        return $counts;
    }

    /**
     * What the set allows or denies, by module id: 'allow' or 'deny'.
     *
     * @return array<int, string>
     */
    public function moduleAccess(int $id): array
    {
        $access = [];
        foreach (TradeTermsModuleQuery::create()->filterByTradeTermsId($id)->find() as $row) {
            $access[(int) $row->getModuleId()] = (string) $row->getAccess();
        }

        return $access;
    }

    /**
     * @return list<int>
     */
    public function groupIds(int $id): array
    {
        $ids = [];
        foreach (TradeTermsAssignmentQuery::create()->filterByTradeTermsId($id)->filterByCustomerGroupId(null, Criteria::ISNOTNULL)->orderByCustomerGroupId()->find() as $assignment) {
            $ids[] = (int) $assignment->getCustomerGroupId();
        }

        return $ids;
    }

    /**
     * The assignments of the set, the latest first, with the name of what each targets. Without the
     * identity (an administrator who may not see the customers or the companies) a customer or a
     * company is named by its number only, so an assignment can still be removed.
     *
     * @return array{rows: list<array{id: int, kind: string, targetId: int, name: string}>, total: int, page: int, lastPage: int}
     */
    public function assignmentsPage(int $id, bool $customerIdentity, bool $companyIdentity, int $page, string $locale): array
    {
        $total = $this->countAssignments($id);
        $lastPage = max(1, (int) ceil($total / self::ASSIGNMENTS_PAGE_SIZE));
        $page = min(max(1, $page), $lastPage);
        $assignments = TradeTermsAssignmentQuery::create()
            ->filterByTradeTermsId($id)
            ->orderById(Criteria::DESC)
            ->offset(($page - 1) * self::ASSIGNMENTS_PAGE_SIZE)
            ->limit(self::ASSIGNMENTS_PAGE_SIZE)
            ->find();

        $groupIds = $customerIds = $companyIds = [];
        foreach ($assignments as $assignment) {
            null !== $assignment->getCustomerGroupId() && $groupIds[] = (int) $assignment->getCustomerGroupId();
            null !== $assignment->getCustomerId() && $customerIds[] = (int) $assignment->getCustomerId();
            null !== $assignment->getCompanyId() && $companyIds[] = (int) $assignment->getCompanyId();
        }
        $groups = [];
        if ([] !== $groupIds) {
            foreach (CustomerGroupQuery::create()->filterById($groupIds, Criteria::IN)->find() as $group) {
                $group->setLocale($locale);
                $groups[(int) $group->getId()] = (string) ($group->getTitle() ?: $group->getCode());
            }
        }
        $customers = [];
        if ($customerIdentity && [] !== $customerIds) {
            $named = CustomerQuery::create()->filterById($customerIds, Criteria::IN);
            $this->portfolio?->restrict($named, CustomerTableMap::COL_ID);

            foreach ($named->find() as $customer) {
                $customers[(int) $customer->getId()] = trim($customer->getFirstname().' '.$customer->getLastname()).' ('.$customer->getEmail().')';
            }
        }
        $companies = [];
        if ($companyIdentity && [] !== $companyIds) {
            foreach (CompanyQuery::create()->filterById($companyIds, Criteria::IN)->find() as $company) {
                $companies[(int) $company->getId()] = (string) $company->getName();
            }
        }

        $rows = [];
        foreach ($assignments as $assignment) {
            if (null !== $assignment->getCustomerGroupId()) {
                $target = (int) $assignment->getCustomerGroupId();
                $rows[] = ['id' => (int) $assignment->getId(), 'kind' => 'group', 'targetId' => $target, 'name' => $groups[$target] ?? '#'.$target];
            } elseif (null !== $assignment->getCustomerId()) {
                $target = (int) $assignment->getCustomerId();
                $rows[] = ['id' => (int) $assignment->getId(), 'kind' => 'customer', 'targetId' => $target, 'name' => $customers[$target] ?? '#'.$target];
            } else {
                $target = (int) $assignment->getCompanyId();
                $rows[] = ['id' => (int) $assignment->getId(), 'kind' => 'company', 'targetId' => $target, 'name' => $companies[$target] ?? '#'.$target];
            }
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    public function findAssignment(int $setId, int $assignmentId): ?\Thelia\Model\TradeTermsAssignment
    {
        return TradeTermsAssignmentQuery::create()->filterByTradeTermsId($setId)->filterById($assignmentId)->findOne();
    }

    public function isAssigned(int $setId, string $kind, int $targetId): bool
    {
        $query = TradeTermsAssignmentQuery::create()->filterByTradeTermsId($setId);
        match ($kind) {
            'group' => $query->filterByCustomerGroupId($targetId),
            'customer' => $query->filterByCustomerId($targetId),
            default => $query->filterByCompanyId($targetId),
        };

        return $query->exists();
    }
}
