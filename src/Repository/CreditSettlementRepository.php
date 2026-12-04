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
use Thelia\Model\AdminQuery;
use Thelia\Model\OrderQuery;
use Thelia\Model\OrderSettlement;
use Thelia\Model\OrderSettlementQuery;

/**
 * The settlements entered on the orders, read for the screens: the history of a customer a page at a
 * time, the settlements of an order. A settlement is never deleted: a cancelled one stays in the list,
 * and one that was changed keeps the link to the settlement that replaced it.
 */
final readonly class CreditSettlementRepository
{
    public const PAGE_SIZE = 20;

    public function find(int $settlementId): ?OrderSettlement
    {
        return OrderSettlementQuery::create()->findPk($settlementId);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, lastPage: int}
     */
    public function pageOfCustomer(int $customerId, int $page): array
    {
        $query = OrderSettlementQuery::create()->useOrderQuery()->filterByCustomerId($customerId)->endUse();
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $lastPage);

        $settlements = $query->orderByPaidAt(Criteria::DESC)->orderById(Criteria::DESC)->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE)->find();

        return ['rows' => $this->rows($settlements), 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ofOrder(int $orderId): array
    {
        return $this->rows(OrderSettlementQuery::create()->filterByOrderId($orderId)->orderByPaidAt(Criteria::DESC)->orderById(Criteria::DESC)->find());
    }

    /**
     * @param iterable<OrderSettlement> $settlements
     *
     * @return list<array<string, mixed>>
     */
    private function rows(iterable $settlements): array
    {
        $orderIds = $adminIds = $settlementIds = $replacedIds = [];
        foreach ($settlements as $settlement) {
            $settlementIds[] = (int) $settlement->getId();
            null !== $settlement->getReplacesSettlementId() && $replacedIds[] = (int) $settlement->getReplacesSettlementId();
            $orderIds[] = (int) $settlement->getOrderId();
            null !== $settlement->getCancelledByAdminId() && $adminIds[] = (int) $settlement->getCancelledByAdminId();
        }

        $orders = [];
        if ([] !== $orderIds) {
            foreach (OrderQuery::create()->filterById(array_values(array_unique($orderIds)), Criteria::IN)->select(['Id', 'Ref'])->find() as $order) {
                $orders[(int) $order['Id']] = (string) $order['Ref'];
            }
        }
        $logins = [];
        if ([] !== $adminIds) {
            foreach (AdminQuery::create()->filterById(array_values(array_unique($adminIds)), Criteria::IN)->select(['Id', 'Login'])->find() as $admin) {
                $logins[(int) $admin['Id']] = (string) $admin['Login'];
            }
        }

        // What a changed settlement held (the value before the change) and what took its place.
        $replacedAmounts = [];
        if ([] !== $replacedIds) {
            foreach (OrderSettlementQuery::create()->filterById(array_values(array_unique($replacedIds)), Criteria::IN)->select(['Id', 'Amount'])->find() as $replaced) {
                $replacedAmounts[(int) $replaced['Id']] = (string) $replaced['Amount'];
            }
        }
        $replacements = [];
        if ([] !== $settlementIds) {
            foreach (OrderSettlementQuery::create()->filterByReplacesSettlementId($settlementIds, Criteria::IN)->select(['ReplacesSettlementId', 'Amount'])->find() as $replacement) {
                $replacements[(int) $replacement['ReplacesSettlementId']] = (string) $replacement['Amount'];
            }
        }

        $rows = [];
        foreach ($settlements as $settlement) {
            $cancelledBy = $settlement->getCancelledByAdminId();
            $rows[] = [
                'id' => (int) $settlement->getId(),
                'orderId' => (int) $settlement->getOrderId(),
                'orderRef' => $orders[(int) $settlement->getOrderId()] ?? '#'.$settlement->getOrderId(),
                'amount' => (string) $settlement->getAmount(),
                'currencyId' => (int) $settlement->getCurrencyId(),
                'paidAt' => $settlement->getPaidAt(),
                'method' => (string) $settlement->getMethod(),
                'reference' => $settlement->getReference(),
                'note' => $settlement->getNote(),
                'adminLogin' => (string) $settlement->getAdminLogin(),
                'recordedAt' => $settlement->getCreatedAt(),
                'cancelledAt' => $settlement->getCancelledAt(),
                'cancelledBy' => null === $cancelledBy ? null : ($logins[(int) $cancelledBy] ?? '#'.$cancelledBy),
                'cancelReason' => $settlement->getCancelReason(),
                'replacesAmount' => null === $settlement->getReplacesSettlementId() ? null : ($replacedAmounts[(int) $settlement->getReplacesSettlementId()] ?? null),
                'replacedByAmount' => $replacements[(int) $settlement->getId()] ?? null,
            ];
        }

        return $rows;
    }
}
