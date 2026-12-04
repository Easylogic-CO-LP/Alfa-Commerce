<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\LanguageHelper;

/**
 * The one check a language tag passes before any of our code loads a language with it: the tag must be written as
 * Joomla writes one (el-GR) and name a language installed on that side of the site, the storefront's or the
 * administrator's. Joomla builds file names from the tag it is given (language/<tag>/<tag>.localise.php, which it runs,
 * language/<tag>/com_alfa.ini, language/overrides/<tag>.override.ini), so a tag that is a path would read, or run, a
 * file outside the language folders. A tag that fails the check is never loaded: each caller falls back to a language
 * it already has (the application's, or English).
 *
 *   el-GR, the Greek pack installed in the administrator   -> el-GR
 *   fr-FR, no French pack in the administrator             -> null
 *   ../../tmp/x, el_GR, el-GR"><b>                         -> null
 *
 * @since  2.3.0
 */
final class InstalledLanguage
{
    /**
     * The storefront's side of the site: its language folder, language/.
     *
     * @since  2.3.0
     */
    public const SITE = 'site';

    /**
     * The administrator's side of the site: its language folder, administrator/language/.
     *
     * @since  2.3.0
     */
    public const ADMINISTRATOR = 'administrator';

    /**
     * Joomla's tag: the shape the Content Languages screen accepts and the only folder names Joomla lists as languages.
     *
     * @since  2.3.0
     */
    private const SHAPE = '/^[a-z]{2,3}-[A-Z]{2}$/';

    /**
     * The installed languages of each side, read once per request: client => [tag => true].
     *
     * @var array<string, array<string, true>>
     * @since  2.3.0
     */
    private static array $installed = [];

    /**
     * The tag, when it is one Joomla would write and that side of the site has the language installed (its folder
     * holds the language's description, as Joomla lists its languages); null otherwise.
     *
     * @param string $tag The tag asked for, as it came (a request's, a record's, a setting's).
     * @param string $client self::ADMINISTRATOR or self::SITE: the side whose language folder is read.
     *
     * @return string|null The tag; null when it must not be loaded.
     *
     * @since  2.3.0
     */
    public static function tag(string $tag, string $client = self::ADMINISTRATOR): ?string
    {
        if (preg_match(self::SHAPE, $tag) !== 1) {
            return null;
        }

        return isset(self::installed(client: $client)[$tag]) ? $tag : null;
    }

    /**
     * The languages installed on one side of the site, as Joomla lists them from its language folder.
     *
     * @param string $client self::ADMINISTRATOR or self::SITE.
     *
     * @return array<string, true> Tag => true.
     *
     * @since  2.3.0
     */
    private static function installed(string $client): array
    {
        return self::$installed[$client] ??= array_fill_keys(
            array_map('strval', array_keys(LanguageHelper::getKnownLanguages($client === self::SITE ? JPATH_SITE : JPATH_ADMINISTRATOR))),
            true,
        );
    }
}
