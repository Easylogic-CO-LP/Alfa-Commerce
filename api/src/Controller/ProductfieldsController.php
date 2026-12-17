<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ExecuteFieldActionEvent;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\ItemFields\ItemFieldActions;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\DatabaseInterface;

/**
 * A product's item fields over the REST API, as the product screen acts on them, through the code its buttons call:
 *
 * - GET and PUT v1/alfa/items/:id/fields/:fieldId/visibility: the field's Visibility popup, its rule for this product
 *   read and saved (ItemFieldsAdminHelper::saveVisibility()), with the state and summary the product's field shows;
 * - GET v1/alfa/items/:id/fields/:fieldId/actions: the action buttons the field's plugin offers for a row of the product;
 * - POST v1/alfa/items/:id/fields/:fieldId/actions/:actionId: one of them run through the field's plugin
 *   (ItemFieldActions, the code of the screen's field action buttons).
 *
 * Reads ask Products: View; a rule saved and an action run ask Products: Edit, an action on an order's line Orders: Edit
 * too, as on the screen. A field is named by its id.
 *
 * @since  3.0.0
 */
class ProductfieldsController extends ApiController
{
    use HasApiGuards;

    /**
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'productfields';

    /**
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'productfields';

    /**
     * A product's field rules are the product's: the product's permissions.
     *
     * @since  3.0.0
     */
    protected function aclSection(): string
    {
        return 'items';
    }

    /**
     * What each task asks: the reads Products: View, the rule Products: Edit; an action Products: Edit and, on an order's
     * line, Orders: Edit, asked once its scope is read.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'visibility', 'actions' => ApiTaskAccess::asks($this->actionPermission(action: 'view')),
            'saveVisibility' => ApiTaskAccess::asks($this->actionPermission(action: 'edit')),
            'act' => ApiTaskAccess::perRecord($this->actionPermission(action: 'edit')),
            default => null,
        };
    }

    /**
     * The field's visibility rule on this product, as its Visibility popup shows it: the rule this product sets (null
     * for none, the field's own rule then applies) and the state and summary the product's field shows.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function visibility()
    {
        [$itemId, $fieldId] = $this->requireField();

        return $this->answer(data: $this->visibilityOf(itemId: $itemId, fieldId: $fieldId));
    }

    /**
     * Save the field's visibility rule for this product, as the Visibility popup saves it: {"rule": {...}}, the rule
     * builder's rule as JSON (an object, or its text), or null to remove it (the field's own rule then applies).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function saveVisibility()
    {
        [$itemId, $fieldId] = $this->requireField();
        $body = $this->bodyObject(example: '{"rule": null}');
        $warnings = $this->unknownKeys(body: $body, keys: ['rule'], what: 'a visibility rule');

        if (!\array_key_exists('rule', $body)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send rule, the rule builder\'s rule as JSON, or null to remove it.', pointer: '/rule')]);
        }

        $rule = $body['rule'];

        if (\is_string($rule) && trim($rule) !== '') {
            $decoded = json_decode($rule, true);
            $rule = \is_array($decoded) ? $decoded : false;
        }

        if ($rule === false || (!\is_array($rule) && $rule !== null && $rule !== '')) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send the rule builder\'s rule as JSON (an object), or null to remove it.', pointer: '/rule')]);
        }

        $text = \is_array($rule) && $rule !== [] ? (string) json_encode($rule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

        $saved = $this->attempt(
            work: static fn (): array => ItemFieldsAdminHelper::saveVisibility(itemId: $itemId, fieldId: $fieldId, rule: $text),
            what: 'Item #' . $itemId . ': the visibility rule of field #' . $fieldId . ' was not saved over REST',
            failed: 'COM_ALFA_FORMFIELD_VISIBILITY_FAILED',
        );

        if (!$saved['saved']) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: 'The rule was not saved: the product and the field must both be saved ones.', status: Refusal::CONFLICT)]);
        }

        return $this->answer(data: $this->visibilityOf(itemId: $itemId, fieldId: $fieldId), warnings: $warnings);
    }

    /**
     * The actions the field's plugin offers now for one row of the product: filter[scope] (item, combination, option
     * or order; item when left out) and filter[scope_id] (the variant's, option's or order line's id; the product's for
     * item).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function actions()
    {
        [$itemId, $fieldId] = $this->requireField();
        $filter = $this->input->get('filter', [], 'array');
        $scope = (string) ($filter['scope'] ?? 'item');

        if (!\in_array($scope, ItemFieldActions::SCOPES, true)) {
            throw new Save('filter[scope] must be item, combination, option or order.', 400);
        }

        $scopeId = isset($filter['scope_id']) ? (int) $filter['scope_id'] : ($scope === 'item' ? $itemId : 0);
        $field = ItemFieldActions::field(fieldId: $fieldId) ?? throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        $rows = [];

        foreach (ItemFieldActions::offered(field: $field, scope: $scope, scopeId: $scopeId, itemId: $itemId) as $action) {
            $one = \is_object($action) && method_exists($action, 'toArray') ? $action->toArray() : (array) $action;
            $rows[] = [
                'id' => (string) ($one['id'] ?? ''),
                'label' => (string) ($one['label'] ?? ''),
                'mutates' => (bool) ($one['mutates'] ?? true),
                'enabled' => (bool) ($one['enabled'] ?? true),
                'requires_confirmation' => (bool) ($one['requires_confirmation'] ?? false),
                'confirmation_message' => $one['confirmation_message'] ?? null,
                'data' => (object) (array) ($one['data'] ?? []),
            ];
        }

        return $this->answer(data: $rows);
    }

    /**
     * Run one action of the field's plugin on a row of the product, as the screen's field action button runs it:
     * the body is the action's data, {"scope": "item", "scope_id": 12, ...the plugin's own keys}, the product the
     * route's. Answered 200 with meta.action (message, refresh, payload, the plugin's answer), 422 with the plugin's
     * sentence when the plugin refuses it, 409 when the field's plugin is not there to run it; a plugin that fails
     * while it runs is 500 ({@see self::attempt()}).
     *
     * @return static
     *
     * @throws NotAllowed When the identity may not run it (403).
     *
     * @since  3.0.0
     */
    public function act()
    {
        [$itemId, $fieldId] = $this->requireField();
        $raw = trim((string) $this->input->json->getRaw());
        $data = $raw === '' ? [] : $this->bodyObject(example: '{"scope": "item", "scope_id": 12}');
        $data['item_id'] = $itemId;
        $data['scope'] = ItemFieldActions::scopeOf(data: $data);

        if ($data['scope'] === 'item' && !isset($data['scope_id'])) {
            $data['scope_id'] = $itemId;
        }

        if (!ItemFieldActions::mayAct(scope: $data['scope'], user: $this->app->getIdentity())) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $action = (string) $this->input->post->get('actionId', '', 'raw');
        $field = ItemFieldActions::field(fieldId: $fieldId) ?? throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);

