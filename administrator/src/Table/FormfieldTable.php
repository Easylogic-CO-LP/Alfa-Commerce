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

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginType;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

/**
 * Order table
 *
 * @since  1.0.0
 */
class FormfieldTable extends Table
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
        $this->typeAlias = 'com_alfa.formfield';
        parent::__construct('#__alfa_form_fields', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * The row's checks before it is stored: its type is an installed plugin of the formfields group, or the one the row
     * already holds ({@see PluginType}); a refusal says why, and nothing is stored.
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

        $refusal = PluginType::rowRefusal(table: $this, group: AlfaHelper::pluginGroup(type: 'formfields'));

        if ($refusal !== '') {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: $refusal, pointer: '/type'));

            return false;
        }

        return true;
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
