<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin;

use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * The type a payment method, a shipping method, a checkout field or a product field keeps: the element of the plugin
 * that runs it, in that plugin's group. Joomla and this component build file paths from it (the plugin's settings form,
 * its language files, its layouts), so a record keeps only a type that is an installed plugin of its group. The one
 * check every save goes through, whether the edit screen, Save as Copy, a batch or the REST API writes the record.
 *
 *   standard, a payment method, the Standard payments plugin installed     -> saved
 *   mygateway, a payment method, no such plugin on the site               -> refused: not an installed plugin
 *   ../../tmp/x, any record                                                -> refused: not a plugin's name
 *   mygateway, kept unchanged on a method whose plugin was uninstalled since -> saved: the method keeps its plugin,
 *                                                                               as its Type list shows it, "(not installed)"
 *
 * @since  2.3.0
 */
final class PluginType
{
    /**
     * Why a record may not be saved with this type, in a sentence staff read; '' when it may.
     *
     * @param string $group The plugin group of the record's kind (alfa-payments, alfa-shipments, alfa-form-fields,
     *                      alfa-item-fields).
     * @param string $type The type the record is saved with.
     * @param string|null $stored The type the record holds now; null for a new record.
     *
     * @return string The refusal, its type escaped for the page it is shown on; '' when the type may be saved.
     *
     * @since  2.3.0
     */
    public static function refusal(string $group, string $type, ?string $stored = null): string
    {
        if (trim($type) === '') {
            return Text::_('COM_ALFA_PLUGIN_TYPE_EMPTY');
        }

        try {
            $id = PluginId::from($group, $type);
        } catch (InvalidArgumentException) {
            return Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_A_NAME', htmlspecialchars($type, ENT_QUOTES, 'UTF-8'));
        }

        // The record's own plugin, unchanged: a method whose plugin was uninstalled after it was made keeps it.
        if ($stored !== null && $stored === $type) {
            return '';
        }

        return AlfaPluginHelper::get()->isInstalled($id) ? '' : Text::sprintf('COM_ALFA_PLUGIN_TYPE_NOT_INSTALLED', $type);
    }

    /**
     * Why a table's row may not be stored with the type it holds: {@see self::refusal()}, the type it holds in the
     * database before this save being its stored one.
     *
     * @param Table $table The row about to be stored: its type and key bound.
     * @param string $group The plugin group of the record's kind.
     *
     * @return string The refusal; '' when the row may be stored.
     *
     * @since  2.3.0
     */
    public static function rowRefusal(Table $table, string $group): string
    {
        $key = $table->getKeyName();
        $id = (int) ($table->{$key} ?? 0);
        $stored = null;

        if ($id > 0) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $held = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('type'))
                    ->from($db->quoteName($table->getTableName()))
                    ->where($db->quoteName($key) . ' = :id')
                    ->bind(':id', $id, ParameterType::INTEGER),
                0,
                1,
            )->loadResult();
            $stored = $held === null ? null : (string) $held;
        }

        return self::refusal(group: $group, type: (string) ($table->type ?? ''), stored: $stored);
    }
}
