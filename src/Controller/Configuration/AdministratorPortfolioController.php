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

namespace BackOfficeDefaultTwigBundle\Controller\Configuration;

use BackOfficeDefaultTwigBundle\Repository\SalesRepPortfolioRepository;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioTabContext;
use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioWriter;
use BackOfficeDefaultTwigBundle\Service\SaleUnit\RestrictedAdminGuard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Core\Security\AccessManager;
use Twig\Environment;

/**
 * The portfolio tab of an administrator: the sales representative marker and the customers, the
 * customer groups and the companies the administrator reaches once marked. Under the right on the
 * administrators, like the sheet it belongs to.
 */
#[Route('/admin/configuration/administrators/{administratorId}/portfolio', name: 'admin.configuration.administrators.portfolio.', requirements: ['administratorId' => '\d+'])]
final class AdministratorPortfolioController
{
    private const TEMPLATE = '@BackOfficeDefaultTwig/configuration/administrator/portfolio.html.twig';

    public function __construct(
        private readonly AdminAccessChecker $access,
        private readonly RestrictedAdminGuard $restricted,
        private readonly SalesRepPortfolioRepository $portfolios,
        private readonly PortfolioTabContext $context,
        private readonly PortfolioWriter $writer,
        private readonly Environment $twig,
    ) {
    }

    #[Route('', name: 'view', methods: ['GET'])]
    public function view(Request $request, int $administratorId): Response
    {
        if ($denied = $this->restricted->denyIfRestricted(PortfolioWriter::RESOURCE, AccessManager::VIEW)) {
            return $denied;
        }

        if ($denied = $this->access->check(PortfolioWriter::RESOURCE, [], AccessManager::VIEW)) {
            return $denied;
        }

        $administrator = $this->portfolios->findAdministrator($administratorId) ?? throw new NotFoundHttpException('Administrator not found');

        return new Response($this->twig->render(self::TEMPLATE, $this->context->build(
            $administrator,
            $request->query->getInt('page', 1),
            $this->text($request, 'customer_q'),
            $this->text($request, 'company_q'),
            $request->getLocale(),
        )));
    }

    #[Route('/mark', name: 'mark', methods: ['POST'])]
    public function mark(Request $request, int $administratorId): Response
    {
        return $this->writer->mark($request, $administratorId);
    }

    #[Route('/customers', name: 'assign-customers', methods: ['POST'])]
    public function assignCustomers(Request $request, int $administratorId): Response
    {
        return $this->writer->assignCustomers($request, $administratorId);
    }

    #[Route('/customer-group', name: 'assign-group', methods: ['POST'])]
    public function assignCustomerGroup(Request $request, int $administratorId): Response
    {
        return $this->writer->assignCustomerGroup($request, $administratorId);
    }

    #[Route('/company', name: 'assign-company', methods: ['POST'])]
    public function assignCompany(Request $request, int $administratorId): Response
    {
        return $this->writer->assignCompany($request, $administratorId);
    }

    #[Route('/unassign', name: 'unassign', methods: ['POST'])]
    public function unassign(Request $request, int $administratorId): Response
    {
        return $this->writer->unassign($request, $administratorId);
    }

    private function text(Request $request, string $key): string
    {
        return trim((string) $request->query->get($key, ''));
    }
}
