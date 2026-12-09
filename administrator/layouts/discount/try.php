<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A discount rule's Try on a product popup, opened by its Reach menu: the product, the visitor and the language, in a
 * form of their own that carries the saved rule's id, the task's address and the form's token; the button that posts
 * them to the task discount.trial; and the box its answer (the layout discount.trial) is put in: whether the saved rule
 * lowers the product's price now, and why not. The edit screen draws it after its form, so the product's own picker
 * opens over it. Nothing of it is saved.
 * Overridable as html/layouts/com_alfa/discount/try.php.
 *
 * @var array{popup: string, fields: string, id: int, address: string, token: string} $displayData
 *      popup    The popup's id, the Reach menu item's data-bs-target.
 *      fields   The product's, the visitor's and the language's fields, drawn (no language on a shop of one).
 *      id       The saved rule.
 *      address  The task's address.
 *      token    The form's token.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$body = '<form class="alfa-discount-trial form-vertical p-3" data-discount-trial onsubmit="return false"'
    . ' data-id="' . (int) $displayData['id'] . '" data-address="' . $esc($displayData['address']) . '" data-token="' . $esc($displayData['token']) . '">'
    . '<p class="small text-muted">' . Text::_('COM_ALFA_DISCOUNT_TRIAL_HELP') . '</p>'
    . $displayData['fields']
    . '<button type="button" class="btn btn-primary" data-discount-trial-run>' . Text::_('COM_ALFA_DISCOUNT_TRIAL_RUN') . '</button>'
    . '<div class="mt-3" data-discount-trial-answer aria-live="polite"></div>'
    . '</form>';

echo HTMLHelper::_('bootstrap.renderModal', $displayData['popup'], ['title' => Text::_('COM_ALFA_DISCOUNT_TRIAL')], $body);
