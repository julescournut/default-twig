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

use BackOfficeDefaultTwigBundle\Repository\CompanyRepository;
use BackOfficeDefaultTwigBundle\Repository\CustomerGroupRepository;
use BackOfficeDefaultTwigBundle\Repository\SalesRepPortfolioRepository;
use BackOfficeDefaultTwigBundle\Service\CatalogRestriction\BoundedSearch;
use BackOfficeDefaultTwigBundle\UiComponents\DataTable\RowAction;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\Admin;

/**
 * What the portfolio tab of an administrator shows: the marker, one page of assignments with the
 * names they point at, the groups to pick from, and the answers of the two bounded searches (a
 * term shorter than the minimum answers nothing, so the tab never lists the customers).
 */
final readonly class PortfolioTabContext
{
    public function __construct(
        private SalesRepPortfolioRepository $portfolios,
        private CustomerGroupRepository $groups,
        private CompanyRepository $companies,
        private BoundedSearch $search,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Admin $administrator, int $page, string $customerTerm, string $companyTerm, string $locale): array
    {
        $customerTerm = trim($customerTerm);
        $companyTerm = trim($companyTerm);
        $result = $this->portfolios->page((int) $administrator->getId(), $page);
        $groupLabels = [];
        $groupChoices = $this->groups->findChoices($locale);
        foreach ($groupChoices as $choice) {
            $groupLabels[$choice['id']] = $choice['label'];
        }

        $customers = $this->portfolios->customersByIds($this->ids($result['rows'], 'customer_id'));
        $companyNames = $this->portfolios->companyNamesByIds($this->ids($result['rows'], 'company_id'));

        $rows = [];
        foreach ($result['rows'] as $assignment) {
            $rows[] = $this->row($assignment, $customers, $groupLabels, $companyNames);
        }

        $companyResults = [];
        if (BoundedSearch::accepts($companyTerm)) {
            $companyResults = \array_slice($this->companies->searchByName($companyTerm), 0, BoundedSearch::LIMIT);
        }

        return [
            'administrator' => $administrator,
            'is_sales_rep' => (bool) $administrator->getIsSalesRep(),
            'rows' => $rows,
            'total' => $result['total'],
            'current_page' => $result['page'],
            'last_page' => $result['lastPage'],
            'group_choices' => $groupChoices,
            'customer_term' => $customerTerm,
            'company_term' => $companyTerm,
            'customer_results' => $this->search->customers($customerTerm),
            'company_results' => $companyResults,
            'search_minimum' => BoundedSearch::MINIMUM_LENGTH,
            'search_limit' => BoundedSearch::LIMIT,
        ];
    }

    /**
     * @param array{id: int, customer_id: ?int, customer_group_id: ?int, company_id: ?int} $assignment
     * @param array<int, array{name: string, email: string}>                               $customers
     * @param array<int, string>                                                           $groupLabels
     * @param array<int, string>                                                           $companyNames
     *
     * @return array<string, mixed>
     */
    private function row(array $assignment, array $customers, array $groupLabels, array $companyNames): array
    {
        if (null !== $assignment['customer_id']) {
            $customer = $customers[$assignment['customer_id']] ?? null;
            $type = $this->translator->trans('Customer');
            $label = null === $customer ? '#'.$assignment['customer_id'] : ('' === $customer['name'] ? $customer['email'] : $customer['name']);
            $link = $this->urls->generate('admin.customer.update.view', ['customer_id' => $assignment['customer_id']]);
            $detail = null === $customer || '' === $customer['name'] ? '' : $customer['email'];
        } elseif (null !== $assignment['company_id']) {
            $type = $this->translator->trans('Company');
            $label = $companyNames[$assignment['company_id']] ?? '#'.$assignment['company_id'];
            $link = $this->urls->generate('admin.company.view', ['company_id' => $assignment['company_id']]);
            $detail = '';
        } else {
            $groupId = (int) $assignment['customer_group_id'];
            $type = $this->translator->trans('Customer group');
            $label = $groupLabels[$groupId] ?? '#'.$groupId;
            $link = null;
            $detail = '';
        }

        $target = null === $link ? htmlspecialchars($label, \ENT_QUOTES) : \sprintf('<a href="%s">%s</a>', htmlspecialchars($link, \ENT_QUOTES), htmlspecialchars($label, \ENT_QUOTES));
        if ('' !== $detail) {
            $target = '<div class="fw-semibold">'.$target.'</div><div class="text-muted small text-truncate">'.htmlspecialchars($detail, \ENT_QUOTES).'</div>';
        }

        return [
            'id' => $assignment['id'],
            'type' => $type,
            'target_html' => $target,
            '_actions' => [
                new RowAction(
                    kind: 'delete',
                    label: $this->translator->trans('Remove from the portfolio'),
                    modalTarget: '#portfolio-unassign-modal',
                    grantedAttribute: AccessManager::UPDATE,
                    grantedSubject: AdminResources::ADMINISTRATOR,
                    dataAttributes: ['assignment-id' => $assignment['id']],
                ),
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<int>
     */
    private function ids(array $rows, string $key): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (null !== $row[$key]) {
                $ids[] = (int) $row[$key];
            }
        }

        return $ids;
    }
}
