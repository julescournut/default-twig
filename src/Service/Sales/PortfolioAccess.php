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

namespace BackOfficeDefaultTwigBundle\Service\Sales;

use Propel\Runtime\ActiveQuery\ModelCriteria;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thelia\Domain\Sales\Service\PortfolioResolver;
use Thelia\Domain\Sales\Service\SalesRepPortfolioManager;

/**
 * Which customers the administrator of the request reaches. An administrator not marked a sales
 * representative reaches every customer and nothing is added to any query; a marked one reaches the
 * customers of their portfolio only. A customer out of reach does not exist for them: lists, counts
 * and searches leave it out, and a direct address answers 404 with no name in the message.
 */
final readonly class PortfolioAccess
{
    public function __construct(
        private PortfolioResolver $resolver,
        private ?SalesRepPortfolioManager $manager = null,
    ) {
    }

    /**
     * A customer a sales representative just created joins their portfolio: otherwise the sheet
     * they are sent to would not exist for them. Nothing for any other administrator.
     */
    public function adopt(int $customerId): void
    {
        $adminId = $this->scopeAdminId();

        if (null !== $adminId && $customerId > 0 && null !== $this->manager) {
            $this->manager->assignCustomers($adminId, [$customerId]);
        }
    }

    public function isRestricted(): bool
    {
        return $this->resolver->isRestricted();
    }

    /**
     * The id to hand to the core readers that take a portfolio scope: null when nothing is restricted.
     */
    public function scopeAdminId(): ?int
    {
        $admin = $this->resolver->currentAdmin();

        return null !== $admin && $this->resolver->isRestricted($admin) ? (int) $admin->getId() : null;
    }

    /**
     * The SELECT of the customers of the portfolio of an administrator, whoever is signed in: null
     * for an administrator who is not a sales representative.
     */
    public function portfolioOf(int $adminId): ?string
    {
        return $this->resolver->customerIdsSubqueryForAdminId($adminId);
    }

    public function reaches(int $customerId): bool
    {
        return $this->resolver->reaches($customerId);
    }

    /**
     * A customer out of the portfolio is a missing row: the message never names it.
     */
    public function assertReaches(int $customerId): void
    {
        if (!$this->reaches($customerId)) {
            throw new NotFoundHttpException('Customer not found');
        }
    }

    /**
     * @param string $customerIdColumn a column of the query holding a customer id
     */
    public function restrict(ModelCriteria $query, string $customerIdColumn): void
    {
        $this->resolver->restrictQuery($query, $customerIdColumn);
    }

    /**
     * The same restriction for a statement written in SQL, as a condition to add with AND: empty when
     * nothing is restricted.
     *
     * @param string $customerIdColumn a column of the statement, quoted when it needs it
     */
    public function sqlCondition(string $customerIdColumn): string
    {
        $subquery = $this->resolver->customerIdsSubquery();

        return null === $subquery ? '' : \sprintf(' AND %s IN (%s)', $customerIdColumn, $subquery);
    }

    /**
     * The restriction as one condition to put among others, null when nothing is restricted.
     */
    public function condition(string $customerIdColumn): ?string
    {
        $subquery = $this->resolver->customerIdsSubquery();

        return null === $subquery ? null : \sprintf('%s IN (%s)', $customerIdColumn, $subquery);
    }

    public function sqlWhere(string $customerIdColumn): string
    {
        $condition = $this->sqlCondition($customerIdColumn);

        return '' === $condition ? '' : ' WHERE '.substr($condition, \strlen(' AND '));
    }
}
