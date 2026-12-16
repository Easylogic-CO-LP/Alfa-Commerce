<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Table\Traits\HasUniqueValuesTrait;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;

/**
 * Document numbering series table (`#__alfa_document_series`).
 *
 * The counter columns (next_number, current_year, last_issued_at) are
 * advanced EXCLUSIVELY by DocumentIssuer inside the issue transaction;
 * the form layer only seeds next_number while a series has no issued
 * documents yet (SeriesModel enforces).
 *
 * @since  2.0.0
 */
class SeriesTable extends Table
{
    use HasUniqueValuesTrait;

    /**
     * Columns fully support NULL values in the database.
     *
     * @var bool
     * @since  2.0.0
     */
    protected $_supportNullValue = true;

    /**
     * Constructor.
     *
     * @param DatabaseInterface $db A database connector object.
     *
     * @since  2.0.0
     */
    public function __construct(DatabaseInterface $db)
    {
        $this->typeAlias = 'com_alfa.series';
        parent::__construct('#__alfa_document_series', 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * Refuse a code another series of the same document type has.
     *
     * @return bool True when the row may be stored.
     *
     * @since  3.0.0
     */
    public function check()
    {
        if (!parent::check()) {
            return false;
        }

        $code = (string) ($this->code ?? '');

        return $this->heldAlone(
            values: ['doc_type' => (string) ($this->doc_type ?? ''), 'code' => $code],
            sentence: Text::sprintf('COM_ALFA_ERROR_SERIES_CODE_TAKEN', $code),
            pointer: '/code',
        );
    }
}
