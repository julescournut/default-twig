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

namespace BackOfficeDefaultTwigBundle\Service\Taxation;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Thelia\Domain\Taxation\OneStopShop\OneStopShopLedger;
use Thelia\Domain\Taxation\OneStopShop\OneStopShopThreshold;

/**
 * The sales of a year towards the one-stop shop threshold, kept a few minutes: the home page
 * asks on every visit, and the reading goes through every invoice of the year. A change of
 * order status forgets it (OneStopShopThresholdCacheListener); the threshold itself is read
 * from the settings each time.
 */
final readonly class OneStopShopThresholdCache
{
    private const KEY = 'bo_one_stop_shop_sales_%d';

    private const KEPT_SECONDS = 600;

    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function threshold(int $year, string $locale): OneStopShopThreshold
    {
        /** @var array{int, int} $sales */
        $sales = $this->cache->get(\sprintf(self::KEY, $year), static function (ItemInterface $item) use ($year, $locale): array {
            $item->expiresAfter(self::KEPT_SECONDS);
            $threshold = (new OneStopShopLedger())->threshold($year, $locale);

            return [$threshold->salesCents, $threshold->reconstitutedCount];
        });

        return new OneStopShopThreshold($year, $sales[0], OneStopShopThreshold::configuredCents(), $sales[1]);
    }

    public function forget(int $year): void
    {
        $this->cache->delete(\sprintf(self::KEY, $year));
    }
}
