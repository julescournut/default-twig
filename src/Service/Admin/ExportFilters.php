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

namespace BackOfficeDefaultTwigBundle\Service\Admin;

/**
 * The filters a screen hands to an export it opens (`filters[name]=value`): plain values only, a
 * bounded number of them. What a filter means is the export's to read; here nothing but the shape
 * of the request is checked, so that a request cannot fill a job row with anything else.
 */
final class ExportFilters
{
    public const MAXIMUM = 10;

    private const NAME = '/^[a-z][a-z0-9_]{0,39}$/';

    private const VALUE_LENGTH = 100;

    private function __construct()
    {
    }

    /**
     * @return array<string, string>
     */
    public static function clean(mixed $raw): array
    {
        $filters = [];

        if (!\is_array($raw)) {
            return $filters;
        }

        foreach ($raw as $name => $value) {
            if (\count($filters) >= self::MAXIMUM) {
                break;
            }

            if (\is_string($name) && 1 === preg_match(self::NAME, $name) && (\is_string($value) || \is_int($value)) && mb_strlen((string) $value) <= self::VALUE_LENGTH && '' !== (string) $value) {
                $filters[$name] = (string) $value;
            }
        }

        return $filters;
    }
}
