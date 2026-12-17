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

use BackOfficeDefaultTwigBundle\Service\Sales\PortfolioAccess;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thelia\Core\Security\AccessManager;
use Thelia\Domain\DataTransfer\Export\ResourceRestrictedExportInterface;
use Thelia\Domain\DataTransfer\Export\ShopWideExportInterface;
use Thelia\Model\Export;

/**
 * The right an export asks for on top of the right on the exports: an export that holds data of a
 * resource of its own (the due payments, which list what customers owe) is listed, opened and launched
 * only by an administrator who holds that resource, and its launch is entered in the admin log.
 */
final readonly class ExportAccess
{
    public function __construct(
        private AdminAccessChecker $access,
        private AdminLogger $adminLogger,
        private PortfolioAccess $portfolio,
    ) {
    }

    public function requiredResource(Export $export): ?string
    {
        if (!$export->isHandlerAvailable()) {
            return null;
        }

        $handler = $export->getHandleClassInstance();

        return $handler instanceof ResourceRestrictedExportInterface ? $handler->requiredResource() : null;
    }

    /**
     * The refusal an administrator gets for an export of a resource they do not hold, null when the export is open to them.
     */
    public function check(Export $export): ?Response
    {
        if ($this->hiddenFromSalesRep($export)) {
            throw new NotFoundHttpException();
        }

        $resource = $this->requiredResource($export);

        return null === $resource ? null : $this->access->check($resource, [], AccessManager::VIEW);
    }

    public function mayRun(Export $export): bool
    {
        if ($this->hiddenFromSalesRep($export)) {
            return false;
        }

        $resource = $this->requiredResource($export);

        return null === $resource || $this->access->canView($resource);
    }

    /**
     * Enters the launch of an export of a restricted resource in the admin log, with its author.
     */
    public function logLaunch(Export $export, Request $request): void
    {
        $resource = $this->requiredResource($export);
        if (null === $resource) {
            return;
        }

        $this->adminLogger->log($resource, AccessManager::VIEW, \sprintf('Export %s launched in format %d', (string) $export->getRef(), (int) $request->request->get('serializer', 0)), (int) $export->getId());
    }

    /**
     * An export of the whole shop that no portfolio narrows does not exist for a sales representative.
     */
    private function hiddenFromSalesRep(Export $export): bool
    {
        return $this->portfolio->isRestricted()
            && $export->isHandlerAvailable()
            && $export->getHandleClassInstance() instanceof ShopWideExportInterface;
    }
}
