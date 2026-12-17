<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\RefusedException;

/**
 * Values one row alone may hold (a currency's code, a coupon's), for the table's check(): a value another row holds is
 * refused at its field, before the database's own unique key would stop the write.
 *
 * @since  3.0.0
 */
trait HasUniqueValuesTrait
{
    /**
     * Refuse the row when another one holds these values, compared as their unique key compares them.
     *
     * @param array<string, string> $values Column to value; a key of several columns names them all.
     * @param string $sentence What staff and an API client read.
     * @param string $pointer The field that is to change, as a JSON pointer into the write's body.
     *
     * @return bool False when another row holds them, and the table's error says so.
     *
     * @since  3.0.0
     */
    private function heldAlone(array $values, string $sentence, string $pointer): bool
    {
        $db = $this->getDatabase();
        $id = (int) ($this->id ?? 0);
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName($this->getTableName()))
            ->where($db->quoteName('id') . ' <> ' . $id);

        foreach ($values as $column => $value) {
            $query->where($db->quoteName($column) . ' = ' . $db->quote($value));
        }

        if ($db->setQuery($query, 0, 1)->loadResult() === null) {
            return true;
        }

        $this->setError(RefusedException::invalid(code: 'taken', sentence: $sentence, pointer: $pointer));

        return false;
    }
}
