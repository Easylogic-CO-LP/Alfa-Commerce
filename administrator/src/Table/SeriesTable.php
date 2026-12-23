<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\RefusedException;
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
     * Refuse a document type that is none of the shop's, and a code another series of the same document type has.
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

        $type = (string) ($this->doc_type ?? '');

        if (!$this->isDocumentType(alias: $type)) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_ERROR_SERIES_TYPE_UNKNOWN', $type), pointer: '/doc_type'));

            return false;
        }

        $code = (string) ($this->code ?? '');

        return $this->heldAlone(
            values: ['doc_type' => $type, 'code' => $code],
            sentence: Text::sprintf('COM_ALFA_ERROR_SERIES_CODE_TAKEN', $code),
            pointer: '/code',
        );
    }

    /**
     * Whether a type is one of the shop's document types, named by its alias letter for letter. A document is issued
     * on a series whose type is its own exactly, while the database finds a series by its type in any letter case: a
     * series stored as another spelling of a type would be found as that type's and then refused at every issue.
     *
     * @param string $alias The type the row names.
     *
     * @since  3.0.1
     */
    private function isDocumentType(string $alias): bool
    {
        $db = $this->getDatabase();
        $aliases = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('alias'))
                ->from($db->quoteName('#__alfa_document_types'))
                ->where($db->quoteName('alias') . ' = ' . $db->quote($alias)),
        )->loadColumn() ?: [];

        return \in_array($alias, array_map('strval', $aliases), true);
    }
}
