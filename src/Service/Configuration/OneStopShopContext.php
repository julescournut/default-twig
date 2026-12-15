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

namespace BackOfficeDefaultTwigBundle\Service\Configuration;

use Thelia\Domain\Taxation\OneStopShop\OneStopShopLedger;

/**
 * Whether the core carries the VAT regime and the one-stop shop: the theme also runs on a
 * published core that predates them, which gets neither the settings nor the screen.
 */
final class OneStopShopContext
{
    public static function coreHasOneStopShop(): bool
    {
        return class_exists(OneStopShopLedger::class);
    }
}
