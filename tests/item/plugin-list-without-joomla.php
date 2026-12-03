<?php

/**
 * Joomla's plugin list for a suite that does not boot Joomla: every item field plugin boots but the one named gone,
 * which is not installed.
 *
 * The component asks the plugin helper whether a field's plugin can be booted (ItemConfigurationHelper::fieldPlugin(),
 * through AlfaPluginHelper::get()->bootSingle()): a field whose plugin cannot is not drawn on the product page and is
 * in no ShowOn state. With no Joomla there is no plugin list to ask, so a suite that renders or judges a product's
 * fields without booting loads this one in its place, and the component's own PluginId, PluginUnavailable and
 * LoadedPlugin from wherever it reads the component (the repository, or an installed site), before anything asks.
 *
 *   require_once __DIR__ . '/../item/plugin-list-without-joomla.php';
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Plugin;

\defined('_JEXEC') or die;

/**
 * The plugin helper's answer to a boot, and nothing else.
 */
final class AlfaPluginHelper
{
    public static function get(): self
    {
        return new self();
    }

    public function bootSingle(PluginId $id): LoadedPlugin
    {
        if ($id->element === 'gone') {
            throw new PluginUnavailable(PluginUnavailable::MISSING, $id, 'The plugin ' . $id . ' is not installed.');
        }

        return new LoadedPlugin($id);
    }
}
