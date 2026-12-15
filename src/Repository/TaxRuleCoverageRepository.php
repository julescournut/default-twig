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
use Thelia\Domain\Localization\Service\EuropeanUnionCountries;
use Thelia\Model\CountryQuery;
use Thelia\Model\TaxRuleCountryQuery;
use Thelia\Model\TaxRuleQuery;

/**
 * The member states of the European Union a tax rule gives no tax for: under the one-stop
 * shop, a consumer of such a country would pay no VAT at all, silently.
 */
final readonly class TaxRuleCoverageRepository
{
    /**
     * @return list<array{id: int, title: string, countries: list<string>}> the rules that miss a member state other than the shop's, by title
     */
    public function rulesMissingMemberStates(string $shopCountry, string $locale): array
    {
        $members = array_values(array_filter(EuropeanUnionCountries::MEMBERS, static fn (string $iso): bool => $iso !== $shopCountry));
        $countries = CountryQuery::create()
            ->filterByIsoalpha2($members, Criteria::IN)
            ->select(['Id', 'Isoalpha2'])
            ->find()
            ->getData();
        $isoById = array_column($countries, 'Isoalpha2', 'Id');

        $covered = [];

        foreach (TaxRuleCountryQuery::create()->filterByCountryId(array_keys($isoById), Criteria::IN)->select(['TaxRuleId', 'CountryId'])->distinct()->find()->getData() as $row) {
            $covered[(int) $row['TaxRuleId']][(int) $row['CountryId']] = true;
        }

        $rules = [];

        foreach (TaxRuleQuery::create()->joinWithI18n($locale)->find() as $rule) {
            $missing = array_values(array_diff_key($isoById, $covered[(int) $rule->getId()] ?? []));

            if ([] === $missing) {
                continue;
            }

            sort($missing);
            $rules[] = ['id' => (int) $rule->getId(), 'title' => (string) $rule->getTitle(), 'countries' => array_map('strval', $missing)];
        }

        usort($rules, static fn (array $left, array $right): int => strcmp($left['title'], $right['title']));

        return $rules;
    }
}
