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

use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\SecurityContext;
use Thelia\Model\Admin;

/**
 * The administrator the credit writes are made by: the core services take them as an argument and
 * keep them with what was written.
 */
final readonly class CreditAdministrator
{
    public function __construct(
        private SecurityContext $security,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws CreditRefusedException
     */
    public function current(): Admin
    {
        $admin = $this->security->getAdminUser();

        return $admin instanceof Admin
            ? $admin
            : throw new CreditRefusedException($this->translator->trans('You must be signed in to the back office to do this.'));
    }
}
