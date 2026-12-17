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

namespace BackOfficeDefaultTwigBundle\Service\Navigation;

/**
 * What the menu needs to know about the shop and the core to decide which entries exist.
 */
interface NavigationFacts
{
    public function salesReportsAvailable(): bool;

    public function customerReportsAvailable(): bool;

    public function searchLogAvailable(): bool;

    public function subscriptionsAvailable(): bool;

    /**
     * False for a sales representative: a scheduled report runs with no administrator, so no portfolio bounds it.
     */
    public function scheduledReportsAvailable(): bool;

    /**
     * False for a sales representative: the funnel counts the carts of the whole shop, which no portfolio bounds.
     */
    public function conversionReportAvailable(): bool;

    public function returnsEnabled(): bool;

    public function hasCompanies(): bool;

    public function pendingApprovals(): int;

    /**
     * Whether no installed module hides the section (a CMS hides the folders).
     */
    public function sectionVisible(string $section): bool;

    /**
     * @return array{
     *     total: int,
     *     statuses: list<array{id: int, code: string, title: string, color: string, count: int}>
     * }
     */
    public function orderCounts(string $locale): array;
}
