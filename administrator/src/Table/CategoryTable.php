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

use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

/**
 * Item table
 *
 * @since  1.0.0
 */
class CategoryTable extends Table
{
    /**
     * Indicates that columns fully support the NULL value in the database
     *
     * @var bool
     * @since  1.0.0
     */
    protected $_supportNullValue = true;

    /**
     * Constructor
     *
     * @param DatabaseInterface $db A database connector object
     * @since  1.0.0
     */
    public function __construct(DatabaseInterface $db)
    {
        $this->typeAlias = 'com_alfa.category';

        // Core auto-encodes these array values to JSON on bind(). Without the
        // entry, updateObject silently SKIPS the array property and the column
        // keeps its default.
        $this->_jsonEncode = ['layouts', 'list_options'];

        parent::__construct('#__alfa_categories', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * Method to store a row in the database from the Table instance properties.
     *
     * If a primary key value is set the row with that primary key value will be updated with the instance property values.
     * If no primary key value is set a new row will be inserted into the database with the properties from the Table instance.
     *
     * @param bool $updateNulls True to update fields even if they are null.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    public function store($updateNulls = true)
    {
        return parent::store($updateNulls);
    }
}