        $event = $this->attempt(
            work: static fn (): ExecuteFieldActionEvent => ItemFieldActions::run(field: $field, action: $action, data: $data, isPost: true),
            what: 'Item #' . $itemId . ': the action ' . $action . ' of field #' . $fieldId . ' failed over REST',
        );

        $answer = $event->toResponseArray();

        if (!$answer['success']) {
            $sentence = trim((string) ($answer['message'] ?? ''));

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: $sentence !== '' ? $sentence : 'The field\'s plugin refused the action.')]);
        }

        ApiDocument::of($this->app->getDocument())->addMeta('action', $answer);
        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * The visibility a read answers.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function visibilityOf(int $itemId, int $fieldId): array
    {
        $popup = ItemFieldsAdminHelper::getShowonPopupData(itemId: $itemId, fieldId: $fieldId);
        $rule = json_decode((string) ($popup['rule'] ?? ''), true);

        return ['id' => $fieldId, 'item_id' => $itemId, 'rule' => \is_array($rule) && $rule !== [] ? $rule : null]
            + ItemFieldsAdminHelper::visibilityOf(itemId: $itemId, fieldId: $fieldId);
    }

    /**
     * The product and the field the route names: 404 for a product that does not exist, or a field the product's
     * fields popup does not list.
     *
     * @return array{0: int, 1: int}
     *
     * @throws ResourceNotFound When the product is not there (404).
     * @throws RefusedException When the product's fields popup does not list the field (404).
     *
     * @since  3.0.0
     */
    private function requireField(): array
    {
        $itemId = $this->routeId(name: 'id');
        $fieldId = $this->routeId(name: 'fieldId');
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if ($itemId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $itemId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if (ItemFieldsAdminHelper::getShowonPopupData(itemId: $itemId, fieldId: $fieldId) === null) {
            throw RefusedException::notFound(code: 'not_found', sentence: 'The product has no item field ' . $fieldId . '.');
        }

        return [$itemId, $fieldId];
    }
}
