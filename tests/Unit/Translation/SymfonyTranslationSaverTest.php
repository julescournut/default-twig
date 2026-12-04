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

use BackOfficeDefaultTwigBundle\DTO\Translation\EditableTranslationSurface;
use BackOfficeDefaultTwigBundle\Service\Translation\MessageFormatCheck;
use BackOfficeDefaultTwigBundle\Service\Translation\SymfonyTranslationSaver;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Translation\TwigExtractor;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Extractor\ChainExtractor;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Reader\TranslationReader;
use Symfony\Component\Yaml\Yaml;
use Thelia\Core\Translation\Layer\CatalogueLayer;
use Thelia\Core\Translation\Layer\TranslationLayerReader;
use Thelia\Core\Translation\Layer\TranslationSurface;
use Thelia\Core\Translation\Overlay\TranslationOverlayWriter;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * What the screen saves: the changed messages only, to the shop's own translations, or to the
 * catalogue of the project theme in developer mode; nothing at all when one change is refused.
 */
final class SymfonyTranslationSaverTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bo-translation-saver-'.uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->root.'/package/page.html.twig', "{{ 'Search'|trans }} {{ '%count% item|%count% items'|trans({'%count%': 2}) }} {{ 'Hello %name%'|trans }}");
        $filesystem->dumpFile($this->root.'/package/translations/messages.en_US.yaml', Yaml::dump(['Search' => 'Search', '%count% item|%count% items' => '%count% item|%count% items', 'Hello %name%' => 'Hello %name%']));
        $filesystem->dumpFile($this->root.'/package/translations/messages.fr_FR.yaml', Yaml::dump(['Search' => 'Rechercher']));
        $filesystem->dumpFile($this->root.'/child/translations/messages.fr_FR.yaml', Yaml::dump(['Hello %name%' => 'Salut %name%']));
        $filesystem->dumpFile($this->root.'/overlay/messages.fr_FR.yaml', Yaml::dump(['Search' => 'Trouver', 'Hello %name%' => 'Coucou %name%']));
        $filesystem->dumpFile($this->root.'/cache/catalogue.fr_FR.php', '<?php return [];');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testTheChangedMessagesOnlyGoToTheShopsOwnTranslations(): void
    {
        $refused = $this->saver()->save($this->editable(), 'fr_FR', ['%count% item|%count% items' => '%count% article|%count% articles'], false);

        self::assertSame([], $refused);
        self::assertSame(
            ['Search' => 'Trouver', 'Hello %name%' => 'Coucou %name%', '%count% item|%count% items' => '%count% article|%count% articles'],
            $this->yaml('overlay/messages.fr_FR.yaml'),
            'The other translations of the shop are kept.',
        );
        self::assertSame(['Hello %name%' => 'Salut %name%'], $this->yaml('child/translations/messages.fr_FR.yaml'), 'The theme is not touched.');
        self::assertFileDoesNotExist($this->root.'/cache/catalogue.fr_FR.php', 'The compiled catalogues are dropped, so the next request reads the new wording.');
    }

    public function testAnEmptyTranslationRemovesTheOverrideAndTheThemeShowsAgain(): void
    {
        self::assertSame([], $this->saver()->save($this->editable(), 'fr_FR', ['Search' => '', 'Hello %name%' => null], false));

        self::assertFileDoesNotExist($this->root.'/overlay/messages.fr_FR.yaml', 'The file goes with its last entry.');
    }

    public function testDeveloperModeWritesTheCatalogueOfTheProjectTheme(): void
    {
        self::assertSame([], $this->saver()->save($this->editable(), 'fr_FR', ['Search' => 'Chercher'], true));

        self::assertSame(['Hello %name%' => 'Salut %name%', 'Search' => 'Chercher'], $this->yaml('child/translations/messages.fr_FR.yaml'));
        self::assertSame(['Search' => 'Trouver', 'Hello %name%' => 'Coucou %name%'], $this->yaml('overlay/messages.fr_FR.yaml'), 'The shop\'s own translations are not touched.');
        self::assertFileDoesNotExist($this->root.'/cache/catalogue.fr_FR.php');
    }

    public function testDeveloperModeWritesTheShopsOwnTranslationsWhenNoThemeBelongsToTheProject(): void
    {
        self::assertSame([], $this->saver()->save($this->editable(projectOwnsChild: false), 'fr_FR', ['Search' => 'Chercher'], true));

        self::assertSame('Chercher', $this->yaml('overlay/messages.fr_FR.yaml')['Search']);
        self::assertSame(['Hello %name%' => 'Salut %name%'], $this->yaml('child/translations/messages.fr_FR.yaml'));
    }

    public function testOneRefusedChangeAndNothingIsWritten(): void
    {
        $refused = $this->saver()->save($this->editable(), 'fr_FR', [
            'Search' => 'Chercher',
            '%count% item|%count% items' => '%count% articles',
            'Hello %name%' => 'Bonjour',
            'Not listed' => 'Pas listé',
        ], false);

        self::assertSame([
            '%count% item|%count% items' => MessageFormatCheck::MISSING_PLURAL_FORMS,
            'Hello %name%' => MessageFormatCheck::VARIABLES_DIFFER,
            'Not listed' => SymfonyTranslationSaver::UNKNOWN_MESSAGE,
        ], $refused);
        self::assertSame(['Search' => 'Trouver', 'Hello %name%' => 'Coucou %name%'], $this->yaml('overlay/messages.fr_FR.yaml'), 'Not even the valid change is written.');
        self::assertFileExists($this->root.'/cache/catalogue.fr_FR.php');
    }

    private function editable(bool $projectOwnsChild = true): EditableTranslationSurface
    {
        return new EditableTranslationSurface(
            new TranslationSurface('messages', [$this->root.'/package', $this->root.'/child'], [
                new CatalogueLayer('package', $this->root.'/package/translations'),
                new CatalogueLayer('child', $this->root.'/child/translations'),
            ]),
            $projectOwnsChild ? $this->root.'/child/translations' : null,
            $projectOwnsChild ? 'child' : null,
        );
    }

    private function saver(): SymfonyTranslationSaver
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new TranslationExtension());
        $extractor = new ChainExtractor();
        $extractor->addExtractor('twig', new TwigExtractor($twig));
        $reader = new TranslationReader();
        $reader->addLoader('yaml', new YamlFileLoader());

        return new SymfonyTranslationSaver(
            new TranslationLayerReader($extractor, $reader, $this->root.'/overlay'),
            new TranslationOverlayWriter($this->root.'/overlay', $this->root.'/cache'),
            new MessageFormatCheck(),
            $this->root.'/cache',
        );
    }

    /**
     * @return array<string, string>
     */
    private function yaml(string $path): array
    {
        /** @var array<string, string> $messages */
        $messages = Yaml::parseFile($this->root.'/'.$path);

        return $messages;
    }
}
