<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\ItemFields;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ExecuteFieldActionEvent;
use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/**
 * An item field plugin's actions on a product (the configurator's save, and the like): who may run one, the actions a
 * field offers for a row, and the run itself through the field's own plugin (onExecuteFieldAction). The product
 * screen's field action buttons (ItemController::executeFieldAction()) and the REST API's field action routes run them
 * through this one code.
 *
 * @since  3.0.0
 */
final class ItemFieldActions
{
    /**
     * The rows an action is for: the product, one of its variants, one of its options, or an order's line. A screen
     * draws the variants' and the options'; the REST API answers all four.
     *
     * @since  3.0.0
     */
    public const SCOPES = ['item', 'combination', 'option', 'order'];

    /**
     * The scope an action's data names; item when it names none or another.
     *
     * @param array $data The action's data.
     *
     * @since  3.0.0
     */
    public static function scopeOf(array $data): string
    {
        return \in_array($data['scope'] ?? '', self::SCOPES, true) ? (string) $data['scope'] : 'item';
    }

    /**
     * Whether the user may run an action of that scope. Every field action can write the product's field config (an
     * order-scope save lands on the item, ItemFieldsPlugin::saveConfig), so editing products is always required; an
     * order-scope action is also work on the order.
     *
     * @param string $scope The action's scope.
     * @param User|null $user The user.
     *
     * @since  3.0.0
     */
    public static function mayAct(string $scope, ?User $user): bool
    {
        return AlfaHelper::can(section: 'items', action: 'edit', user: $user)
            && ($scope !== 'order' || AlfaHelper::can(section: 'orders', action: 'edit', user: $user));
    }

    /**
     * An item field's row; null when there is none.
     *
     * @param int $fieldId The field.
     *
     * @since  3.0.0
     */
    public static function field(int $fieldId): ?object
    {
        if ($fieldId <= 0) {
            return null;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_item_fields'))
                ->where($db->quoteName('id') . ' = ' . $fieldId),
        )->loadObject() ?: null;
    }

    /**
     * The actions the field's plugin offers now for one row.
     *
     * @param object $field The field's row.
     * @param string $scope The row's scope.
     * @param int $scopeId The row's id.
     * @param int $itemId The product.
     *
     * @return array The actions (PluginAction objects).
     *
     * @since  3.0.0
     */
    public static function offered(object $field, string $scope, int $scopeId, int $itemId): array
    {
        return ActionRegistry::getItemFieldActions(field: $field, scope: $scope, scopeId: $scopeId, itemId: $itemId);
    }

    /**
     * Run one action through the field's own plugin. A request that is not a POST is refused, before the plugin is
     * asked, unless the plugin offers the action read-only for that row.
     *
     * @param object $field The field's row.
     * @param string $action The action's id.
     * @param array $data The action's data: scope, scope_id, item_id and the plugin's own keys.
     * @param bool $isPost Whether the request is a POST.
     *
     * @return ExecuteFieldActionEvent The event, its answer in it (toResponseArray()).
     *
     * @throws RefusedException When the request is not a POST for an action that changes state (405), or the field's
     *                          plugin is not there or does not take actions (409); the handler's exception is the
     *                          action's failure.
     *
     * @since  3.0.0
     */
    public static function run(object $field, string $action, array $data, bool $isPost): ExecuteFieldActionEvent
    {
        $scope = self::scopeOf(data: $data);
        $scopeId = (int) ($data['scope_id'] ?? 0);
        $itemId = (int) ($data['item_id'] ?? 0);

        if (!$isPost && ActionRegistry::actionMutates(offered: self::offered(field: $field, scope: $scope, scopeId: $scopeId, itemId: $itemId), actionId: $action)) {
            throw new RefusedException(new Refusal(code: 'post_only', sentence: Text::_('COM_ALFA_PANEL_TASK_POST_ONLY'), status: 405));
        }

        // The field's own plugin, through the plugin helper (targeted): unavailable or without the hook, the action is
        // refused; its handler's exception is the action's failure.
        $plugins = AlfaPluginHelper::get();

        try {
            $plugin = $plugins->bootSingle(PluginId::from('alfa-item-fields', (string) $field->type));
        } catch (PluginUnavailable|InvalidArgumentException) {
            $plugin = null;
        }

        if ($plugin === null || !$plugins->declares($plugin, 'onExecuteFieldAction')) {
            throw RefusedException::conflict(code: 'refused', sentence: "Item-field plugin \"{$field->type}\" not found or outdated.");
        }

        $event = new ExecuteFieldActionEvent('onExecuteFieldAction', [
            'action' => $action,
            'scope' => $scope,
            'scopeId' => $scopeId,
            'itemId' => $itemId,
            'field' => $field,
            'data' => $data,
        ]);

        $plugins->dispatchTo($plugin, $event);

        return $event;
    }
}
