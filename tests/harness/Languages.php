<?php

/**
 * TEST ONLY: whether a Joomla language pack is installed, for an arm that needs a language's own words (its date
 * formats, its translations).
 *
 * A language's folder is no sign of its pack: Alfa Commerce's own language files (com_alfa.ini, its plugins' and
 * modules') make the folder on a site where the pack itself was never installed, and Joomla loads no language there.
 * Joomla knows a pack by its metadata (langmetadata.xml, LanguageHelper::getKnownLanguages()), as it lists the
 * languages it offers.
 *
 *   if (!Languages::packInstalled('el-GR')) { ... skip, naming the pack ... }
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\LanguageHelper;

final class Languages
{
    /**
     * Whether Joomla's pack of the language is installed for the client given: its metadata read, not its folder.
     *
     * @param string $tag The language (el-GR).
     * @param string|null $basePath The client's root (JPATH_ADMINISTRATOR, the default, or JPATH_SITE).
     */
    public static function packInstalled(string $tag, ?string $basePath = null): bool
    {
        return isset(LanguageHelper::getKnownLanguages($basePath ?? JPATH_ADMINISTRATOR)[$tag]);
    }
}
