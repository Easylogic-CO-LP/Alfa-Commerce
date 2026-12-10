<?php

/**
 * A MARK OWED TO THE PRODUCTS FOLLOWS THE PRODUCTS, NEVER THE DISTANCE BETWEEN THEIR IDS.
 *
 * A change that reaches products a condition names (the new products' settings, a category's days, a brand, a field)
 * marks them owed a rebuild (ProjectionManager::markForRebuildWhere()) or owed their words (WordIndex::oweWhere()), one
 * statement a range of 1,000 ids, so no statement scans or locks the whole catalogue. Both walked every range from the
 * lowest id to the highest, products in it or not: a shop whose ids lie far apart sent a statement for each empty range
 * between them. A run's own products, numbered far above the shop's (harness ProcessSeam), made one such mark send
 * about two million statements, and listing/new-until stopped after 900 s on the demo of build 84. Both now walk the
 * ranges that hold products only (ItemIdRanges): each range starts at the first id there is from the end of the one
 * before it.
 *
 *   [IR1] ★ products whose ids lie far apart (1, 2, 3 and three past 1,918,705,000): a mark owed a rebuild sends one
 *         statement for each range that holds products, two, and marks the products the condition names, once each.
 *   [IR2] ★ the words owed, the same: two statements, and only the products the condition names are owed.
 *   [IR3] products numbered from 1 to 2,500 with none missing: three ranges, starting at 1, 1,001 and 2,001, and every
 *         product marked once.
 *   [IR4] a range starts at the first id past the end of the one before it: over 1, 1,000, 1,001 and 5,000 the ranges
 *         start at 1, 1,001 and 5,000, so 1,000 is in the first range and 1,001 is not in it.
 *   [IR5] no product: nothing marked, and no statement but the one read.
 *
 * ★ arms are red on the code before this change: there the first mark stops at this suite's limit of 100 statements.
 * Joomla's libraries, on a database of the run's own (tests/harness/IsolatedRun.php: SQLite in memory in this
 * repository); nothing is read from or written to a shop.
 *
 *   php tests/catalog/item-id-ranges-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/item-id-ranges-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A mark owed to the products follows the products, never the distance between their ids\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'item-id-ranges-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none',
    'lifetime' => 15, 'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default',
    'sitename' => 'Shop', 'access' => 1, 'session_metadata' => false];

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemIdRanges;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Joomla\Database\QueryMonitorInterface;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zidranges', settings: $settings);
$db = $run->db;

/** The statements a mark sends on the products, counted; past the limit the mark is stopped, named. */
final class ItemIdRangesStatements implements QueryMonitorInterface
{
    public const LIMIT = 100;

    /** @var array{read: int, write: int} */
    public array $sent = ['read' => 0, 'write' => 0];

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if (!str_contains($sql, 'alfa_items')) {
            return;
        }

        $this->sent[preg_match('/^\s*UPDATE\b/i', $sql) === 1 ? 'write' : 'read']++;

        if ($this->sent['read'] + $this->sent['write'] > self::LIMIT) {
            throw new \RuntimeException('the mark sent more than ' . self::LIMIT . ' statements on the products');
        }
    }

    public function stopQuery(): void
    {
    }
}

/** The products, as given: id => kind (1: the condition names it). */
$catalogue = static function (array $products) use ($db, $run): void {
    $db->setQuery('DROP TABLE IF EXISTS `#__alfa_items`')->execute();
    $db->setQuery('CREATE TABLE `#__alfa_items` (`id` INTEGER PRIMARY KEY, `kind` INTEGER NOT NULL DEFAULT 0,'
        . ' `projection_dirty_at` VARCHAR(26) NULL, `search_build` INTEGER NOT NULL DEFAULT 1)' . $run->options)->execute();

    foreach (array_chunk($products, 500, true) as $chunk) {
        $db->setQuery('INSERT INTO `#__alfa_items` (`id`, `kind`) VALUES '
            . implode(', ', array_map(static fn (int $id, int $kind): string => '(' . $id . ', ' . $kind . ')', array_keys($chunk), $chunk)))->execute();
    }
};

/** A mark run under the count: what it returned (or why it stopped) and the statements it sent. */
$counted = static function (callable $mark) use ($db): array {
    $monitor = new ItemIdRangesStatements();
    $found = $db->getMonitor();
    $db->setMonitor($monitor);

    try {
        $result = $mark();
    } catch (\Throwable $e) {
        $result = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $db->setMonitor($found);
    }

    return [$result, $monitor->sent];
};
$ids = static fn (string $where): array => array_map('intval', $db->setQuery('SELECT `id` FROM `#__alfa_items` WHERE ' . $where . ' ORDER BY `id`')->loadColumn() ?: []);
$far = [1 => 1, 2 => 0, 3 => 1, 1918705000 => 0, 1918705001 => 1, 1918705002 => 0];

// ── IR1 ─────────────────────────────────────────────────────────────────────
echo "IR1 a mark owed a rebuild\n";
$catalogue($far);
[$marked, $sent] = $counted(static fn (): int => ProjectionManager::markForRebuildWhere(condition: '`kind` = 1'));
$check('[IR1] ★ one statement for each range that holds products, and the three the condition names marked', [$marked, $sent['write']], [3, 2]);
$check('[IR1] the marked products are the condition\'s, once each', $ids('`projection_dirty_at` IS NOT NULL'), [1, 3, 1918705001]);

// ── IR2 ─────────────────────────────────────────────────────────────────────
echo "IR2 the words owed\n";
$catalogue($far);
[$owed, $sent] = $counted(static function (): string {
    WordIndex::oweWhere(condition: '`kind` = 1');

    return 'done';
});
$check('[IR2] ★ one statement for each range that holds products', [$owed, $sent['write']], ['done', 2]);
$check('[IR2] the products owed their words are the condition\'s', $ids('`search_build` = 0'), [1, 3, 1918705001]);

// ── IR3 ─────────────────────────────────────────────────────────────────────
echo "IR3 ids with none missing\n";
$catalogue(array_fill_keys(range(1, 2500), 1));
$check('[IR3] three ranges, starting at 1, 1,001 and 2,001', iterator_to_array(ItemIdRanges::starts(db: $db, size: 1000), false), [1, 1001, 2001]);
[$marked, $sent] = $counted(static fn (): int => ProjectionManager::markForRebuildWhere(condition: ''));
$check('[IR3] every product marked once, by three statements', [$marked, $sent['write'], \count($ids('`projection_dirty_at` IS NOT NULL'))], [2500, 3, 2500]);

// ── IR4 ─────────────────────────────────────────────────────────────────────
echo "IR4 where a range starts\n";
$catalogue([1 => 0, 1000 => 0, 1001 => 0, 5000 => 0]);
$check('[IR4] over 1, 1,000, 1,001 and 5,000 the ranges start at 1, 1,001 and 5,000', iterator_to_array(ItemIdRanges::starts(db: $db, size: 1000), false), [1, 1001, 5000]);

// ── IR5 ─────────────────────────────────────────────────────────────────────
echo "IR5 no product\n";
$catalogue([]);
[$marked, $sent] = $counted(static fn (): int => ProjectionManager::markForRebuildWhere(condition: ''));
$check('[IR5] nothing marked, and no statement but the one read', [$marked, $sent], [0, ['read' => 1, 'write' => 0]]);

echo str_repeat('=', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
