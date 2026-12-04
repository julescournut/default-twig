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
use Symfony\Component\Filesystem\Path;
use Thelia\Core\Translation\Layer\TranslationEntry;
use Thelia\Core\Translation\Layer\TranslationLayerReader;
use Thelia\Core\Translation\Overlay\TranslationOverlayLoader;

/**
 * What the translation screen shows of a surface in one locale: every message, what each theme
 * of the chain and the shop's own translations say, and the layer the editor writes.
 *
 * Every message is rendered: the search and the "missing only" filter run in the browser, and
 * the form sends the changed messages only, so the size of a catalogue never meets the
 * `max_input_vars` limit of PHP.
 */
final readonly class SymfonyTranslationPresenter
{
    public function __construct(
        private TranslationLayerReader $reader,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDirectory,
    ) {
    }

    /**
     * @return array{
     *     domain: string,
     *     themes: list<string>,
     *     edited_layer: string,
     *     edits_project_theme: bool,
     *     edited_file: string,
     *     count: int,
     *     missing_count: int,
     *     rows: list<array{id: string, reference: ?string, themes: array<string, ?string>, overlay: ?string, edited: ?string, shown: ?string, missing: bool, used: bool}>
     * }
     */
    public function present(EditableTranslationSurface $editable, string $locale, bool $developerMode): array
    {
        $surface = $editable->surface;
        $editedLayer = $editable->editedLayer($developerMode);
        $themes = array_map(static fn ($layer): string => $layer->name, $surface->layers);

        $rows = [];
        $missing = 0;

        foreach ($this->reader->read($surface, $locale) as $entry) {
            $themeMessages = $entry->layerMessages;
            unset($themeMessages[TranslationEntry::OVERLAY_LAYER]);

            $missing += $entry->isMissing() ? 1 : 0;
            $rows[] = [
                'id' => $entry->id,
                'reference' => $entry->reference,
                'themes' => $themeMessages,
                'overlay' => $entry->layerMessages[TranslationEntry::OVERLAY_LAYER] ?? null,
                'edited' => $entry->layerMessages[$editedLayer] ?? null,
                'shown' => $entry->message(),
                'missing' => $entry->isMissing(),
                'used' => $entry->used,
            ];
        }

        $editedDirectory = $editable->editsProjectTheme($developerMode) && null !== $editable->projectThemeTranslationsDirectory
            ? $editable->projectThemeTranslationsDirectory
            : $this->projectDirectory.'/'.TranslationOverlayLoader::DIRECTORY;

        return [
            'domain' => $surface->domain,
            'themes' => $themes,
            'edited_layer' => $editedLayer,
            'edits_project_theme' => $editable->editsProjectTheme($developerMode),
            'edited_file' => Path::makeRelative($editedDirectory, $this->projectDirectory).'/'.$surface->domain.'.'.$locale.'.yaml',
            'count' => \count($rows),
            'missing_count' => $missing,
            'rows' => $rows,
        ];
    }
}
