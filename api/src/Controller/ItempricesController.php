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
use Alfa\Component\Alfa\Administrator\Service\Pricing\PricePreview;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\Database\DatabaseInterface;
use RuntimeException;

/**
 * The prices editor's live preview over the REST API, through the code the editor asks (PricePreview): what one price
 * row resolves to with the taxes and discount rules that apply, nothing written.
 *
 * - POST v1/alfa/items/:id/prices/preview: a row of a saved product (Products: Edit, as the product's editor);
 * - POST v1/alfa/items/prices/preview: a row of a product not saved yet, as its form holds it (Products: Create).
 *
 * The body is the row's dimensions, each by id: currency_id, country_id, usergroup_id, user_id (0 for any), with
 * quantity_start and quantity_end; combination_id and variant_rules for a variant's row ('' as the product, '1', '0';
 * left out for the one it stores); and the product as its form holds it, id_category_default, categories,
 * manufacturers and discount_rules, always for a product not saved yet, for a saved one only when they differ from
 * what it stores. The answer is the preview: final = a * net + b, the tax factor, the decimals, the taxes and discounts
 * named, the base net and whether it is a sale, whether the rules leave it out.
 *
 * @since  2.3.0
 */
class ItempricesController extends ApiController
{
    use HasApiGuards;
    use AnswersFromServices;

    /**
     * The keys a preview's body takes.
     *
     * @since  2.3.0
     */
    private const BODY_KEYS = ['currency_id', 'country_id', 'usergroup_id', 'user_id', 'quantity_start', 'quantity_end', 'combination_id', 'variant_rules',
        'id_category_default', 'categories', 'manufacturers', 'discount_rules'];

    /**
     * The keys of the product as its form holds it.
     *
     * @since  2.3.0
     */
    private const FORM_KEYS = ['id_category_default', 'categories', 'manufacturers', 'discount_rules'];

    /**
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'pricepreviews';

    /**
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'pricepreviews';

    /**
     * A product's prices are the product's: the product's permissions.
     *
     * @since  2.3.0
     */
    protected function aclSection(): string
    {
        return 'items';
    }

    /**
     * What each task asks, as the editor asks it: a saved product's row Products: Edit, one not saved yet Products: Create.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return ['preview' => ['edit'], 'previewNew' => ['create']];
    }

    /**
     * The preview of a saved product's row.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function preview()
    {
        $itemId = $this->routeId(name: 'id');
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if ($itemId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . $itemId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $this->previewOf(itemId: $itemId);
    }

    /**
     * The preview of a row of a product not saved yet.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function previewNew()
    {
        return $this->previewOf(itemId: 0);
    }

    /**
     * Read the body and answer the preview, or the refusal: the form's product without a category, or a preview that
     * could not be made, 422 with the editor's sentence; a stored product's refusal 409.
     *
     * @return static
     *
     * @since  2.3.0
     */
    private function previewOf(int $itemId)
    {
        $body = $this->bodyObject(example: '{"currency_id": 1, "country_id": 0, "usergroup_id": 0, "user_id": 0}');
        $warnings = $this->unknownKeys(body: $body, keys: self::BODY_KEYS, what: 'a price preview');
        $refusals = [];

        foreach (['currency_id', 'country_id', 'usergroup_id', 'user_id', 'combination_id', 'id_category_default'] as $key) {
            if (\array_key_exists($key, $body) && $body[$key] !== null && (!\is_int($body[$key]) || $body[$key] < 0)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send an id, 0 for none.', pointer: '/' . $key);
            }
        }

        foreach (['quantity_start', 'quantity_end'] as $key) {
            if (\array_key_exists($key, $body) && $body[$key] !== null && !\is_int($body[$key]) && !(\is_string($body[$key]) && ($body[$key] === '' || ctype_digit($body[$key])))) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a whole quantity, or null for none.', pointer: '/' . $key);
            }
        }

        foreach (['categories', 'manufacturers'] as $key) {
            if (\array_key_exists($key, $body) && (!\is_array($body[$key]) || !array_is_list($body[$key]) || array_filter($body[$key], static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== [])) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a list of ids.', pointer: '/' . $key);
            }
        }

        if (\array_key_exists('variant_rules', $body) && !\in_array($body['variant_rules'], [null, '', '0', '1', 0, 1], true)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send "" (as the product), 1 (the rules apply) or 0 (left out of every rule).', pointer: '/variant_rules');
        }

        if (\array_key_exists('discount_rules', $body) && !\in_array($body['discount_rules'], [0, 1, '0', '1'], true)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send 1 (the rules apply) or 0 (left out of every rule).', pointer: '/discount_rules');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $form = $itemId <= 0 || array_intersect(self::FORM_KEYS, array_keys($body)) !== [] ? [
            'id_category_default' => (string) (int) ($body['id_category_default'] ?? 0),
            'categories' => (array) ($body['categories'] ?? []),
            'manufacturers' => (array) ($body['manufacturers'] ?? []),
            'discount_rules' => $body['discount_rules'] ?? 1,
        ] : null;

        try {
            $preview = PricePreview::answer(
                itemId: $itemId,
                row: [
                    'currency_id' => (int) ($body['currency_id'] ?? 0),
                    'country_id' => (int) ($body['country_id'] ?? 0),
                    'usergroup_id' => (int) ($body['usergroup_id'] ?? 0),
                    'user_id' => (int) ($body['user_id'] ?? 0),
                    'quantity_start' => (string) ($body['quantity_start'] ?? ''),
                    'quantity_end' => (string) ($body['quantity_end'] ?? ''),
                ],
                form: $form,
                combinationId: (int) ($body['combination_id'] ?? 0),
                variantRules: \array_key_exists('variant_rules', $body) && $body['variant_rules'] !== null ? (string) $body['variant_rules'] : null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: ErrorText::of($e))]);
        } catch (RuntimeException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: ErrorText::of($e), status: Refusal::CONFLICT)]);
        }

        if ($preview instanceof RuntimeException) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: ErrorText::of($preview))]);
        }

        return $this->answer(data: ['id' => $itemId] + $preview, warnings: $warnings);
    }
}
