<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasAccountSearchTrait;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Joomla\CMS\Form\Field\ListField;

/**
 * The accounts a product, a category, a discount, a tax, a cart rule, a payment or a shipping method, a checkout field
 * is for: an account picker searching every account of the site as typed ({@see HasAccountSearchTrait}), offering the
 * form's own options (All Users where the form has it) and the accounts the record holds. An account deleted in Joomla
 * since is listed as "#45 (deleted)" and stays selected, so saving the form unchanged keeps the part as it is stored and
 * never turns it into every customer.
 *
 * @since  2.3.0
 */
class ScopeusersField extends ListField
{
    use HasAccountSearchTrait;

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
    protected $layout = 'form.field.accounts';

    /**
     * Every account of the site.
     *
     * @since  2.3.0
     */
    protected function audience(): string
    {
        return AccountSearch::ALL;
    }

    /**
     * The search box's words.
     *
     * @since  2.3.0
     */
    protected function searchHint(): string
    {
        return 'COM_ALFA_SCOPE_USERS_SEARCH';
    }
}
