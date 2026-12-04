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

use BackOfficeDefaultTwigBundle\Service\Translation\MessageFormatCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A translation keeps the variables and the plural forms of the text it replaces: the shop shows
 * a variable it lost as nothing, and a plural it lost as one form for every count.
 */
final class MessageFormatCheckTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function translations(): iterable
    {
        yield 'a plain text' => ['Search', 'Rechercher', null];
        yield 'the variables kept, in another order' => ['%count% of %total%', 'Sur %total%, %count%', null];
        yield 'a variable lost' => ['Hello %name%', 'Bonjour', MessageFormatCheck::VARIABLES_DIFFER];
        yield 'a variable added' => ['Hello', 'Bonjour %name%', MessageFormatCheck::VARIABLES_DIFFER];
        yield 'a variable misspelt' => ['%count% items', '%nombre% articles', MessageFormatCheck::VARIABLES_DIFFER];
        yield 'a Thelia variable without its closing sign' => ['%action failed: %error', 'Échec de %action', MessageFormatCheck::VARIABLES_DIFFER];
        yield 'a variable between braces' => ['Hello {name}', 'Bonjour', MessageFormatCheck::VARIABLES_DIFFER];
        yield 'a percentage is no variable' => ['50% off', '50 % de remise', null];
        yield 'the plural forms kept' => ['%count% item|%count% items', '%count% article|%count% articles', null];
        yield 'the plural forms lost' => ['%count% item|%count% items', '%count% articles', MessageFormatCheck::MISSING_PLURAL_FORMS];
        yield 'interval forms, whatever their number' => ['{0} No item|]0,Inf[ %count% items', '{0} Aucun article|{1} Un article|]1,Inf[ %count% articles', null];
    }

    #[DataProvider('translations')]
    public function testATranslationKeepsTheFormatOfItsReference(string $reference, string $translation, ?string $violation): void
    {
        self::assertSame($violation, (new MessageFormatCheck())->violation($reference, $translation));
    }
}
