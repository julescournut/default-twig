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

namespace BackOfficeDefaultTwigBundle\Service\ImpersonationLog;

use BackOfficeDefaultTwigBundle\Service\Customer\CustomerCell;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Model\ImpersonationLog;

/**
 * One row of the impersonation log table: dates in the language of the screen, the end reason as a
 * labelled badge, the customer linked to their sheet. The login of the administrator is the one
 * kept in the log, the administrator may have been deleted since.
 */
final readonly class ImpersonationLogRowPresenter
{
    public const RUNNING = 'running';

    private const BADGES = [
        self::RUNNING => 'info',
        'resumed' => 'success',
        'out_of_portfolio' => 'warning',
        'revoked' => 'danger',
        'admin_logout' => 'secondary',
        'expired' => 'secondary',
    ];

    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<ImpersonationLog>                                                             $logs
     * @param array<int, array{ref: string, firstname: string, lastname: string, email: string}> $customers by id
     *
     * @return list<array<string, mixed>>
     */
    public function rows(array $logs, array $customers, string $locale): array
    {
        $dates = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT);
        $rows = [];

        foreach ($logs as $log) {
            $state = $this->state($log);

            $rows[] = [
                'id' => (int) $log->getId(),
                'started_at' => (string) $dates->format($log->getStartedAt()),
                'ended_at' => null === $log->getEndedAt() ? '-' : (string) $dates->format($log->getEndedAt()),
                'end_state' => $state,
                'end_label' => $this->stateLabel($state),
                'admin' => (string) $log->getAdminLogin(),
                'customer_html' => $this->customerCell((int) $log->getCustomerId(), $customers),
                'ip_address' => (string) ($log->getIpAddress() ?? '-'),
                'orders_count' => (string) $log->getOrdersCount(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, string> the label by end state, running included
     */
    private function stateLabels(): array
    {
        return [
            self::RUNNING => $this->translator->trans('Running'),
            'resumed' => $this->translator->trans('Resumed by the administrator'),
            'out_of_portfolio' => $this->translator->trans('Customer left the portfolio'),
            'revoked' => $this->translator->trans('Right revoked'),
            'admin_logout' => $this->translator->trans('Administrator logged out'),
            'expired' => $this->translator->trans('Expired'),
        ];
    }

    private function state(ImpersonationLog $log): string
    {
        $reason = $log->getEndReason();

        return null === $reason || '' === $reason ? self::RUNNING : $reason;
    }

    private function stateLabel(string $state): string
    {
        return $this->stateLabels()[$state] ?? $state;
    }

    /**
     * @param array<int, array{ref: string, firstname: string, lastname: string, email: string}> $customers
     */
    private function customerCell(int $customerId, array $customers): string
    {
        $customer = $customers[$customerId] ?? null;

        if (null === $customer) {
            return '<span class="text-muted">'.htmlspecialchars($this->translator->trans('Deleted customer #%id%', ['%id%' => $customerId])).'</span>';
        }

        return CustomerCell::html(
            $this->urls->generate('admin.customer.update.view', ['customer_id' => $customerId]),
            $customer['firstname'],
            $customer['lastname'],
            $customer['email'],
            compact: true,
        );
    }

    /**
     * @return array<string, string> the badge variant by end state
     */
    public static function badges(): array
    {
        return self::BADGES;
    }
}
