<?php

/**
 * The shop's discount and tax rules, held in this process's own copies.
 *
 * WHY THIS EXISTS. A suite that prices its fixtures by its own rules alone switched every rule of the shop's off in the
 * shop's own table, inside a transaction it rolled back after; another changed a rule of the shop's to read what a
 * change of it does. For as long as the transaction ran every visitor's prices were the shop's without its rules, and
 * a run stopped in between could leave them so. A suite never writes a row of the shop's, not for a moment.
 *
 * WHAT IT DOES. engage() holds the rule table of a kind, its name tables and its scope tables in this process's copies
 * (tests/harness/ProcessSeam.php): the product's own queries read and write the copies, every other process reads the
 * shop's tables, which are never written. Holding the rule tables holds what the shop derives from them too
 * (ProcessSeam::DERIVATIONS): the price contexts and the price index, whole. quiet() switches every published rule of
 * the shop's off in the copy, so the engine prices the fixtures by the run's rules alone. A rule the suite saves after
 * engage(), through the model or by SQL, is the run's, in the copies. The pricing's loaded rows are forgotten
 * (PriceDataLoader::forgetLoaded()), so a price asked after reads the copies.
 *
 * WHO CALLS IT. A suite, once its container exists and before its first fixture is priced, outside a transaction:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
 *   HeldRules::engage($db, 'discount');
 *   HeldRules::quiet('discount');            // only when the run's rules alone must price
 *   ...
 *   ProcessSeam::untouched();               // [] when no shop row was changed
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueFacts;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\Database\DatabaseInterface;

final class HeldRules
{
    /** Per kind, its rule table, without the prefix. */
    public const TABLES = ['discount' => 'alfa_discounts', 'tax' => 'alfa_taxes'];

    /** The scope tables of a tax, without the prefix: every pivot TaxModel writes and deletes with the rule. */
    private const TAX_SCOPES = ['alfa_tax_categories', 'alfa_tax_items', 'alfa_tax_manufacturers', 'alfa_tax_places', 'alfa_tax_usergroups', 'alfa_tax_users'];

    /**
     * Hold a kind's rule table, its name tables and its scope tables in this process's copies, once a kind.
     *
     * @param DatabaseInterface $db   The process's driver, outside a transaction.
     * @param string            $kind 'discount' or 'tax'.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When the kind is neither.
     */
    public static function engage(DatabaseInterface $db, string $kind): void
    {
        [$table] = $tables = self::tables($kind);

        if (ProcessSeam::holds($table)) {
            return;
        }

        // The name tables are listed before any copy exists: a listing never shows a copy.
        ProcessSeam::engage($db, ...$tables, ...array_keys(ProcessSeam::languageTables($db, $table)));
        PriceDataLoader::forgetLoaded();
    }

    /**
     * A kind's rule table and its scope tables, without the prefix: what engage() holds but the name tables, which only
     * the database lists.
     *
     * @param string $kind 'discount' or 'tax'.
     *
     * @return list<string> The rule table first.
     *
     * @throws \InvalidArgumentException When the kind is neither.
     */
    public static function tables(string $kind): array
    {
        $table = self::TABLES[$kind] ?? throw new \InvalidArgumentException('a held rule is a discount or a tax, not ' . $kind);
        $scopes = $kind === 'discount'
            ? array_map(static fn (string $scope): string => substr($scope, 3), array_keys(CatalogueFacts::DISCOUNT_SCOPES))
            : self::TAX_SCOPES;

        return [$table, ...$scopes];
    }

    /**
     * Switch every published rule of the shop's of a kind off, in the copy engage() holds.
     *
     * @param string $kind 'discount' or 'tax', engaged before.
     *
     * @return int The rules switched off.
     *
     * @throws \LogicException When the kind is not held.
     */
    public static function quiet(string $kind): int
    {
        $table = self::TABLES[$kind] ?? '';

        if ($table === '' || !ProcessSeam::holds($table)) {
            throw new \LogicException('HeldRules::quiet() switches off the rules engage() holds; ' . $kind . ' is not held');
        }

        $off = ProcessSeam::update($table, ['state' => 0], ['state' => 1]);
        PriceDataLoader::forgetLoaded();

        return $off;
    }
}
