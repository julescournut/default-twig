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
use Thelia\Model\CountryQuery;
use Thelia\Model\Map\OrderApprovalRequestTableMap;
use Thelia\Model\OrderApprovalRequestQuery;

/**
 * The reads the approval screens need beyond the core reader: the companies and the buyers that
 * have a request, to fill the filters, and the names of the countries of the frozen addresses.
 */
final readonly class OrderApprovalRepository
{
    public const CHOICE_LIMIT = 200;

    /**
     * @return list<array{id: int, name: string}> the companies that have at least one request, by name
     */
    public function companyChoices(): array
    {
        $rows = OrderApprovalRequestQuery::create()
            ->joinCompany()
            ->withColumn('company.name', 'CompanyName')
            ->groupBy(OrderApprovalRequestTableMap::COL_COMPANY_ID)
            ->select(['CompanyId', 'CompanyName'])
            ->orderBy('CompanyName')
            ->limit(self::CHOICE_LIMIT)
            ->find();

        $choices = [];
        foreach ($rows as $row) {
            $choices[] = ['id' => (int) $row['CompanyId'], 'name' => (string) $row['CompanyName']];
        }

        return $choices;
    }

    /**
     * @return list<array{id: int, name: string}> the buyers that asked for at least one request, by name
     */
    public function requesterChoices(?int $companyId): array
    {
        $query = OrderApprovalRequestQuery::create()
            ->joinRequester()
            ->filterByCustomerId(null, Criteria::ISNOTNULL)
            ->withColumn('CONCAT(customer.firstname, \' \', customer.lastname)', 'RequesterName')
            ->groupBy(OrderApprovalRequestTableMap::COL_CUSTOMER_ID)
            ->select(['CustomerId', 'RequesterName'])
            ->orderBy('RequesterName')
            ->limit(self::CHOICE_LIMIT);

        if (null !== $companyId) {
            $query->filterByCompanyId($companyId);
        }

        $choices = [];
        foreach ($query->find() as $row) {
            $choices[] = ['id' => (int) $row['CustomerId'], 'name' => (string) $row['RequesterName']];
        }

        return $choices;
    }

    /**
     * @param list<int> $countryIds
     *
     * @return array<int, string> the title of each country, in the language of the screen
     */
    public function countryTitles(array $countryIds, string $locale): array
    {
        if ([] === $countryIds) {
            return [];
        }

        $titles = [];
        $countries = CountryQuery::create()
            ->filterById($countryIds, Criteria::IN)
            ->joinWithI18n($locale)
            ->find();

        foreach ($countries as $country) {
            $titles[(int) $country->getId()] = (string) $country->setLocale($locale)->getTitle();
        }

        return $titles;
    }
}
