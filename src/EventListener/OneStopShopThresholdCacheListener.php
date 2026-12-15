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

namespace BackOfficeDefaultTwigBundle\EventListener;

use BackOfficeDefaultTwigBundle\Service\Taxation\OneStopShopThresholdCache;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Thelia\Core\Event\TheliaEvents;

/**
 * An order paid, cancelled or refunded changes the sales of the year: the threshold shown on
 * the home page is read again at the next visit.
 */
#[AsEventListener(event: TheliaEvents::ORDER_UPDATE_STATUS, priority: -128)]
final readonly class OneStopShopThresholdCacheListener
{
    public function __construct(
        private OneStopShopThresholdCache $cache,
    ) {
    }

    public function __invoke(): void
    {
        $this->cache->forget((int) date('Y'));
    }
}
