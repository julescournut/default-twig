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

use BackOfficeDefaultTwigBundle\Repository\ImpersonationLogRepository;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\CatalogRestriction\BoundedSearch;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\DataTransfer\Export\Type\ImpersonationLogExport;
use Thelia\Model\ExportQuery;

/**
 * What the impersonation log screen shows: a page of the log, the latest start first, filtered by
 * administrator, customer and period, and the export that takes the very same filters.
 */
final readonly class ImpersonationLogContext
{
    public const ROUTE = 'admin.configuration.impersonation-log.view';

    public function __construct(
        private ImpersonationLogRepository $logs,
        private ImpersonationLogRowPresenter $presenter,
        private BoundedSearch $search,
        private AdminAccessChecker $access,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $filters = ImpersonationLogFilters::fromRequest($request);
        $page = $this->logs->page($filters);

        $customerIds = array_map(static fn ($log): int => (int) $log->getCustomerId(), $page['rows']);
        // The customer of the filter is named too, even when no row of the page carries them.
        if (null !== $filters->customerId) {
            $customerIds[] = $filters->customerId;
        }
        $customers = $this->logs->customers($customerIds);
        $customerTerm = trim((string) $request->query->get('customer_search', ''));
        $customer = null === $filters->customerId ? null : ($customers[$filters->customerId] ?? null);
        $export = ExportQuery::create()->filterByHandleClass(ImpersonationLogExport::class)->findOne();
        $exportFilters = $filters->toExportFilters();

        return [
            'rows' => $this->presenter->rows($page['rows'], $customers, $request->getLocale()),
            'total' => $page['total'],
            'current_page' => $page['current_page'],
            'last_page' => $page['last_page'],
            'route' => self::ROUTE,
            'route_params' => $filters->toQueryParams(),
            'admin_id' => $filters->adminId,
            'administrators' => $this->logs->administrators(),
            'from' => $filters->from?->format('Y-m-d') ?? '',
            'to' => $filters->to?->format('Y-m-d') ?? '',
            'customer_filter' => null === $filters->customerId ? null : (null === $customer ? '#'.$filters->customerId : trim($customer['firstname'].' '.$customer['lastname'])),
            'customer_search' => $customerTerm,
            'customer_search_too_short' => '' !== $customerTerm && !BoundedSearch::accepts($customerTerm),
            'customer_results' => $this->search->customers($customerTerm),
            'search_minimum' => BoundedSearch::MINIMUM_LENGTH,
            'state_badges' => ImpersonationLogRowPresenter::badges(),
            'export_url' => null !== $export && $this->access->canView(AdminResources::EXPORT)
                ? $this->urls->generate('export.view', ['id' => $export->getId()] + ([] === $exportFilters ? [] : ['filters' => $exportFilters]))
                : null,
        ];
    }
}
