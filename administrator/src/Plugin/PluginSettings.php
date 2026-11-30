<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use SimpleXMLElement;

/**
 * A plugin's own settings: the form Joomla's plugin manager shows on the plugin's screen, which is the config of the
 * plugin's manifest. A plugin keeps its settings there, as every Joomla plugin does, and Tools > Extensions leads to
 * them.
 *
 * @since  2.3.0
 */
final class PluginSettings
{
    /**
     * The field types that set nothing: a heading or a note, a spacer, a value the screen does not show.
     *
     * @var list<string>
     *
     * @since  2.3.0
     */
    private const SETS_NOTHING = ['hidden', 'note', 'spacer'];

    /**
     * Whether an installed plugin has settings of its own: the config of its manifest declares a field a merchant
     * sets. A plugin whose manifest cannot be read has none to show.
     *
     * @param string $group The plugin's group (its folder).
     * @param string $element The plugin's element.
     *
     * @since  2.3.0
     */
    public static function declared(string $group, string $element): bool
    {
        // Folder names, never a path: both come from Joomla's extensions table.
        if (preg_match('/^[\w-]+$/', $group) !== 1 || preg_match('/^[\w-]+$/', $element) !== 1) {
            return false;
        }

        $path = JPATH_PLUGINS . '/' . $group . '/' . $element . '/' . $element . '.xml';
        $manifest = is_file($path) ? @simplexml_load_file($path) : false;

        return $manifest instanceof SimpleXMLElement && self::declaredIn(manifest: $manifest);
    }

    /**
     * Whether a manifest's config declares a field a merchant sets, not only notes, spacers or hidden values.
     *
     * @param SimpleXMLElement $manifest A plugin's manifest.
     *
     * @since  2.3.0
     */
    public static function declaredIn(SimpleXMLElement $manifest): bool
    {
        foreach ($manifest->xpath('/extension/config//field') ?: [] as $field) {
            if (!\in_array(strtolower((string) $field['type']), self::SETS_NOTHING, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a user may open a plugin's settings: Joomla's plugin manager lets in a user who may access it
     * (core.manage) and opens a plugin's screen for one who may edit there (core.edit).
     *
     * @param User $user The user.
     *
     * @since  2.3.0
     */
    public static function mayEdit(User $user): bool
    {
        return $user->authorise('core.manage', 'com_plugins') && $user->authorise('core.edit', 'com_plugins');
    }
}
