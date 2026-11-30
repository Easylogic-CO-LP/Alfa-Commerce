<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Joomla\CMS\Layout\FileLayout;
use Throwable;

/**
 * The shop's delivery destination setting on the Options screen: the picker of the country fields of the checkout's
 * delivery details ({@see CheckoutfieldField}), with a line under it that says which field the cart uses now, with
 * the setting as saved, or why it uses none.
 *
 * The line asks the cart's own resolver ({@see FieldsHelper::deliveryPlaceField()}) for a visitor without an
 * account, the shopper most orders come from, so the screen and the cart cannot disagree. The line's markup is the
 * layout form.field.deliverydestination, which a template overrides at
 * html/layouts/com_alfa/form/field/deliverydestination.php.
 *
 * @since  2.3.0
 */
class DeliverydestinationField extends CheckoutfieldField
{
    /**
     * Field type id: must match the XML `type` and this file's name.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'deliverydestination';

    /**
     * The picker, then the line that says what it resolves to now.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        return parent::getInput() . $this->status();
    }

    /**
     * The line under the picker. A shop whose checkout fields cannot be read gets no line: the picker says so itself.
     *
     * @since  2.3.0
     */
    private function status(): string
    {
        try {
            $field = FieldsHelper::deliveryPlaceField(0);
            $state = FieldsHelper::deliveryPlaceFieldState(0);
            $candidates = $state === FieldsHelper::DESTINATION_AMBIGUOUS ? FieldsHelper::deliveryPlaceCandidates(0) : [];
        } catch (Throwable) {
            return '';
        }

        $layout = new FileLayout('form.field.deliverydestination');
        $layout->setComponent('com_alfa');
        $layout->setClient('admin');

        return $layout->render([
            'state' => $state,
            'field' => $field !== null ? $this->label($field) : '',
            'candidates' => array_map(fn (object $candidate): string => $this->label($candidate), $candidates),
        ]);
    }
}
