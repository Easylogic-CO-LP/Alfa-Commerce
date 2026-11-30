<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasHeldDeletedOptionsTrait;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Joomla\CMS\Form\Field\ListField;

/**
 * The accounts a product, a category, a discount, a tax, a cart rule, a payment or a shipping method, a checkout field
 * is for. Joomla's fancy select searching the accounts as typed, a page at a time ({@see AccountSearch}), never listing
 * every account of the site, which grows with the shop's customers: it offers the form's own options (All Users where
 * the form has it) and the accounts the record holds, named with one query. An account deleted in Joomla since is
 * listed as "#45 (deleted)" and stays selected, so saving the form unchanged keeps the part as it is stored and never
 * turns it into every customer ({@see HasHeldDeletedOptionsTrait}). It posts the ids selected, as a list field does.
 * Drawn by form.field.scopeusers, which a template overrides at html/layouts/com_alfa/form/field/scopeusers.php.
 *
 * @since  2.3.0
 */
class ScopeusersField extends ListField
{
    use HasHeldDeletedOptionsTrait;

    /**
     * Field type id: must match the filename and the XML `type`.
     *
     * @var string
     * @since  2.3.0
     */
    public $type = 'Scopeusers';

    /**
     * The layout.
     *
     * @var string
     * @since  2.3.0
     */
    protected $layout = 'form.field.scopeusers';

    /**
     * The form's own options, the accounts the record holds by name, then the held ones that no longer exist.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $held = [];

        foreach ((array) $this->value as $value) {
            if (\is_scalar($value) && (int) $value > 0) {
                $held[(int) $value] = (int) $value;
            }
        }

        $labels = AccountSearch::labels(userIds: $held);

        foreach ($held as $id) {
            if (isset($labels[$id])) {
                $options[] = (object) ['value' => (string) $id, 'text' => $labels[$id]];
            }
        }

        return $this->withHeldDeleted(options: $options);
    }

    /**
     * The list field's layout data, with the search's address (and the form's token) and the letters it starts from.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getLayoutData()
    {
        return [
            ...parent::getLayoutData(),
            'url' => AccountSearch::url(),
            'minTermLength' => AccountSearch::MIN_TERM,
        ];
    }

    /**
     * The renderer of com_alfa's layout, whichever component the page that draws the form is: the template's
     * html/layouts/com_alfa first, then the component's layouts.
     *
     * @param string $layoutId The layout.
     *
     * @since  2.3.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        $renderer = parent::getRenderer($layoutId);
        $renderer->setComponent('com_alfa');
        $renderer->setClient('admin');

        return $renderer;
    }
}
