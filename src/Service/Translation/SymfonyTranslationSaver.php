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

namespace BackOfficeDefaultTwigBundle\Service\Translation;

use BackOfficeDefaultTwigBundle\DTO\Translation\EditableTranslationSurface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Thelia\Core\Translation\Layer\TranslationLayerReader;
use Thelia\Core\Translation\Overlay\TranslationOverlayWriter;

/**
 * Saves the messages changed on the translation screen, and only those: to the shop's own
 * translations, or, in developer mode, to the catalogue of the theme the project owns.
 *
 * Every change is checked first and nothing is written when one is refused: a message the
 * surface does not list, or a translation that breaks the format of its reference. An empty
 * translation removes the message from the edited layer, so the layers below show again.
 */
final readonly class SymfonyTranslationSaver
{
    public const string UNKNOWN_MESSAGE = 'unknown';

    public function __construct(
        private TranslationLayerReader $reader,
        private TranslationOverlayWriter $overlayWriter,
        private MessageFormatCheck $formatCheck,
        #[Autowire('%kernel.cache_dir%/translations')]
        private string $translatorCacheDirectory,
    ) {
    }

    /**
     * @param array<string, string|null> $changes the new translation by message id; empty or null removes it
     *
     * @return array<string, string> why each refused message is refused, by message id; empty when everything was saved
     */
    public function save(EditableTranslationSurface $editable, string $locale, array $changes, bool $developerMode): array
    {
        if ([] === $changes) {
            return [];
        }

        $references = [];

        foreach ($this->reader->read($editable->surface, $locale) as $entry) {
            $references[$entry->id] = $entry->reference ?? $entry->id;
        }

        $messages = [];
        $refused = [];

        foreach ($changes as $id => $translation) {
            $id = (string) $id;
            $translation = '' === $translation ? null : $translation;

            if (!isset($references[$id])) {
                $refused[$id] = self::UNKNOWN_MESSAGE;

                continue;
            }

            if (null !== $translation && null !== $violation = $this->formatCheck->violation($references[$id], $translation)) {
                $refused[$id] = $violation;

                continue;
            }

            $messages[$id] = $translation;
        }

        if ([] !== $refused) {
            return $refused;
        }

        $this->writer($editable, $developerMode)->write($editable->surface->domain, $locale, $messages);

        return [];
    }

    private function writer(EditableTranslationSurface $editable, bool $developerMode): TranslationOverlayWriter
    {
        if (!$editable->editsProjectTheme($developerMode) || null === $editable->projectThemeTranslationsDirectory) {
            return $this->overlayWriter;
        }

        // The overlay writer keeps the other entries of the file and drops the compiled
        // catalogues: what a versioned catalogue of the project theme needs as well.
        return new TranslationOverlayWriter($editable->projectThemeTranslationsDirectory, $this->translatorCacheDirectory);
    }
}
