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

namespace BackOfficeDefaultTwigBundle\Controller\Credit;

use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Credit\CreditAccountContext;
use BackOfficeDefaultTwigBundle\Service\Credit\CreditAdministrator;
use BackOfficeDefaultTwigBundle\Service\Credit\CreditRefusedException;
use BackOfficeDefaultTwigBundle\Service\Credit\CreditWriteGate;
use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioAccess;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\Credit\Service\CreditAccountService;
use Thelia\Model\Customer;
use Thelia\Model\CustomerQuery;
use Twig\Environment;

/**
 * The account tab of a customer: what they owe, what they may owe, the orders and settlements behind
 * it, and the decisions only the shop takes (block, one-off overrun). Reading needs the right to view
 * the credit, every write the right to update it, and a token.
 */
#[Route('/admin/customer/{customer_id}/account', name: 'admin.customer.account.', requirements: ['customer_id' => '\d+'])]
final class CustomerAccountController
{
    public const BLOCK_LABEL = 'Customer account block';
    public const UNBLOCK_LABEL = 'Customer account unblock';
    public const OVERRIDE_LABEL = 'Customer account overrun';
    public const REVOKE_LABEL = 'Customer account overrun revocation';

    private const VIEW_ROUTE = 'admin.customer.account.view';

    public function __construct(
        private readonly AdminAccessChecker $access,
        private readonly CreditWriteGate $gate,
        private readonly CreditAccountContext $context,
        private readonly CreditAccountService $accounts,
        private readonly CreditAdministrator $administrator,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
        private readonly PortfolioAccess $portfolio,
    ) {
    }

    #[Route('', name: 'view', methods: ['GET'])]
    public function view(int $customer_id, Request $request): Response
    {
        if ($denied = $this->access->check(CreditWriteGate::RESOURCE, [], AccessManager::VIEW)) {
            return $denied;
        }
        // The account sits on the customer sheet: the customer is read through the right on the credit, not the one on the customers.
        $this->portfolio->assertReaches($customer_id);
        $customer = CustomerQuery::create()->findPk($customer_id);
        if (null === $customer) {
            return new RedirectResponse($this->urls->generate('admin.customers'));
        }

        return new Response($this->twig->render('@BackOfficeDefaultTwig/credit/account/view.html.twig', $this->context->build(
            $customer,
            $request->getLocale(),
            (int) $request->query->get('orders_page', 1),
            (int) $request->query->get('settlements_page', 1),
            '1' === $request->query->get('recalculate'),
        ) + ['can_view_customer' => $this->access->canView(AdminResources::CUSTOMER)]));
    }

    #[Route('/block', name: 'block', methods: ['POST'])]
    public function block(int $customer_id, Request $request): Response
    {
        return $this->write($customer_id, $request, self::BLOCK_LABEL, 'Account blocked.', function (Customer $customer): string {
            $this->accounts->block($customer, $this->administrator->current());

            return \sprintf('Credit account of the customer %d blocked', $customer->getId());
        });
    }

    #[Route('/unblock', name: 'unblock', methods: ['POST'])]
    public function unblock(int $customer_id, Request $request): Response
    {
        return $this->write($customer_id, $request, self::UNBLOCK_LABEL, 'Account unblocked.', function (Customer $customer): string {
            $this->accounts->unblock($customer, $this->administrator->current());

            return \sprintf('Credit account of the customer %d unblocked', $customer->getId());
        });
    }

    #[Route('/override', name: 'override', methods: ['POST'])]
    public function override(int $customer_id, Request $request): Response
    {
        $day = trim((string) $request->request->get('override_until', ''));

        return $this->write($customer_id, $request, self::OVERRIDE_LABEL, 'One-off overrun allowed.', function (Customer $customer) use ($day): string {
            $date = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
            if (false === $date || $date->format('Y-m-d') !== $day) {
                throw new CreditRefusedException($this->translator->trans('Choose the day until which the overrun is allowed.'));
            }
            // The overrun lasts to the end of the day chosen.
            $until = $date->setTime(23, 59, 59);
            $this->accounts->grantOverride($customer, $until, $this->administrator->current());

            return \sprintf('One-off overrun of the credit of the customer %d allowed until %s', $customer->getId(), $until->format('Y-m-d H:i:s'));
        });
    }

    #[Route('/override/revoke', name: 'override_revoke', methods: ['POST'])]
    public function revoke(int $customer_id, Request $request): Response
    {
        return $this->write($customer_id, $request, self::REVOKE_LABEL, 'One-off overrun revoked.', function (Customer $customer): string {
            $this->accounts->revokeOverride($customer, $this->administrator->current());

            return \sprintf('One-off overrun of the credit of the customer %d revoked', $customer->getId());
        });
    }

    /**
     * @param callable(Customer): string $write
     */
    private function write(int $customerId, Request $request, string $label, string $success, callable $write): Response
    {
        $this->portfolio->assertReaches($customerId);
        $back = $this->urls->generate(self::VIEW_ROUTE, ['customer_id' => $customerId]);

        return $this->gate->run($request, AccessManager::UPDATE, $label, $back, $customerId, $success, function () use ($customerId, $write): string {
            $customer = CustomerQuery::create()->findPk($customerId)
                ?? throw new CreditRefusedException($this->translator->trans('This customer does not exist.'));

            return $write($customer);
        });
    }
}
