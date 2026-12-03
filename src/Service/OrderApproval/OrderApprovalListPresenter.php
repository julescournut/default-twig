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

namespace BackOfficeDefaultTwigBundle\Service\OrderApproval;

use BackOfficeDefaultTwigBundle\UiComponents\DataTable\RowAction;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\OrderApproval\DTO\OrderApprovalSummary;
use Thelia\Domain\OrderApproval\OrderApprovalStatus;

/**
 * Shapes the requests of the core reader for the list and the sheet: the state as a labelled
 * badge, the amounts and the dates in the language of the screen.
 */
final readonly class OrderApprovalListPresenter
{
    private const BADGES = [
        'pending' => 'warning',
        'accepted' => 'success',
        'rejected' => 'danger',
        'expired' => 'secondary',
        'cancelled' => 'secondary',
    ];

    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<OrderApprovalSummary> $summaries
     *
     * @return list<array<string, mixed>>
     */
    public function rows(array $summaries, string $locale): array
    {
        $rows = [];

        foreach ($summaries as $summary) {
            $rows[] = [
                'id' => $summary->id,
                'company' => $summary->companyName,
                'requester' => $summary->requesterName ?? '-',
                'total' => self::money($summary->totalAmount, $summary->currencyCode, $locale),
                'created_at' => self::date($summary->createdAt, $locale),
                'expires_at' => self::date($summary->expiresAt, $locale),
                'state' => $summary->status->value,
                'state_label' => $this->statusLabel($summary->status),
                '_actions' => [
                    new RowAction(
                        kind: 'view',
                        label: $this->translator->trans('View'),
                        href: $this->urls->generate('admin.order-approval.view', ['approval_id' => $summary->id]),
                        grantedAttribute: AccessManager::VIEW,
                        grantedSubject: AdminResources::ORDER,
                    ),
                ],
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, string> the badge colour of each state, for the state column
     */
    public static function badges(): array
    {
        return self::BADGES;
    }

    public function statusLabel(OrderApprovalStatus $status): string
    {
        return match ($status) {
            OrderApprovalStatus::Pending => $this->translator->trans('Request pending'),
            OrderApprovalStatus::Accepted => $this->translator->trans('Request accepted'),
            OrderApprovalStatus::Rejected => $this->translator->trans('Request rejected'),
            OrderApprovalStatus::Expired => $this->translator->trans('Request expired'),
            OrderApprovalStatus::Cancelled => $this->translator->trans('Request closed'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function statusChoices(): array
    {
        return array_map(
            fn (OrderApprovalStatus $status): array => ['value' => $status->value, 'label' => $this->statusLabel($status)],
            OrderApprovalStatus::cases(),
        );
    }

    public static function money(string $amount, string $currencyCode, string $locale): string
    {
        $formatter = new \NumberFormatter(str_replace('_', '-', $locale), \NumberFormatter::CURRENCY);

        return $formatter->formatCurrency((float) $amount, $currencyCode);
    }

    public static function date(\DateTimeInterface $date, string $locale): string
    {
        $formatter = new \IntlDateFormatter(str_replace('_', '-', $locale), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT);
        $formatted = $formatter->format($date);

        return false === $formatted ? $date->format('Y-m-d H:i') : $formatted;
    }
}
