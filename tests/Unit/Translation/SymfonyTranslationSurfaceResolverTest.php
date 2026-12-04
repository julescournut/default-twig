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

namespace BackOfficeDefaultTwigBundle\Tests\Unit\Translation;

use BackOfficeDefaultTwigBundle\Service\Translation\SymfonyTranslationSurfaceResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Thelia\Core\Translation\Layer\CatalogueLayer;
use Thelia\Core\Translation\Layer\TranslationEntry;

/**
 * The surface of a template picked on the translation screen: its chain of themes, the farthest
 * parent first, and the theme the developer mode may write, which is never one Composer installed.
 */
final class SymfonyTranslationSurfaceResolverTest extends TestCase
{
    private string $root;

    /** @var list<array{string, string}> */
    private array $chainRequests = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bo-translation-surfaces-'.uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->mkdir([
            $this->root.'/frontOffice/package/translations',
            $this->root.'/frontOffice/middle',
            $this->root.'/frontOffice/child/translations',
            $this->root.'/frontOffice/smarty',
            $this->root.'/backOffice/default-twig/translations',
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testTheLayersAreTheCataloguesOfTheChainTheFarthestParentFirst(): void
    {
        $editable = $this->resolver()->resolve('fo', 'child');

        self::assertNotNull($editable);
        self::assertSame(['frontOffice', 'child'], $this->chainRequests[0]);
        self::assertSame('messages', $editable->surface->domain);
        self::assertSame(['messages'], $editable->surface->sourceDomains);
        self::assertSame(
            [['package', $this->root.'/frontOffice/package/translations'], ['child', $this->root.'/frontOffice/child/translations']],
            array_map(static fn (CatalogueLayer $layer): array => [$layer->name, $layer->directory], $editable->surface->layers),
            'A theme of the chain without catalogue adds no layer; the nearest theme comes last.',
        );
        self::assertSame($this->chain('child'), $editable->surface->sourceDirectories, 'Every theme of the chain is read for the texts its templates translate.');
    }

    public function testTheDeveloperModeWritesTheNearestThemeWhenTheProjectOwnsIt(): void
    {
        $editable = $this->resolver()->resolve('fo', 'child');

        self::assertNotNull($editable);
        self::assertSame($this->root.'/frontOffice/child/translations', $editable->projectThemeTranslationsDirectory);
        self::assertSame('child', $editable->editedLayer(true));
        self::assertSame(TranslationEntry::OVERLAY_LAYER, $editable->editedLayer(false), 'Out of developer mode, the shop\'s own translations are edited.');
    }

    public function testATemplateComposerInstalledIsNeverWrittenEvenInDeveloperMode(): void
    {
        $editable = $this->resolver()->resolve('fo', 'package');

        self::assertNotNull($editable);
        self::assertNull($editable->projectThemeTranslationsDirectory);
        self::assertFalse($editable->editsProjectTheme(true));
        self::assertSame(TranslationEntry::OVERLAY_LAYER, $editable->editedLayer(true));
    }

    public function testTheDeveloperModeNeverWritesAnEmailOrPdfThemeTheTranslatorOnlyReadsInPhp(): void
    {
        (new Filesystem())->mkdir([$this->root.'/email/project/translations', $this->root.'/pdf/project/translations']);

        foreach (['ma' => 'email', 'pf' => 'pdf'] as $item => $type) {
            $editable = $this->resolver()->resolve($item, 'project');

            self::assertNotNull($editable, $type);
            self::assertNull($editable->projectThemeTranslationsDirectory, $type);
            self::assertSame(TranslationEntry::OVERLAY_LAYER, $editable->editedLayer(true), $type.': a YAML catalogue there would never be read.');
        }
    }

    public function testTheDeveloperModeLeavesAThemeThatKeepsTheDomainInPhpToTheShopsOwnTranslations(): void
    {
        (new Filesystem())->dumpFile($this->root.'/backOffice/default-twig/translations/backoffice.fr_FR.php', "<?php\n\nreturn [];\n");
        (new Filesystem())->dumpFile($this->root.'/frontOffice/child/translations/messages.fr_FR.php', "<?php\n\nreturn [];\n");

        $backOffice = $this->resolver([])->resolve('bo', 'default-twig');
        $front = $this->resolver()->resolve('fo', 'child');

        self::assertNotNull($backOffice);
        self::assertNotNull($front);
        self::assertNull($backOffice->projectThemeTranslationsDirectory, 'Emptying a row would only drop it from a YAML file next to the PHP catalogue.');
        self::assertSame(TranslationEntry::OVERLAY_LAYER, $front->editedLayer(true));
    }

    public function testTheBackOfficeTemplatesTranslateWithoutDomainIntoTheBackOfficeCatalogue(): void
    {
        $editable = $this->resolver()->resolve('bo', 'default-twig');

        self::assertNotNull($editable);
        self::assertSame('backoffice', $editable->surface->domain);
        self::assertSame(['messages'], $editable->surface->sourceDomains);
    }

    public function testTheEmailAndPdfTemplatesTranslateIntoTheirOwnDomain(): void
    {
        (new Filesystem())->mkdir([$this->root.'/email/default/translations', $this->root.'/pdf/default/translations']);

        self::assertSame('email', $this->resolver()->resolve('ma', 'default')?->surface->domain);
        self::assertSame('pdf', $this->resolver()->resolve('pf', 'default')?->surface->domain);
    }

    public function testATemplateWithoutCatalogueInItsChainIsLeftToTheTheliaEditor(): void
    {
        self::assertNull($this->resolver()->resolve('fo', 'smarty'));
        self::assertNull($this->resolver()->resolve('fo', 'unknown'));
        self::assertNull($this->resolver()->resolve('mo', 'child'), 'Modules and the core are not templates.');
    }

    public function testATemplateNameNeverLeadsOutOfItsTemplateDirectory(): void
    {
        foreach (['..', '../backOffice/default-twig', 'child/../package', '.hidden', ''] as $name) {
            self::assertNull($this->resolver()->resolve('fo', $name), $name);
        }

        self::assertSame([], $this->chainRequests, 'The chain is not even looked up.');
    }

    /**
     * @param list<string>|null $installedByComposer
     */
    private function resolver(?array $installedByComposer = null): SymfonyTranslationSurfaceResolver
    {
        $installed = $installedByComposer ?? [$this->root.'/frontOffice/package', $this->root.'/backOffice/default-twig'];

        return new SymfonyTranslationSurfaceResolver(
            function (string $type, string $name): array {
                $this->chainRequests[] = [$type, $name];

                return 'frontOffice' === $type ? $this->chain($name) : (is_dir($this->root.'/'.$type.'/'.$name) ? [$this->root.'/'.$type.'/'.$name] : []);
            },
            static fn (): array => $installed,
        );
    }

    /**
     * The chain the front templates declare: child → middle → package.
     *
     * @return list<string>
     */
    private function chain(string $name): array
    {
        $parents = ['child' => 'middle', 'middle' => 'package', 'package' => null, 'smarty' => null];
        $chain = [];

        for ($current = $name; null !== $current && \array_key_exists($current, $parents); $current = $parents[$current]) {
            $chain[] = $this->root.'/frontOffice/'.$current;
        }

        return $chain;
    }
}
