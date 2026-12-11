<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\FieldPlacement;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginType;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;

/**
 * Item field table.
 *
 * Backs the global product-field definitions (#__alfa_item_fields). The
 * translatable label/description live in the per-language aux tables
 * #__alfa_item_fields_<langtag>, not here.
 *
 * @since  2.0.0
 */
class ItemfieldTable extends Table
{
    /**
     * Indicates that columns fully support the NULL value in the database
     *
     * @var bool
     * @since  2.0.0
     */
    protected $_supportNullValue = true;

    /**
     * Constructor
     *
     * @param DatabaseDriver $db A database connector object
     *
     * @since  2.0.0
     */
    public function __construct(DatabaseDriver $db)
    {
        $this->typeAlias = 'com_alfa.itemfield';
        parent::__construct('#__alfa_item_fields', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * The row's contract for every writer, the form and the REST API alike: the placement is one of the product page
     * places ({@see FieldPlacement}), the default when none is given; any other value is refused.
     * Its type is an installed plugin of the product fields' group, or the one the row already holds ({@see PluginType}).
     *
     * @return bool True when the row may be stored.
     *
     * @since  2.3.0
     */
    public function check()
    {
        if (!parent::check()) {
            return false;
        }

        $refusal = PluginType::rowRefusal(table: $this, group: AlfaHelper::pluginGroup(type: 'itemfields'));

        if ($refusal !== '') {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: $refusal, pointer: '/type'));

            return false;
        }

        $placement = trim((string) ($this->placement ?? ''));

        if ($placement === '') {
            $this->placement = FieldPlacement::Specifications->value;

            return true;
        }

        if (FieldPlacement::tryFrom($placement) === null) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_ERROR_ITEMFIELD_PLACEMENT_UNKNOWN', $placement), pointer: '/placement'));

            return false;
        }

        $this->placement = $placement;

        return true;
    }
}
