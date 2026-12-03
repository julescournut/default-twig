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

namespace BackOfficeDefaultTwigBundle\Service\OrderApproval;

use Symfony\Component\HttpFoundation\Request;
use Thelia\Domain\OrderApproval\DTO\OrderApprovalListFilter;
use Thelia\Domain\OrderApproval\OrderApprovalStatus;

/**
 * The filters of the list of approval requests: read from the query string, handed to the
 * core reader, written back to the links of the pager.
 */
final readonly class OrderApprovalFilters
{
    public function __construct(
        public ?OrderApprovalStatus $status = null,
        public ?int $companyId = null,
        public ?int $requesterId = null,
        public int $page = 1,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            OrderApprovalStatus::tryFrom((string) $request->query->get('status', '')),
            self::id($request->query->get('company_id')),
            self::id($request->query->get('requester_id')),
            max(1, (int) $request->query->get('page', 1)),
        );
    }

    public function toListFilter(int $perPage): OrderApprovalListFilter
    {
        return new OrderApprovalListFilter($this->companyId, $this->status, $this->requesterId, $this->page, $perPage);
    }

    public function isActive(): bool
    {
        return null !== $this->status || null !== $this->companyId || null !== $this->requesterId;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toQueryParams(): array
    {
        return [
            'status' => $this->status?->value,
            'company_id' => $this->companyId,
            'requester_id' => $this->requesterId,
        ];
    }

    private static function id(mixed $value): ?int
    {
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }
}
