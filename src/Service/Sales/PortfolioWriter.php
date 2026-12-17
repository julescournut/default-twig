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

namespace BackOfficeDefaultTwigBundle\Service\Sales;

use BackOfficeDefaultTwigBundle\Repository\SalesRepPortfolioRepository;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFlash;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFormToken;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminLogger;
use BackOfficeDefaultTwigBundle\Service\SaleUnit\RestrictedAdminGuard;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Core\Security\SecurityContext;
use Thelia\Domain\Sales\Service\SalesRepPortfolioService;
use Thelia\Model\Admin;

/**
 * Runs one write of the portfolio tab: the right on the administrators first, then the token,
 * then the administrator the tab belongs to, then the write, and either way the administrator lands
 * back on the tab with a message. An id that names nothing is refused whole, in words that never
 * quote a customer.
 */
final readonly class PortfolioWriter
{
    public const RESOURCE = AdminResources::ADMINISTRATOR;
    public const TAB_ROUTE = 'admin.configuration.administrators.portfolio.view';
    public const LIST_ROUTE = 'admin.configuration.administrators.view';
    public const MAXIMUM_CUSTOMERS = 100;

    public function __construct(
        private AdminAccessChecker $access,
        private AdminFormToken $token,
        private AdminFlash $flash,
        private AdminLogger $adminLogger,
        private RestrictedAdminGuard $restricted,
        private SecurityContext $securityContext,
        private SalesRepPortfolioRepository $portfolios,
        private SalesRepPortfolioService $portfolioService,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    public function mark(Request $request, int $administratorId): Response
    {
        return $this->run($request, $administratorId, function () use ($request, $administratorId): string {
            $salesRep = '1' === (string) $request->request->get('is_sales_rep', '0');
            $this->portfolioService->markSalesRep($administratorId, $salesRep);

            return $salesRep
                ? $this->translator->trans('This administrator is now a sales representative: they only reach the customers of their portfolio.')
                : $this->translator->trans('This administrator is no longer a sales representative.');
        });
    }

    public function assignCustomers(Request $request, int $administratorId): Response
    {
        return $this->run($request, $administratorId, function () use ($request, $administratorId): string {
            $posted = $request->request->all()['customer_ids'] ?? [];
            $ids = [];
            foreach (\is_array($posted) ? $posted : [] as $id) {
                if ((\is_string($id) || \is_int($id)) && ctype_digit((string) $id) && (int) $id > 0) {
                    $ids[(int) $id] = (int) $id;
                }
            }

            if ([] === $ids) {
                throw new PortfolioRefusal($this->translator->trans('Select at least one customer.'));
            }

            if (\count($ids) > self::MAXIMUM_CUSTOMERS) {
                throw new PortfolioRefusal($this->translator->trans('Select 100 customers at most at once.'));
            }

            $written = $this->portfolioService->assignCustomers($administratorId, array_values($ids));

            return 0 === $written
                ? $this->translator->trans('These customers were already in the portfolio.')
                : $this->translator->trans('%count% customer(s) added to the portfolio.', ['%count%' => $written]);
        });
    }

    public function assignCustomerGroup(Request $request, int $administratorId): Response
    {
        return $this->run($request, $administratorId, function () use ($request, $administratorId): string {
            $written = $this->portfolioService->assignCustomerGroup($administratorId, $this->positiveId($request, 'customer_group_id'));

            return $written
                ? $this->translator->trans('The customer group was added to the portfolio.')
                : $this->translator->trans('This customer group was already in the portfolio.');
        });
    }

    public function assignCompany(Request $request, int $administratorId): Response
    {
        return $this->run($request, $administratorId, function () use ($request, $administratorId): string {
            $written = $this->portfolioService->assignCompany($administratorId, $this->positiveId($request, 'company_id'));

            return $written
                ? $this->translator->trans('The company was added to the portfolio.')
                : $this->translator->trans('This company was already in the portfolio.');
        });
    }

    public function unassign(Request $request, int $administratorId): Response
    {
        return $this->run($request, $administratorId, function () use ($request, $administratorId): string {
            $removed = $this->portfolioService->unassign($administratorId, $this->positiveId($request, 'assignment_id'));

            if (!$removed) {
                throw new PortfolioRefusal($this->translator->trans('This assignment no longer exists.'));
            }

            return $this->translator->trans('The assignment was removed from the portfolio.');
        });
    }

    /**
     * @param callable(): string $write returns the message shown once the write is done
     */
    private function run(Request $request, int $administratorId, callable $write): Response
    {
        if ($denied = $this->restricted->denyIfRestricted(self::RESOURCE, AccessManager::UPDATE)) {
            return $denied;
        }

        if ($denied = $this->access->check(self::RESOURCE, [], AccessManager::UPDATE)) {
            return $denied;
        }

        $tab = new RedirectResponse($this->urls->generate(self::TAB_ROUTE, ['administratorId' => $administratorId]));

        if (!$this->token->isValid($request)) {
            return $tab;
        }

        $target = $this->portfolios->findAdministrator($administratorId);

        if (!$target instanceof Admin) {
            $this->flash->add($request, 'error', $this->translator->trans('This administrator does not exist.'));

            return new RedirectResponse($this->urls->generate(self::LIST_ROUTE));
        }

        $current = $this->securityContext->getAdminUser();
        if ($current instanceof Admin && null !== $current->getProfileId() && null === $target->getProfileId()) {
            $this->flash->add($request, 'error', $this->translator->trans('Only a superadministrator can edit a superadministrator account.'));

            return $tab;
        }

        try {
            $message = $write();
        } catch (PortfolioRefusal $refusal) {
            $this->flash->add($request, 'error', $refusal->getMessage());

            return $tab;
        } catch (\InvalidArgumentException) {
            $this->flash->add($request, 'error', $this->translator->trans('Something selected does not exist any more. Nothing was changed.'));

            return $tab;
        }

        $this->adminLogger->log(self::RESOURCE, AccessManager::UPDATE, \sprintf('Portfolio of administrator %d changed', $administratorId), $administratorId);
        $this->flash->add($request, 'success', $message);

        return $tab;
    }

    private function positiveId(Request $request, string $field): int
    {
        $value = $request->request->get($field, '');

        if (!\is_string($value) || !ctype_digit($value) || (int) $value < 1) {
            throw new PortfolioRefusal($this->translator->trans('Nothing was selected.'));
        }

        return (int) $value;
    }
}
