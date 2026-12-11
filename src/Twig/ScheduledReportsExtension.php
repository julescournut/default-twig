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

namespace BackOfficeDefaultTwigBundle\Twig;

use BackOfficeDefaultTwigBundle\Service\Reporting\ScheduledReportsContext;
use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioAccess;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `scheduled_reports_available()`: whether the core carries the scheduled report mailings,
 * to offer their screen only then.
 */
final class ScheduledReportsExtension extends AbstractExtension
{
    public function __construct(
        private readonly PortfolioAccess $portfolio,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('scheduled_reports_available', $this->available(...)),
        ];
    }

    /**
     * A scheduled report runs with no administrator, so it is not bounded to a portfolio: the screen
     * is not offered to a sales representative.
     */
    public function available(): bool
    {
        return ScheduledReportsContext::coreHasScheduledReports() && !$this->portfolio->isRestricted();
    }
}
