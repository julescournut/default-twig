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

use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\ImpersonationLog\ImpersonationLogContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Twig\Environment;

/**
 * The times an administrator acted on behalf of a customer, the latest first. Reading needs the
 * right to view the impersonation log.
 */
final readonly class ImpersonationLogController
{
    public function __construct(
        private AdminAccessChecker $access,
        private ImpersonationLogContext $context,
        private Environment $twig,
    ) {
    }

    #[Route('/admin/configuration/impersonation-log', name: ImpersonationLogContext::ROUTE, methods: ['GET'])]
    public function view(Request $request): Response
    {
        if ($denied = $this->access->check(AdminResources::CUSTOMER_IMPERSONATION_LOG, [], AccessManager::VIEW)) {
            return $denied;
        }

        return new Response($this->twig->render('@BackOfficeDefaultTwig/configuration/impersonation-log/list.html.twig', $this->context->build($request)));
    }
}
