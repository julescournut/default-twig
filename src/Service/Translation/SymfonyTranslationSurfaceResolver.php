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
use Composer\InstalledVersions;
use Thelia\Core\Template\TemplateDefinition;
use Thelia\Core\Template\TemplateService;
use Thelia\Core\Translation\Layer\CatalogueLayer;
use Thelia\Core\Translation\Layer\TranslationEntry;
use Thelia\Core\Translation\Layer\TranslationSurface;

/**
 * Turns a template picked on the translation screen into the surface the framework translator
 * reads for it, when one of the themes of its chain ships a `translations/` directory.
 *
 * The chain comes from the `template.xml` parents, the picked theme first. The layers are the
 * `translations/` directories of the chain, the farthest parent first, so the nearest theme has
 * the last word, as the translator reads them. The sources are the theme directories.
 *
 * The back office templates translate without a domain (`messages`) into the `backoffice`
 * catalogue, which the back office reads first on /admin; the e-mail and PDF templates name their
 * domain.
 */
final readonly class SymfonyTranslationSurfaceResolver
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> template subdirectory, catalogue domain and source domains, by screen item */
    private const array ITEMS = [
        'fo' => [TemplateDefinition::FRONT_OFFICE_SUBDIR, 'messages', []],
        'bo' => [TemplateDefinition::BACK_OFFICE_SUBDIR, 'backoffice', ['messages']],
        'pf' => [TemplateDefinition::PDF_SUBDIR, 'pdf', []],
        'ma' => [TemplateDefinition::EMAIL_SUBDIR, 'email', []],
    ];

    private const string TEMPLATE_NAME_PATTERN = '/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/';

    /** @var \Closure(string, string): list<string> */
    private \Closure $templateChain;

    /** @var \Closure(): list<string> */
    private \Closure $composerInstallPaths;

    /**
     * @param (\Closure(string, string): list<string>)|null $templateChain        the directories of the chain of a template, the template first
     * @param (\Closure(): list<string>)|null               $composerInstallPaths the directories Composer installed packages into
     */
    public function __construct(?\Closure $templateChain = null, ?\Closure $composerInstallPaths = null)
    {
        $this->templateChain = $templateChain ?? TemplateService::getTemplateChainAbsolutePath(...);
        $this->composerInstallPaths = $composerInstallPaths ?? self::installedPackagePaths(...);
    }

    public function resolve(string $item, string $templateName): ?EditableTranslationSurface
    {
        if (!isset(self::ITEMS[$item]) || '..' === $templateName || 1 !== preg_match(self::TEMPLATE_NAME_PATTERN, $templateName)) {
            return null;
        }

        [$subdirectory, $domain, $sourceDomains] = self::ITEMS[$item];
        $chain = ($this->templateChain)($subdirectory, $templateName);

        $layers = [];

        foreach (array_reverse($chain) as $themeDirectory) {
            if (is_dir($themeDirectory.'/translations')) {
                $layers[] = new CatalogueLayer(self::layerName($themeDirectory), $themeDirectory.'/translations');
            }
        }

        if ([] === $layers) {
            return null;
        }

        $nearest = $chain[0];
        $developerModeWritesNearest = !$this->installedByComposer($nearest)
            && self::readsYamlCatalogues($subdirectory, $nearest.'/translations', $domain);

        return new EditableTranslationSurface(
            new TranslationSurface($domain, $chain, $layers, $sourceDomains),
            $developerModeWritesNearest ? $nearest.'/translations' : null,
            $developerModeWritesNearest ? self::layerName($nearest) : null,
        );
    }

    /**
     * The developer mode writes `<domain>.<locale>.yaml`. The translator reads only the `.php`
     * catalogues of the e-mail and PDF themes, and a theme that keeps the domain in `.php` files
     * would keep their wording beside the YAML one: the shop's own translations are edited instead.
     */
    private static function readsYamlCatalogues(string $subdirectory, string $translationsDirectory, string $domain): bool
    {
        if (\in_array($subdirectory, [TemplateDefinition::EMAIL_SUBDIR, TemplateDefinition::PDF_SUBDIR], true)) {
            return false;
        }

        return [] === (glob($translationsDirectory.'/'.$domain.'.*.php') ?: []);
    }

    private function installedByComposer(string $themeDirectory): bool
    {
        $theme = self::realPath($themeDirectory);

        foreach (($this->composerInstallPaths)() as $installPath) {
            if (self::realPath($installPath) === $theme) {
                return true;
            }
        }

        return false;
    }

    private static function layerName(string $themeDirectory): string
    {
        $name = basename($themeDirectory);

        return TranslationEntry::OVERLAY_LAYER === $name ? $name.' (theme)' : $name;
    }

    /** @return list<string> */
    private static function installedPackagePaths(): array
    {
        $paths = [];

        foreach (InstalledVersions::getInstalledPackages() as $package) {
            $path = InstalledVersions::getInstallPath($package);

            if (null !== $path) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private static function realPath(string $path): string
    {
        return rtrim(realpath($path) ?: $path, '/');
    }
}
