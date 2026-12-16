<?php

/**
 * The shop's catalogue, held in this process's own copies: every table a save of a product, a category or a
 * manufacturer can write or lock.
 *
 * WHY THIS EXISTS. A suite that saves catalogue records through the product's own models (a product with its names,
 * prices and links, a category, a manufacturer, the star of a list) made them inside a transaction it rolled back
 * after. For as long as the transaction ran, the shop's own tables held the run's rows and their locks, which other
 * processes waited on or read around. A suite never writes a row of the shop's, not for a moment.
 *
 * WHAT IT DOES. engage() holds, in this process's copies (tests/harness/ProcessSeam.php), every table of the catalogue
 * the site lists, by family (FAMILIES): the products and every table named after them (their names in each language,
 * prices, links, variants, options, field values, labels, sections, downloads, the price index), the categories, the
 * manufacturers and the labels with theirs, the media, the page sections with their languages and the categories they
 * show in, the shop's search tables, and the inventory's tables, which a product's stock figures and the switch of its
 * stock tracking write; beside them (BESIDE) Joomla's action log, which a model's save writes, the SKU index
 * (alfa_skus), which a product's or a variant's SKU writes (SkuIndex::keep()), and the shipping and payment methods,
 * which a product that names some reads under a shared lock (ItemMethods); and the tables of the plugins of Alfa's
 * groups that are enabled (PLUGIN_GROUPS), which a save reaches through the plugins' events. A plugin's tables are read
 * from the site's listing by the name Joomla gives the plugin, plg_<group>_<element> with the group's hyphens as
 * underscores: a table of that name or beginning with it and an underscore (plugin()). No plugin is named here. A suite
 * whose product names methods of the run's own makes them with OwnMethods, which holds their names and scopes too,
 * before the seal and in either order with this kit. Holding the prices holds what the shop derives from them too
 * (ProcessSeam::DERIVATIONS): the group sets, the price contexts and the index, whole. The product's own queries read
 * and write the copies, every other process reads the shop's tables, which are never written. A suite seals its work
 * after it (ProcessSeam::seal()), so a table a save reaches that the kit does not hold is refused and named the first
 * time it is reached. On a run of its own tables (harness IsolatedRun) the run's tables are already the process's own:
 * nothing is held there (OwnRows::hold()), and the suite's saves write the run's tables.
 *
 * A delete reaches further (the rules that name the record, the order lines a product was sold in, read under a lock):
 * that is not what this kit holds.
 *
 * WHO CALLS IT. A suite, once its container exists and its run's Super User is made, before its first record, outside a
 * transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
 *   HeldCatalogue::engage($db);
 *   ProcessSeam::seal();
 *   try { ... the saves ... } finally { ProcessSeam::unseal(); }
 *   ProcessSeam::untouched();               // [] when no shop row was changed and nothing written outside the copies
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';
require_once __DIR__ . '/OwnRows.php';

use Joomla\Database\DatabaseInterface;

final class HeldCatalogue
{
    /**
     * The catalogue's tables by family, without the prefix: a name stands for that table and every table named after
     * it (alfa_items: alfa_items, alfa_items_en_gb, alfa_items_prices ...); a name ending in _ for every table it
     * begins.
     *
     * @var list<string>
     */
    public const FAMILIES = ['alfa_items', 'alfa_item_', 'alfa_categories', 'alfa_manufacturers', 'alfa_labels', 'alfa_label_', 'alfa_media', 'alfa_page_', 'alfa_search_', 'alfa_inventory_'];

    /**
     * What a save writes or locks beside the catalogue, without the prefix: Joomla's action log, the SKU index and the
     * methods of both kinds a product names, its shipping and its payment methods (ItemMethods reads them under a
     * shared lock, each kind in its own table).
     *
     * @var list<string>
     */
    public const BESIDE = ['action_logs', 'alfa_skus', 'alfa_shipments', 'alfa_payments'];

    /** The plugin groups whose enabled plugins' tables are held: Alfa's own group and every group beginning alfa-. */
    public const PLUGIN_GROUPS = '/^alfa(-[a-z0-9]+)*$/';

    /**
     * Hold every table of the catalogue the site lists, and what a save writes beside it, in this process's copies; on
     * a run nothing, the run's tables being the process's own (OwnRows::hold()).
     *
     * @param DatabaseInterface $db The process's driver, outside a transaction.
     *
     * @return list<string> The tables of the catalogue, without the prefix: held in copies off a run, the run's own on
     *                      one.
     */
    public static function engage(DatabaseInterface $db): array
    {
        $prefix = $db->getPrefix();
        // Listed before any copy exists of them: a listing never shows a copy.
        $listed = $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . '%'))->loadColumn() ?: [];
        $plugins = array_values(array_filter(
            $db->setQuery("SELECT `folder`, `element` FROM `#__extensions` WHERE `type` = 'plugin' AND `enabled` = 1 AND `folder` LIKE 'alfa%'")->loadRowList() ?: [],
            static fn (array $row): bool => preg_match(self::PLUGIN_GROUPS, (string) $row[0]) === 1,
        ));
        $tables = self::tables(
            listed: array_map('strval', $listed),
            prefix: $prefix,
            plugins: array_map(static fn (array $row): string => self::plugin(group: (string) $row[0], element: (string) $row[1]), $plugins),
        );
        OwnRows::hold($db, ...$tables);

        return $tables;
    }

    /**
     * The name Joomla gives a plugin, which its tables are named after: plg_<group>_<element>, the group's hyphens as
     * underscores.
     *
     * @param string $group   The plugin's group (#__extensions.folder).
     * @param string $element The plugin's element.
     */
    public static function plugin(string $group, string $element): string
    {
        return 'plg_' . str_replace('-', '_', $group) . '_' . $element;
    }

    /**
     * The tables engage() holds, from the site's listing: those of a family, those beside it and those of the plugins
     * named, without the prefix.
     *
     * @param list<string> $listed  The site's tables, each with the prefix.
     * @param string       $prefix  The site's table prefix.
     * @param list<string> $plugins The enabled plugins of Alfa's groups, each by the name plugin() gives it.
     *
     * @return list<string>
     */
    public static function tables(array $listed, string $prefix, array $plugins = []): array
    {
        $held = [];

        foreach ($listed as $table) {
            if (!str_starts_with($table, $prefix)) {
                continue;
            }

            $name = substr($table, \strlen($prefix));
            $ofFamily = array_filter(self::FAMILIES, static fn (string $family): bool => str_ends_with($family, '_')
                ? str_starts_with($name, $family)
                : $name === $family || str_starts_with($name, $family . '_'));
            $ofPlugin = array_filter($plugins, static fn (string $plugin): bool => $name === $plugin || str_starts_with($name, $plugin . '_'));

            if ($ofFamily !== [] || $ofPlugin !== [] || \in_array($name, self::BESIDE, true)) {
                $held[] = $name;
            }
        }

        sort($held);

        return $held;
    }
}
