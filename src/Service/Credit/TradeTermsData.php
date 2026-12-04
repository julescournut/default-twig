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

/**
 * What the form of a set of trade terms sends, validated.
 */
final readonly class TradeTermsData
{
    /**
     * @param array<int, string> $moduleAccess 'allow' or 'deny' by module id; a module with no rule is left out
     */
    public function __construct(
        public string $code,
        public ?string $title,
        public int $paymentDelayDays,
        public string $paymentDelayStart,
        public ?string $earlyPaymentDiscount,
        public ?string $freeShippingFrom,
        public ?string $creditLimit,
        public int $priority,
        public bool $active,
        public array $moduleAccess,
    ) {
    }
}
