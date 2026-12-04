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
use BackOfficeDefaultTwigBundle\Service\Credit\CreditWriteGate;
use BackOfficeDefaultTwigBundle\Service\Credit\DuePaymentsContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Core\Security\AccessManager;
use Twig\Environment;

/**
 * The due payments: the orders still to be settled, oldest first, with the filters of the customer,
 * the company and the lateness. Reading needs the right to view the customer credit.
 */
final readonly class DuePaymentsController
{
    public function __construct(
        private AdminAccessChecker $access,
        private DuePaymentsContext $context,
        private Environment $twig,
    ) {
    }

    #[Route('/admin/credit/due-payments', name: 'admin.credit.due_payments.list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        if ($denied = $this->access->check(CreditWriteGate::RESOURCE, [], AccessManager::VIEW)) {
            return $denied;
        }

        return new Response($this->twig->render('@BackOfficeDefaultTwig/credit/due-payments/list.html.twig', $this->context->build($request)));
    }
}
