<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CombinationReader;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CombinationService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockHeldRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ConnectionFailureException;
use Joomla\Database\Exception\ExecutionFailureException;
use RuntimeException;

/**
 * A product's combinations over the REST API, through the one way a combination is written
 * ({@see CombinationService}) and read ({@see CombinationReader}):
 *
 * - GET v1/alfa/items/:id/combinations, GET v1/alfa/items/:id/combinations/:combinationId: the current combinations
 *   (published and unpublished), with values, price rows, stock records, overrides, shipping and payment lists and
 *   names;
 * - POST v1/alfa/items/:id/combinations: a new combination by its values, with its fields;
 * - PATCH v1/alfa/items/:id/combinations/:combinationId: a change of its fields (never of its values), its shipping and
 *   payment lists among them, as its window's Logistics tab writes them;
 * - DELETE v1/alfa/items/:id/combinations/:combinationId: removed as the variants' grid removes it;
 * - POST v1/alfa/items/:id/combinations/generate: the grid's Generate, every missing combination of the values picked;
 * - GET v1/alfa/combinations: every product's combinations, flat, filter[sku], filter[item_id], filter[state].
 *
 * Writes ask alfa.items.edit (the task is edit for each of them), reads alfa.items.view.
 *
 * @since  3.0.0
 */
