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

namespace BackOfficeDefaultTwigBundle\DTO\Translation;

use Thelia\Core\Translation\Layer\TranslationEntry;
use Thelia\Core\Translation\Layer\TranslationSurface;

/**
 * A theme whose Twig templates translate through the framework translator, as the translation
 * screen edits it: the surface the core reads, and the `translations/` directory of the nearest
 * theme of the chain when the project owns that theme (Composer did not install it) and the
 * translator reads its catalogues of the domain in YAML.
 *
 * The shop's own translations (the overlay) are edited, unless developer mode is on and the
 * project owns the nearest theme: then its versioned catalogue is.
 */
final readonly class EditableTranslationSurface
{
    public function __construct(
        public TranslationSurface $surface,
        public ?string $projectThemeTranslationsDirectory,
        public ?string $projectThemeLayer,
    ) {
    }

    public function editsProjectTheme(bool $developerMode): bool
    {
        return $developerMode && null !== $this->projectThemeTranslationsDirectory;
    }

    /** The layer the editor writes: the overlay, or the project theme in developer mode. */
    public function editedLayer(bool $developerMode): string
    {
        return $this->editsProjectTheme($developerMode) && null !== $this->projectThemeLayer
            ? $this->projectThemeLayer
            : TranslationEntry::OVERLAY_LAYER;
    }
}
