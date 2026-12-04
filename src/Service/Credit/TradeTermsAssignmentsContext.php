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

namespace BackOfficeDefaultTwigBundle\Service\Credit;

use BackOfficeDefaultTwigBundle\Repository\CompanyRepository;
use BackOfficeDefaultTwigBundle\Repository\CustomerGroupRepository;
use BackOfficeDefaultTwigBundle\Repository\TradeTermsRepository;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\CatalogRestriction\BoundedSearch;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\TradeTerms;

/**
 * What the assignments tab of a set shows: who the set is assigned to, with the priority of the set
 * (the one every assignment of a set carries), the groups to tick, and the bounded searches that
 * find a customer or a company to assign. A customer or a company is named only to an administrator
 * who may view them.
 */
final readonly class TradeTermsAssignmentsContext
{
    public function __construct(
        private AdminAccessChecker $access,
        private TradeTermsRepository $sets,
        private CustomerGroupRepository $customerGroups,
        private CompanyRepository $companies,
        private BoundedSearch $search,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(TradeTerms $terms, Request $request): array
    {
        $id = (int) $terms->getId();
        $canPickCustomers = $this->access->canView(AdminResources::CUSTOMER);
        $canPickCompanies = $this->access->canView(AdminResources::COMPANY);
        $page = $this->sets->assignmentsPage($id, $canPickCustomers, $canPickCompanies, (int) $request->query->get('assigned_page', 1), $request->getLocale());

        $customerTerm = $canPickCustomers ? trim((string) $request->query->get('customer_search', '')) : '';
        $companyTerm = $canPickCompanies ? trim((string) $request->query->get('company_search', '')) : '';

        return [
            'assignments' => $page['rows'],
            'assignments_total' => $page['total'],
            'assigned_page' => $page['page'],
            'assigned_last_page' => $page['lastPage'],
            'priority' => (int) $terms->getPriority(),
            'group_choices' => $this->customerGroups->findChoices($request->getLocale()),
            'assigned_group_ids' => $this->sets->groupIds($id),
            'can_pick_customers' => $canPickCustomers,
            'can_pick_companies' => $canPickCompanies,
            'search_minimum' => BoundedSearch::MINIMUM_LENGTH,
            'search_limit' => BoundedSearch::LIMIT,
            'customer_search' => $customerTerm,
            'customer_search_too_short' => '' !== $customerTerm && !BoundedSearch::accepts($customerTerm),
            'customer_results' => array_values(array_filter(
                $this->search->customers($customerTerm),
                fn (array $customer): bool => !$this->sets->isAssigned($id, 'customer', $customer['id']),
            )),
            'company_search' => $companyTerm,
            'company_search_too_short' => '' !== $companyTerm && !BoundedSearch::accepts($companyTerm),
            'company_results' => BoundedSearch::accepts($companyTerm)
                ? array_values(array_filter(
                    $this->companies->searchByName($companyTerm),
                    fn (array $company): bool => !$this->sets->isAssigned($id, 'company', $company['id']),
                ))
                : [],
        ];
    }
}