class CombinationsController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
    }
    use ReadsCatalogBodies;

    /**
     * The keys a combination's body takes.
     *
     * @since  3.0.0
     */
    private const BODY_KEYS = ['values', 'sku', 'gtin', 'mpn', 'state', 'default', 'prices', 'manage_stock', 'opening_stock', 'stock', 'overrides', 'translations',
        'shipments_scope', 'shipments', 'payments_scope', 'payments'];

    /**
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'combinations';

    /**
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'combinations';

    /**
     * A combination is its product's: the product's permissions.
     *
     * @since  3.0.0
     */
    protected function aclSection(): string
    {
        return 'items';
    }

    /**
     * The tasks of the combinations and what each asks: Generate writes the product's variants, so it asks edit, as the
     * variants grid's Generate does.
     *
     * @return array<string, list<string>>
     *
     * @since  3.0.0
     */
    protected function taskActions(): array
    {
        return ['generate' => ['edit']] + $this->crudTaskActions();
    }

    /**
     * POST v1/alfa/items/:id/combinations/generate: the variants grid's Generate, through the code the grid calls
     * (ItemFieldsAdminHelper::generateFromPanel()): {"values": {"5": [12, 13], "6": [21, 22]}}, the values picked of
     * each variant field, by field id; every combination of them the product does not have yet is created (one
     * archived with the same values comes back), none is removed or changed. The fields are given in the order of the
     * product's variant columns, kept while the product has no variant yet, as the Generate panel keeps the order its
     * fields are dragged in. A field must be one the panel offers for the product (published, not informational, of its
     * categories) and each value a published value of its field; refused 422 at its pointer otherwise. The generator's
     * own refusals (an archived product, a field that is the product's option, another set of fields than its variants
     * have, stock the product still holds) answer 409 with their sentence. Answered 200 with the product's combinations
     * and meta.generated {created, reordered}.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function generate()
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        $body = $this->bodyObject(example: '{"values": {"5": [12, 13], "6": [21, 22]}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['values'], what: 'a generation');
        $values = $body['values'] ?? null;

        if (!\is_array($values) || $values === [] || array_is_list($values)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send values, an object of a variant field\'s id to the ids of its values picked, {"5": [12, 13]}.', pointer: '/values')]);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $eligible = ItemFieldsAdminHelper::getEligibleChoiceFieldIds(itemId: $itemId);
        $valuesByField = [];
        $refusals = [];

        foreach ($values as $fieldId => $valueIds) {
            $pointer = '/values/' . $fieldId;

            if (!\in_array((int) $fieldId, $eligible, true) || (string) (int) $fieldId !== (string) $fieldId) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'not a variant field the Generate panel offers for this product (a published field of its categories that is not informational).', pointer: $pointer);

                continue;
            }

            if (!\is_array($valueIds) || !array_is_list($valueIds) || $valueIds === []) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a list of one value id or more.', pointer: $pointer);

                continue;
            }

            $published = array_map('intval', $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__alfa_item_field_values'))
                    ->where($db->quoteName('item_field_id') . ' = ' . (int) $fieldId)
                    ->where($db->quoteName('state') . ' = 1'),
            )->loadColumn() ?: []);

            foreach ($valueIds as $index => $valueId) {
                if (!\is_int($valueId) || !\in_array($valueId, $published, true)) {
                    $refusals[] = new Refusal(code: 'invalid', sentence: 'not a published value of this field.', pointer: $pointer . '/' . $index);
                }
            }

            $valuesByField[(int) $fieldId] = array_values(array_unique(array_filter($valueIds, 'is_int')));
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        try {
            // The grid's Generate, whole, as its panel asks it.
            ['created' => $created, 'reordered' => $reordered] = ItemFieldsAdminHelper::generateFromPanel(itemId: $itemId, valuesByField: $valuesByField);
        } catch (StockHeldRefusedException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'stock_held', sentence: ErrorText::of($e), status: Refusal::CONFLICT)]);
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            // As the grid answers it: one plain sentence, the detail in the log (a failed query's text never leaves).
            AlfaLog::register();
            Log::add(sprintf('generate of item #%d over REST: the database refused it: %s: %s', $itemId, $e::class, ErrorText::of($e)), Log::ERROR, 'com_alfa.items');

            throw new Save(Text::_('COM_ALFA_COMBI_DATABASE_REFUSED'), 500, $e);
        } catch (RuntimeException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: ErrorText::of($e), status: Refusal::CONFLICT)]);
        }

        $this->answer(data: CombinationReader::of(itemId: $itemId), warnings: $warnings);
        ApiDocument::of($this->app->getDocument())->addMeta('generated', ['created' => $created, 'reordered' => $reordered]);

        return $this;
    }

    /**
     * A product's combinations, or every product's (flat) when the route names none.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function displayList()
    {
        $itemId = $this->routeId(name: 'id');

        if ($itemId > 0) {
            $this->requireItem(itemId: $itemId);

            return $this->answer(data: CombinationReader::of(itemId: $itemId));
        }

        $filter = $this->input->get('filter', [], 'array');
        $page = $this->input->get('page', [], 'array');
        $sku = \array_key_exists('sku', $filter) ? trim((string) RequestScalar::member($filter, 'sku', 'STRING', 'filter')) : '';
        $whole = static fn (mixed $value): ?int => \is_string($value) && preg_match('/^[0-9]{1,10}$/', $value) === 1 ? (int) $value : null;
        $state = \array_key_exists('state', $filter) ? $whole(RequestScalar::member($filter, 'state', 'STRING', 'filter')) : null;
        $limit = \array_key_exists('limit', $page) ? ($whole(RequestScalar::member($page, 'limit', 'STRING', 'page')) ?? 0) : 100;
        $after = \array_key_exists('after', $page) ? ($whole(RequestScalar::member($page, 'after', 'STRING', 'page')) ?? -1) : 0;
        $item = \array_key_exists('item_id', $filter) ? ($whole(RequestScalar::member($filter, 'item_id', 'STRING', 'filter')) ?? -1) : 0;

        if (\array_key_exists('sku', $filter) && !SkuIndex::wellFormed(sku: $sku)) {
            throw new Save('filter[sku] must be a SKU of 1 to 255 characters without control characters.', 400);
        }

        if (($state !== null && !\in_array($state, [0, 1, 2], true)) || (\array_key_exists('state', $filter) && $state === null)) {
            throw new Save('filter[state] must be 1 (published), 0 (unpublished) or 2 (archived).', 400);
        }

        if ($limit < 1 || $limit > 1000 || $after < 0 || $item < 0) {
            throw new Save('page[limit] must be 1 to 1000, page[after] a combination\'s id and filter[item_id] a product\'s id.', 400);
        }

        $result = CombinationReader::page(sku: $sku, itemId: $item, state: $state, limit: $limit, after: $after);

        if ($result['next'] !== null) {
            $current = Uri::getInstance();
            $query = $current->getQuery(true);
            $query['page'] = ['after' => (string) $result['next']] + (\is_array($query['page'] ?? null) ? $query['page'] : []);
            $next = clone $current;
            $next->setQuery($query);
            ApiDocument::of($this->app->getDocument())->addLink('next', (string) $next);
        }

        return $this->answer(data: $result['rows']);
    }

    /**
     * One combination of a product.
     *
     * @param int|null $id Unused: the route names the product and the combination.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function displayItem($id = null)
    {
        $itemId = $this->routeId(name: 'id');
        $this->requireItem(itemId: $itemId);
        $combination = CombinationReader::one(itemId: $itemId, combinationId: $this->routeId(name: 'combinationId'));

        if ($combination === null) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::sprintf('COM_ALFA_COMBINATION_NOT_CURRENT', (string) $this->routeId(name: 'combinationId')));
        }

        return $this->answer(data: $combination);
    }

    /**
     * POST creates a combination by its values; PATCH changes one; DELETE removes one. The task is edit for the three,
     * so each asks the product's edit permission.
     *
     * @return static
     *
     * @throws Save When the body cannot be read (422).
     *
     * @since  3.0.0
     */
    public function edit()
    {
        $itemId = $this->routeId(name: 'id');
        $combinationId = $this->routeId(name: 'combinationId');
        $method = strtoupper($this->input->getMethod());
        $this->requireItem(itemId: $itemId);

        if ($method === 'DELETE') {
            return $this->remove(itemId: $itemId, combinationId: $combinationId);
        }

        $body = json_decode((string) $this->input->json->getRaw(), true);

        if (!\is_array($body) || ($body !== [] && array_is_list($body))) {
            throw new Save('Send a JSON object of the combination\'s fields, {"values": {"5": 12}, "sku": "SMX-WHT-512"}. Nothing was saved.', 422);
        }

        $creating = $method === 'POST' && $combinationId === 0;

        if (!$creating && \array_key_exists('values', $body)) {
            return $this->refuse(refusals: [new Refusal(code: 'values_fixed', sentence: Text::_('COM_ALFA_COMBINATION_VALUES_FIXED'), pointer: '/values')]);
        }

        if ($creating && (!\is_array($body['values'] ?? null) || $body['values'] === [])) {
            return $this->refuse(refusals: [new Refusal(code: 'values_missing', sentence: 'send values, an object of field id to value id, {"5": 12, "6": 23}.', pointer: '/values')]);
        }

        [$write, $refusals, $warnings] = $this->writeOf(
            write: $creating ? CombinationService::create(itemId: $itemId) : CombinationService::change(itemId: $itemId, combinationId: $combinationId),
            body: $body,
            itemId: $itemId,
            combinationId: $combinationId,
        );

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $result = $write->from(origin: 'api')->save();

        if (!$result->saved) {
            return $this->refuse(refusals: $result->refusals);
        }

        foreach ($result->warnings as $warning) {
            $warnings[] = ['code' => 'not_applied', 'title' => $warning['message']];
        }

        $this->answer(data: (array) CombinationReader::one(itemId: $itemId, combinationId: $result->id), status: $creating ? 201 : 200, warnings: $warnings);

        if ($creating) {
            $this->createdAt(route: 'v1/alfa/items/' . $itemId . '/combinations/' . $result->id);
        }

        return $this;
    }

    /**
     * Remove a combination: 204 when it is deleted, 200 with the archived combination and meta.note when order history
     * names it, 409 while it holds stock.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function remove(int $itemId, int $combinationId)
    {
        $result = CombinationService::remove(itemId: $itemId, combinationIds: [$combinationId], origin: 'api');

        if (!$result->saved) {
            return $this->refuse(refusals: $result->refusals);
        }

        if ($result->archived !== []) {
            $this->answer(data: (array) CombinationReader::one(itemId: $itemId, combinationId: $combinationId, archived: true));
            ApiDocument::of($this->app->getDocument())->addMeta('note', 'Order history names this combination: it is archived, kept as the stock identity its orders are fulfilled against, not deleted.');

            return $this;
        }

        $this->app->setHeader('status', '204', true);

        return $this;
    }

    /**
     * The write a body states, in the variant window's names: its fields, its shipping and payment lists (read with the
     * window's checks, {@see ReadsCatalogBodies::methodList()}), prices, stock and opening stock; the refusals of keys
     * that cannot be read; the warnings of keys it does not take.
     *
     * @return array{0: CombinationService, 1: list<Refusal>, 2: list<array<string, string>>}
     *
     * @since  3.0.0
     */
    private function writeOf(CombinationService $write, array $body, int $itemId, int $combinationId): array
    {
        $warnings = $this->unknownKeys(body: $body, keys: self::BODY_KEYS, what: 'a combination');

        if (\is_array($body['values'] ?? null)) {
            $write->values(values: $body['values']);
        }

        [$fields, $prices, $refusals, $fieldWarnings] = $this->combinationFields(body: $body);
        array_push($warnings, ...$fieldWarnings);
        $write->with(fields: $fields);

        // The variant's own shipping and payment lists, an archived or trashed method taken only when its list holds
        // it already.
        foreach (MethodKind::cases() as $kind) {
            $held = $combinationId > 0
                ? (ItemMethods::forItems(Factory::getContainer()->get(DatabaseInterface::class), $kind, [$itemId])[$itemId]->combinations[$combinationId] ?? [])
                : [];
            [$methods, $methodRefusals] = $this->methodList(kind: $kind, body: $body, held: $held, combination: true);
            array_push($refusals, ...$methodRefusals);
            $write->with(fields: $methods);
        }

        if ($prices !== null) {
            $write->prices(rows: $prices);
        }

        foreach (['stock' => 'stock', 'opening_stock' => 'opening'] as $key => $kind) {
            if (!\array_key_exists($key, $body)) {
                continue;
            }

            [$lines, $lineRefusals] = $this->stockFigures(lines: $body[$key], pointer: '/' . $key);
            array_push($refusals, ...$lineRefusals);
            $figures = array_column($lines, 'quantity', 'location_id');

            if ($kind === 'opening') {
                $write->opening(figures: $figures);
            } else {
                // The figures read are the stock records' now: every figure sent is a command.
                $read = [];

                foreach (CombinationReader::one(itemId: $itemId, combinationId: $combinationId)['stock_by_location'] ?? [] as $record) {
                    $read[(int) $record['location_id']] = (string) $record['quantity'];
                }

                $write->stock(figures: $figures, read: array_replace(array_fill_keys(array_keys($figures), '0'), array_intersect_key($read, $figures)));
            }
        }

        return [$write, $refusals, $warnings];
    }

    /**
     * Answer 404 for a product that does not exist.
     *
     * @throws ResourceNotFound When it does not (404).
     *
     * @since  3.0.0
     */
    private function requireItem(int $itemId): void
    {
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        if ($itemId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $itemId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }
    }
}
