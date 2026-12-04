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

/**
 * Refuses a translation that would break the message it replaces: a variable of the reference
 * (`%count%`, `%name`, `{name}`) missing or added, or a plural reference (`one|many`) translated
 * without its forms. The number of forms is not checked: it depends on the plural rule of the
 * language, and an interval form (`{0} none|]0,Inf[ some`) counts its own.
 *
 * The browser runs the same check while typing (bo-symfony-translations_controller.js).
 */
final readonly class MessageFormatCheck
{
    public const string MISSING_PLURAL_FORMS = 'plural';

    public const string VARIABLES_DIFFER = 'variables';

    private const string VARIABLE_PATTERN = '/%[A-Za-z_][A-Za-z0-9_]*%?|\{[A-Za-z_][A-Za-z0-9_]*\}/';

    /**
     * @param string $reference the reference wording (en_US), or the message id when the reference locale lacks it
     *
     * @return self::*|null why the translation is refused, null when it keeps the format of the reference
     */
    public function violation(string $reference, string $translation): ?string
    {
        if (self::variables($reference) !== self::variables($translation)) {
            return self::VARIABLES_DIFFER;
        }

        if (str_contains($reference, '|') && !str_contains($translation, '|')) {
            return self::MISSING_PLURAL_FORMS;
        }

        return null;
    }

    /** @return list<string> */
    private static function variables(string $message): array
    {
        preg_match_all(self::VARIABLE_PATTERN, $message, $matches);
        $variables = array_values(array_unique($matches[0]));
        sort($variables);

        return $variables;
    }
}
