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

namespace BackOfficeDefaultTwigBundle\Service\ImpersonationLog;

use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Domain\DataTransfer\Export\Type\ImpersonationLogExport;
use Thelia\Model\ImpersonationLogQuery;

/**
 * What the impersonation log screen filters on: the administrator, the customer, the first and the
 * last day of the start. A value that cannot be read is left out, as the export leaves it out.
 */
final readonly class ImpersonationLogFilters
{
    public function __construct(
        public ?int $adminId = null,
        public ?int $customerId = null,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public int $page = 1,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $adminId = (int) $request->query->get('admin_id', 0);
        $customerId = (int) $request->query->get('customer_id', 0);

        return new self(
            $adminId > 0 ? $adminId : null,
            $customerId > 0 ? $customerId : null,
            self::day($request->query->get('from')),
            self::day($request->query->get('to')),
            max(1, (int) $request->query->get('page', 1)),
        );
    }

    public function applyTo(ImpersonationLogQuery $query): ImpersonationLogQuery
    {
        if (null !== $this->adminId) {
            $query->filterByAdminId($this->adminId);
        }

        if (null !== $this->customerId) {
            $query->filterByCustomerId($this->customerId);
        }

        if (null !== $this->from) {
            $query->filterByStartedAt($this->from, Criteria::GREATER_EQUAL);
        }

        // The last day is included: the start is before the day after.
        if (null !== $this->to) {
            $query->filterByStartedAt($this->to->modify('+1 day'), Criteria::LESS_THAN);
        }

        return $query;
    }

    /**
     * The query string that keeps the filters, the page left out.
     *
     * @return array<string, string|int>
     */
    public function toQueryParams(): array
    {
        return array_filter([
            'admin_id' => $this->adminId,
            'customer_id' => $this->customerId,
            'from' => $this->from?->format('Y-m-d'),
            'to' => $this->to?->format('Y-m-d'),
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * The filters the export takes: the very ones the screen applies.
     *
     * @return array<string, string|int>
     */
    public function toExportFilters(): array
    {
        return array_filter([
            ImpersonationLogExport::FILTER_ADMIN => $this->adminId,
            ImpersonationLogExport::FILTER_CUSTOMER => $this->customerId,
            ImpersonationLogExport::FILTER_FROM => $this->from?->format('Y-m-d'),
            ImpersonationLogExport::FILTER_TO => $this->to?->format('Y-m-d'),
        ], static fn (mixed $value): bool => null !== $value);
    }

    private static function day(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $day && $day->format('Y-m-d') === $value ? $day : null;
    }
}
