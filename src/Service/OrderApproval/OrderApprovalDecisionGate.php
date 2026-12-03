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

use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFlash;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFormErrorRenderer;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFormToken;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\SecurityContext;
use Thelia\Domain\OrderApproval\Exception\OrderApprovalException;
use Thelia\Domain\OrderApproval\Service\OrderApprovalAdministration;
use Thelia\Model\Admin;

/**
 * Runs one gesture of the administrator on a request: the right to update the orders first, then
 * the token, then the core service that writes the history and the journal of the administration.
 * A refusal of the rules is shown to the administrator, who lands back on the sheet either way.
 */
final readonly class OrderApprovalDecisionGate
{
    public const RESOURCE = OrderApprovalAdministration::RESOURCE;

    public const GENERIC_FAILURE = 'The approval request could not be updated. Please try again.';

    public function __construct(
        private AdminAccessChecker $access,
        private AdminFormToken $token,
        private AdminFormErrorRenderer $errorRenderer,
        private AdminFlash $flash,
        private SecurityContext $securityContext,
        #[Autowire(service: 'translator')]
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param callable(Admin): void $write
     */
    public function run(Request $request, string $actionLabel, string $redirectUrl, string $successMessage, callable $write): Response
    {
        if ($denied = $this->access->check(self::RESOURCE, [], AccessManager::UPDATE)) {
            return $denied;
        }

        $redirect = new RedirectResponse($redirectUrl);

        if (!$this->token->isValid($request)) {
            return $redirect;
        }

        $admin = $this->securityContext->getAdminUser();

        if (!$admin instanceof Admin) {
            return $redirect;
        }

        try {
            $write($admin);
        } catch (OrderApprovalException $refusal) {
            $this->errorRenderer->refuse($this->translator->trans($actionLabel), $refusal->getMessage());

            return $redirect;
        } catch (\Throwable $failure) {
            $this->errorRenderer->refuse($this->translator->trans($actionLabel), $this->translator->trans(self::GENERIC_FAILURE), null, $failure);

            return $redirect;
        }

        $this->flash->add($request, 'success', $this->translator->trans($successMessage));

        return $redirect;
    }
}
