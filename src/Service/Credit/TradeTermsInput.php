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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Domain\Credit\Service\CreditAmount;
use Thelia\Domain\TradeTerms\PaymentDelayStart;
use Thelia\Domain\TradeTerms\TradeTermsModuleAccess;

/**
 * Reads the form of a set of trade terms and refuses what the columns do not hold: a blank amount
 * is no value (no limit, no discount), the amounts are written the way an administrator types them.
 */
final readonly class TradeTermsInput
{
    private const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/';
    private const MAXIMUM_DELAY = 3650;
    private const MAXIMUM_PRIORITY = 100000;

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws CreditRefusedException
     */
    public function read(Request $request): TradeTermsData
    {
        $post = $request->request;
        [$code, $title] = $this->identity($request);

        $delay = trim((string) $post->get('payment_delay_days', '0'));
        if (1 !== preg_match('/^\d{1,4}$/', $delay) || (int) $delay > self::MAXIMUM_DELAY) {
            throw new CreditRefusedException($this->translator->trans('The payment delay is a number of days, between 0 and 3650.'));
        }

        $start = PaymentDelayStart::tryFrom((string) $post->get('payment_delay_start', ''))
            ?? throw new CreditRefusedException($this->translator->trans('Choose where the payment delay starts.'));

        $priority = trim((string) $post->get('priority', '100'));
        if (1 !== preg_match('/^\d{1,6}$/', $priority) || (int) $priority > self::MAXIMUM_PRIORITY) {
            throw new CreditRefusedException($this->translator->trans('The priority is a whole number, the lowest first.'));
        }

        $discount = $this->amount($post->get('early_payment_discount'), 'The early payment discount is a percentage between 0 and 100.');
        if (null !== $discount && CreditAmount::compare($discount, '100') > 0) {
            throw new CreditRefusedException($this->translator->trans('The early payment discount is a percentage between 0 and 100.'));
        }

        return new TradeTermsData(
            $code,
            $title,
            (int) $delay,
            $start->value,
            $discount,
            $this->amount($post->get('free_shipping_from'), 'The free delivery threshold is an amount, zero or more.'),
            $this->amount($post->get('credit_limit'), 'The credit limit is an amount, zero or more.'),
            (int) $priority,
            $post->getBoolean('active'),
            $this->moduleAccess($request),
        );
    }

    /**
     * A new set takes the defaults of the model (no delay, priority 100, active, no module rule): the
     * code and the title are what the creation asks for, the rest is set on the sheet.
     *
     * @throws CreditRefusedException
     */
    public function readCreation(Request $request): TradeTermsData
    {
        [$code, $title] = $this->identity($request);

        return new TradeTermsData($code, $title, 0, PaymentDelayStart::InvoiceDate->value, null, null, null, 100, true, []);
    }

    /**
     * @return array{string, string|null}
     */
    private function identity(Request $request): array
    {
        $code = trim((string) $request->request->get('code', ''));
        if (1 !== preg_match(self::CODE_PATTERN, $code)) {
            throw new CreditRefusedException($this->translator->trans('The code holds letters, digits, dots, dashes and underscores, 64 characters at most.'));
        }

        $title = trim((string) $request->request->get('title', ''));
        if (mb_strlen($title) > 255) {
            throw new CreditRefusedException($this->translator->trans('The title holds 255 characters at most.'));
        }

        return [$code, '' === $title ? null : $title];
    }

    private function amount(mixed $value, string $refusal): ?string
    {
        $value = str_replace(',', '.', trim((string) $value));
        if ('' === $value) {
            return null;
        }

        if (!CreditAmount::isValid($value) || CreditAmount::compare($value, '0') < 0) {
            throw new CreditRefusedException($this->translator->trans($refusal));
        }

        return CreditAmount::normalize($value);
    }

    /**
     * @return array<int, string>
     */
    private function moduleAccess(Request $request): array
    {
        $access = [];
        foreach ($request->request->all('module_access') as $moduleId => $value) {
            $mode = TradeTermsModuleAccess::tryFrom((string) $value);
            if (null !== $mode && (int) $moduleId > 0) {
                $access[(int) $moduleId] = $mode->value;
            }
        }

        return $access;
    }
}
