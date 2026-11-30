<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The line under the Options' delivery destination field (DeliverydestinationField): which checkout field the cart
 * uses now, with the setting as saved, or a warning that says why it uses none. A template overrides this layout at
 * html/layouts/com_alfa/form/field/deliverydestination.php.
 *
 * Receives: $state (one of FieldsHelper::DESTINATION_*), $field (the label of the field used, '' when none) and
 * $candidates (the labels of the country fields when the delivery details ask for more than one).
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Joomla\CMS\Language\Text;

extract($displayData);

$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<?php if ($field !== '') : ?>
    <div class="form-text">
        <span class="icon-check text-success" aria-hidden="true"></span>
        <?php echo $e(Text::sprintf(
            $state === FieldsHelper::DESTINATION_CONFIGURED
                ? 'COM_ALFA_CONFIG_DELIVERY_PLACE_FIELD_USED_CONFIGURED'
                : 'COM_ALFA_CONFIG_DELIVERY_PLACE_FIELD_USED_INFERRED',
            $field,
        )); ?>
    </div>
<?php else : ?>
    <div class="alert alert-warning mt-2 mb-0">
        <span class="icon-warning" aria-hidden="true"></span>
        <?php echo $e(match ($state) {
            FieldsHelper::DESTINATION_AMBIGUOUS => Text::sprintf('COM_ALFA_CONFIG_DELIVERY_PLACE_FIELD_NONE_AMBIGUOUS', implode(', ', $candidates)),
            FieldsHelper::DESTINATION_UNMAPPED => Text::_('COM_ALFA_CONFIG_DELIVERY_PLACE_FIELD_NONE_UNMAPPED'),
            default => Text::_('COM_ALFA_CONFIG_DELIVERY_PLACE_FIELD_NONE_MISSING'),
        }); ?>
    </div>
<?php endif; ?>
