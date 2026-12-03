<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The web addresses (aliases) a product, a category or a manufacturer is missing, given on an update.
 *
 * A record created over the REST API with its names alone was stored with no address in any language. In every
 * content language, each such record that has a name there and no address gets one made from that name, unique as a
 * save makes it ({@see MultilingualHelper::fillMissingAlias()}). An address a record has is never changed, so a second
 * run finds nothing to do. The language rows are read a batch at a time, in the order of their records.
 *
 * The installer asks it on an update (script.php postflight).
 *
 * @since  2.3.0
 */
final class MissingAddressesUpdate
{
    /**
     * The records that have addresses, by table: the key column of their language tables.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    public const TABLES = [
        '#__alfa_items'         => 'id_item',
        '#__alfa_categories'    => 'id_category',
        '#__alfa_manufacturers' => 'id_manufacturer',
    ];

    /**
     * The language rows read at a time.
     *
     * @since  2.3.0
     */
    private const BATCH = 200;

    /**
     * Give every record of {@see self::TABLES} its missing addresses, the default language first.
     *
     * @param DatabaseInterface|null $db The connection; the container's by default.
     *
     * @return array<string, int> By table, how many records got an address in at least one language.
     *
     * @since  2.3.0
     */
    public static function fill(?DatabaseInterface $db = null): array
    {
        $db ??= Factory::getContainer()->get(DatabaseInterface::class);
        $tables = $db->getTableList();
        $default = MultilingualHelper::getDefaultLanguageTag();
        $languages = array_values(array_unique(array_merge([$default], MultilingualHelper::getLanguageTags())));
        $filled = [];

        foreach (self::TABLES as $table => $key) {
            $main = $db->replacePrefix($table);
            $given = [];

            foreach ($languages as $language) {
                $langTable = $db->replacePrefix($table . '_' . $language);

                if (!\in_array($langTable, $tables, true)) {
                    continue;
                }

                $after = 0;

                do {
                    // The rows of records that exist, with a name and no address, after the last one read.
                    $ids = array_map('intval', $db->setQuery(
                        $db->getQuery(true)
                            ->select($db->quoteName('t.' . $key))
                            ->from($db->quoteName($langTable, 't'))
                            ->join('INNER', $db->quoteName($main, 'm') . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('t.' . $key))
                            ->where($db->quoteName('t.' . $key) . ' > ' . $after)
                            ->where('COALESCE(' . $db->quoteName('t.alias') . ", '') = ''")
                            ->where('TRIM(COALESCE(' . $db->quoteName('t.name') . ", '')) <> ''")
                            ->order($db->quoteName('t.' . $key)),
                        0,
                        self::BATCH,
                    )->loadColumn() ?: []);

                    foreach ($ids as $id) {
                        if (MultilingualHelper::fillMissingAlias(tableName: $table, primaryColumnName: $key, id: $id, langCode: $language) !== '') {
                            $given[$id] = true;
                        }
                    }

                    $after = $ids === [] ? $after : max($ids);
                } while (\count($ids) === self::BATCH);
            }

            $filled[$table] = \count($given);
        }

        return $filled;
    }
}
