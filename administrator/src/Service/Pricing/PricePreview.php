<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Site\Service\Pricing\UnsavedItem;
use InvalidArgumentException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use RuntimeException;
use Throwable;

/**
 * The prices editor's live preview of one price row: what it resolves to with the taxes and discount rules that apply
 * (AlfapricesField::rowPreview(), final = a * net + b, the tax factor, the taxes and discounts named). The product
 * screen's prices editor (ItemController::pricePreview()) and the REST API's preview route ask it through this one code.
 * Nothing is written.
 *
 * @since  3.0.0
 */
final class PricePreview
{
    /**
     * The preview of a row, or what the editor shows in its place: the refusal, or the failure in its sentence.
     *
     * A product not saved yet ($itemId 0) is previewed as its form holds it ($form: its default category, categories,
     * manufacturers and discount rules switch), the preview the same product gives once saved with them; a saved
     * product with $form is previewed with those memberships, the rest of it as stored; without $form, as stored.
     * Without a category the form's product is answered with the reason (its with-tax price depends on the category's
     * taxes). Any other failure of the form's product's preview is answered with a fixed sentence, its exception logged
     * (com_alfa.prices); a stored product's is thrown.
     *
     * @param int $itemId The product; 0 for one not saved yet.
     * @param array{currency_id: int, country_id: int, usergroup_id: int, user_id: int, quantity_start: string, quantity_end: string} $row The row's dimensions.
     * @param array{id_category_default: mixed, categories: mixed, manufacturers: mixed, discount_rules: mixed}|null $form
     *                                                                                                                     The product as its form holds it.
     * @param int $combinationId The variant whose row it is (its Studio); 0 for the product's own.
     * @param string|null $variantRules The variant's discount rules switch as its Studio holds it ('' as the product, '1',
     *                                  '0'); null for the one it stores.
     *
     * @return array|RefusedException|FailedException The preview, the refusal, or the form's product's failure in its
     *                                                sentence.
     *
     * @throws RuntimeException When a stored product's preview fails.
     * @throws InvalidArgumentException When the combination is not the product's, or the variant's choice is none of the three.
     *
     * @since  3.0.0
     */
    public static function answer(int $itemId, array $row, ?array $form, int $combinationId = 0, ?string $variantRules = null): array|RefusedException|FailedException
    {
        $unsaved = $itemId > 0 && $form === null ? null : UnsavedItem::fromForm(
            defaultCategory: $form['id_category_default'] ?? '',
            categories: $form['categories'] ?? [],
            manufacturers: $form['manufacturers'] ?? [],
            itemId: max(0, $itemId),
            discountRules: $form['discount_rules'] ?? 1,
        );

        if ($unsaved !== null && !$unsaved->hasCategory()) {
            // The form's product with no category yet: the one refusal the editor shows as such.
            return RefusedException::invalid(code: 'refused', sentence: Text::_('COM_ALFA_PRICES_FINAL_CATEGORY_FIRST'));
        }

        try {
            return AlfapricesField::rowPreview(itemId: $itemId, row: $row, unsaved: $unsaved, combinationId: $combinationId, variantRules: $variantRules);
        } catch (RuntimeException $e) {
            // A stored item's failure stays the request's error; the form's product's is answered, and the editor shuts
            // its with-tax box.
            if ($unsaved === null) {
                throw $e;
            }

            // Answered with a fixed sentence and logged: the failure's own text (a failed query's SQL and table names
            // among them) never reaches the page.
            try {
                Log::add(
                    sprintf('Price preview of item #%d (0: a product not saved yet) failed: %s: %s', $itemId, $e::class, ErrorText::of($e)),
                    Log::ERROR,
                    'com_alfa.prices',
                );
            } catch (Throwable) {
                // The answer below holds whether or not the log can be written.
            }

            return new FailedException(Text::_('COM_ALFA_PRICES_PREVIEW_FAILED'), $e);
        }
    }
}
