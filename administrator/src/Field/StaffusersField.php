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
 * Staff accounts a record names, as an order status's administrator recipients: an account picker searching as typed
 * the accounts not blocked that can log in to the administrator ({@see HasAccountSearchTrait}, AccountSearch::STAFF),
 * each named with its e-mail, where its mail goes. A held account blocked since is listed with "(blocked)", one that
 * can no longer log in to the administrator with "(no administrator access)" and one deleted in Joomla as
 * "#45 (deleted)": each stays selected, so saving the form unchanged keeps the list as it is stored, and each says that
 * nothing is sent to it.
 *
 * @since  2.3.0
 */
class StaffusersField extends ListField
{
    use HasAccountSearchTrait;

    /**
     * Field type id: must match the filename and the XML `type`.
     *
     * @var string
     * @since  2.3.0
     */
    public $type = 'Staffusers';

    /**
     * The layout.
     *
     * @var string
     * @since  2.3.0
     */
    protected $layout = 'form.field.accounts';

    /**
     * The staff.
     *
     * @since  2.3.0
     */
    protected function audience(): string
    {
        return AccountSearch::STAFF;
    }

    /**
     * The search box's words.
     *
     * @since  2.3.0
     */
    protected function searchHint(): string
    {
        return 'COM_ALFA_STAFF_USERS_SEARCH';
    }
}
