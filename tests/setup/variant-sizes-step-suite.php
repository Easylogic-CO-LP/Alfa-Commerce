<?php

/**
 * A VARIANT'S WEIGHT AND SIZES FOLLOW THE PRODUCT ON A SHOP MADE BEFORE 2.0.0, ALSO ONE ALREADY AT 2.3.0, AND NOWHERE
 * ELSE.
 *
 * The fix lived in 2.3.0.sql, which Joomla runs only on a shop below 2.3.0: a shop at 2.3.0 (the demo, made before 2.0.0
 * and at 2.3.0 since a build without the fix) kept the default of 0, 19 of its 40 variants 0, 0, 0, 0. And it ran on
 * every shop coming from 2.2.x, also the ones made from 2.0.0 on, whose default was NULL already: there a variant of 0,
 * 0, 0, 0 was typed so, and lost it. Now script.php owns it (inheritVariantSizes()), deciding by the columns' default.
 *
 *   [V1] ★ defaults of 0 (MySQL's 0.00000000), the columns nullable: the variants of four 0 follow the product, then the
 *        four columns take the install SQL's definition; the message names how many; the products of the variants
 *        with some 0 and others not are named; the maintenance log says it.
 *   [V2] ★ defaults NULL already (MySQL's null, MariaDB's word NULL): nothing runs, nothing is said, a variant typed
 *        0, 0, 0, 0 keeps it.
 *   [V3] ★ run again after V1 (a shop at 2.3.0 updated again): nothing.
 *   [V4] defaults of 0 and no variant of four 0: the columns change, no message of variants.
 *   [V5] columns NOT NULL with a default of 0: the columns change first (NULL could not be written before), then the
 *        variants.
 *   [V6] a column that refuses: said in an error and the log, the defaults stay 0, so the next installation does it
 *        all again; no variant changed where the columns had to change first, and the variants already given back
 *        are said where they did not.
 *   [V7] ★ one owner: 3.0.0.sql no longer changes the columns or the variants; postflight makes the step among the
 *        schema steps, on install and update alike, and names the partial ones only from it; the messages' words are in
 *        the language file.
 *
 * A database of its own in memory: nothing connects, nothing is written.
 *
 *   php tests/setup/variant-sizes-step-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/variant-sizes-step-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace {
    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    require_once $docroot . '/libraries/vendor/autoload.php';

    $locate = static function (string $inRepository, string $onSite) use ($docroot): string {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        return is_file($file) ? $file : '';
    };
    $files = [
        'script' => $locate('script.php', 'administrator/components/com_alfa/script.php'),
        'update' => $locate('administrator/sql/updates/mysql/3.0.0.sql', 'administrator/components/com_alfa/sql/updates/mysql/3.0.0.sql'),
        'words' => $locate('administrator/languages/en-GB/com_alfa.sys.ini', 'administrator/language/en-GB/com_alfa.sys.ini'),
    ];
    $read = static fn (string $key): string => $files[$key] !== '' ? (string) file_get_contents($files[$key]) : '';

    require_once $files['script'];

    use Joomla\CMS\Factory;

    $pass = 0;
    $fail = 0;

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;
            echo "  ok    {$what}\n";

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * The variants' table, in memory: its four columns' default and nullability as the catalogue states them, its rows,
     * and what was run on it, in order. Joomla's own query builder writes the statements; nothing connects.
     */
    final class Variants extends \Joomla\Database\Mysqli\MysqliDriver
    {
        /** @var list<string> */
        public array $ran = [];

        public int $affected = 0;

        /**
         * @param array<string, array{0: ?string, 1: string}> $columns Column => [COLUMN_DEFAULT, IS_NULLABLE].
         * @param list<array{0: int, 1: ?float, 2: ?float, 3: ?float, 4: ?float}> $rows Item, weight, width, height, depth.
         */
        public function __construct(public array $columns, public array $rows, public bool $refuse = false)
        {
            parent::__construct(['prefix' => 'jos_']);
        }

        public function connect()
        {
        }

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            $this->sql = $query;

            return $this;
        }

        public function escape($text, $extra = false)
        {
            return addslashes((string) $text);
        }

        public function loadAssocList($key = '', $column = null)
        {
            $out = [];

            foreach ($this->columns as $name => [$default, $nullable]) {
                $out[] = ['COLUMN_NAME' => $name, 'COLUMN_DEFAULT' => $default, 'IS_NULLABLE' => $nullable];
            }

            return $out;
        }

        public function loadColumn($offset = 0)
        {
            // The products whose variants hold some of the four at 0 and others not, NULL never 0.
            $ids = [];

            foreach ($this->rows as [$item, $weight, $width, $height, $depth]) {
                $zero = array_map(static fn (?float $value): bool => $value !== null && $value == 0, [$weight, $width, $height, $depth]);

                if (\in_array(true, $zero, true) && \in_array(false, $zero, true)) {
                    $ids[$item] = $item;
                }
            }

            ksort($ids);

            return array_values($ids);
        }

        public function execute()
        {
            // Named by what it does and to which table, the prefix put in as the driver puts it.
            $sql = $this->replacePrefix((string) $this->sql);
            $this->ran[] = preg_match('/^(UPDATE|ALTER TABLE) (`\w+`)/', $sql, $m) === 1 ? $m[1] . ' ' . $m[2] : $sql;

            if (str_starts_with($sql, 'ALTER TABLE')) {
                if ($this->refuse) {
                    throw new \RuntimeException('ALTER command denied');
                }

                preg_match_all('/MODIFY `(\w+)` decimal\(24,8\) DEFAULT NULL/', $sql, $modified);

                foreach ($modified[1] as $column) {
                    $this->columns[$column] = [null, 'YES'];
                }

                $this->ran[\count($this->ran) - 1] .= ' ' . implode(',', $modified[1]);

                return true;
            }

            if (str_starts_with($sql, 'UPDATE')) {
                foreach ($this->columns as [, $nullable]) {
                    if ($nullable !== 'YES') {
                        throw new \RuntimeException('Column cannot be null');
                    }
                }

                $this->affected = 0;

                foreach ($this->rows as $i => $row) {
                    if ($row[1] !== null && $row[1] == 0 && $row[2] !== null && $row[2] == 0 && $row[3] !== null && $row[3] == 0 && $row[4] !== null && $row[4] == 0) {
                        $this->rows[$i] = [$row[0], null, null, null, null];
                        $this->affected++;
                    }
                }

                return true;
            }

            return true;
        }

        public function getAffectedRows()
        {
            return $this->affected;
        }
    }

    /** The site: the messages it was given. */
    final class Site
    {
        /** @var list<array{0: string, 1: string}> */
        public array $messages = [];

        public function enqueueMessage($message, $type = 'message'): void
        {
            $this->messages[] = [$type, (string) $message];
        }

        public function get($name, $default = null)
        {
            // The maintenance log is not written here: a file logger asks the site's log folder, refused.
            throw new \RuntimeException('no log folder here');
        }
    }

    echo "A variant's weight and sizes follow the product where the default of 0 is left, nowhere else\n" . str_repeat('=', 70) . "\n";

    $script = new \ReflectionClass('com_alfaInstallerScript');

    if (!$script->hasMethod('inheritVariantSizes') || !$script->hasConstant('VARIANT_SIZES')) {
        is_same('[V1] ★ script.php gives the variants\' sizes the install SQL\'s definition, by their default (inheritVariantSizes(), VARIANT_SIZES)', false, true);
        echo "  {$pass}/" . ($pass + $fail) . " passed\n";
        exit(1);
    }

    /** One installation's step on this table: what ran, what was said, the table after. */
    $install = static function (Variants $db) use ($script): array {
        $container = new \Joomla\DI\Container();
        $container->share('DatabaseDriver', $db);
        Factory::$container = $container;
        $site = new Site();
        (new \ReflectionProperty(Factory::class, 'application'))->setValue(null, $site);
        $installer = $script->newInstanceWithoutConstructor();
        (new \ReflectionProperty('com_alfaInstallerScript', 'packageVersion'))->setValue($installer, '3.0.0');
        $db->ran = [];
        $script->getMethod('inheritVariantSizes')->invoke($installer);

        return ['ran' => $db->ran, 'said' => $site->messages];
    };
    $zeroDefaults = static fn (string $default = '0.00000000', string $nullable = 'YES'): array => array_fill_keys(['weight', 'width', 'height', 'depth'], [$default, $nullable]);

    // The demo's variants: 19 of 40 with four 0, a few with some 0 and others not, the rest with their own sizes.
    $rows = [];

    for ($i = 1; $i <= 40; $i++) {
        $rows[] = match (true) {
            $i <= 19 => [100 + intdiv($i, 5), 0.0, 0.0, 0.0, 0.0],
            $i <= 22 => [200 + $i, 0.0, 30.0, 20.0, 10.0],
            default => [300 + $i, 1.5, 30.0, 20.0, 10.0],
        };
    }

    // [V1]
    $demo = new Variants($zeroDefaults(), $rows);
    $first = $install($demo);
    is_same('[V1] ★ the variants of four 0 follow the product, then the four columns take the install SQL\'s definition', $first['ran'], ['UPDATE `jos_alfa_item_combinations`', 'ALTER TABLE `jos_alfa_item_combinations` weight,width,height,depth']);
    is_same('[V1] ★ the 19 of the demo, and only they', [\count(array_filter($demo->rows, static fn (array $row): bool => $row[1] === null)), $demo->columns], [19, array_fill_keys(['weight', 'width', 'height', 'depth'], [null, 'YES'])]);
    is_same('[V1] ★ the message names how many, then the products of the variants with some 0 and others not', $first['said'], [
        ['message', 'Variants that follow their product\'s weight and sizes again: 19. Each held 0 for its weight, width, height and depth, the default of shops made before Alfa Commerce 2.0.0, so shipping by weight charged nothing for it; now it is charged as its product. A variant takes sizes of its own again in the product\'s Variants tab.'],
        ['warning', 'COM_ALFA_INSTALL_PARTIAL_ZERO_SIZES:3|220, 221, 222'],
    ]);

    // [V2]
    foreach (['MySQL' => null, 'MariaDB' => 'NULL'] as $server => $default) {
        $typed = new Variants(array_fill_keys(['weight', 'width', 'height', 'depth'], [$default, 'YES']), [[500, 0.0, 0.0, 0.0, 0.0], [501, 0.0, 30.0, 20.0, 10.0]]);
        $since200 = $install($typed);
        is_same("[V2] ★ defaults NULL already ({$server}): nothing runs, nothing is said, the gift card typed 0, 0, 0, 0 keeps it", [$since200, $typed->rows[0]], [['ran' => [], 'said' => []], [500, 0.0, 0.0, 0.0, 0.0]]);
    }

    // [V3]
    $demo->rows[] = [600, 0.0, 0.0, 0.0, 0.0];
    is_same('[V3] ★ run again (a shop at 2.3.0 updated again): nothing, a variant typed 0, 0, 0, 0 since keeps it', [$install($demo), end($demo->rows)], [['ran' => [], 'said' => []], [600, 0.0, 0.0, 0.0, 0.0]]);

    // [V4]
    $none = new Variants($zeroDefaults('0'), [[700, 1.0, 2.0, 3.0, 4.0]]);
    is_same('[V4] defaults of 0 (written \'0\') and no variant of four 0: the columns change, no message of variants', $install($none), ['ran' => ['UPDATE `jos_alfa_item_combinations`', 'ALTER TABLE `jos_alfa_item_combinations` weight,width,height,depth'], 'said' => []]);

    // [V5]
    $notNull = new Variants($zeroDefaults('0.00000000', 'NO'), [[800, 0.0, 0.0, 0.0, 0.0]]);
    $strict = $install($notNull);
    is_same('[V5] columns NOT NULL: the columns change first, then the variants', [$strict['ran'], $notNull->rows[0], \count($strict['said'])], [['ALTER TABLE `jos_alfa_item_combinations` weight,width,height,depth', 'UPDATE `jos_alfa_item_combinations`'], [800, null, null, null, null], 1]);

    // [V6]
    $refused = new Variants($zeroDefaults('0.00000000', 'NO'), [[900, 0.0, 0.0, 0.0, 0.0]], true);
    $failed = $install($refused);
    is_same('[V6] a column that refuses: an error that says it, the defaults still 0, no variant changed, so the next installation does it again', [
        $failed['said'][0][0] ?? '',
        str_contains($failed['said'][0][1] ?? '', 'could not let the variants\' weight and sizes follow their product: jos_alfa_item_combinations (ALTER command denied)'),
        \count($failed['said']),
        $refused->columns['weight'],
        $refused->rows[0],
    ], ['error', true, 1, ['0.00000000', 'NO'], [900, 0.0, 0.0, 0.0, 0.0]]);
    $halfway = new Variants($zeroDefaults(), [[901, 0.0, 0.0, 0.0, 0.0], [902, 0.0, 1.0, 1.0, 1.0]], true);
    $stopped = $install($halfway);
    is_same('[V6] nullable columns that refuse to change: the variants already given back are said beside the error, the defaults still 0 for the next installation', [
        array_column($stopped['said'], 0),
        str_contains($stopped['said'][1][1] ?? '', 'weight and sizes again: 1.'),
        $halfway->columns['depth'],
        $halfway->rows[0],
    ], [['error', 'message', 'warning'], true, ['0.00000000', 'YES'], [901, null, null, null, null]]);

    // [V7]
    $source = $read('script');
    $update = $read('update');
    $sys = (array) parse_ini_string($read('words'), false, INI_SCANNER_RAW);
    is_same('[V7] ★ one owner: 3.0.0.sql no longer changes the four columns or the variants', [
        preg_match('/MODIFY\s+`(weight|width|height|depth)`/', $update),
        preg_match('/UPDATE\s+`#__alfa_item_combinations`/', $update),
    ], [0, 0]);
    is_same('[V7] ★ postflight makes the step among the schema steps, on install and update alike, after the columns are widened; the partial ones are named only from it', [
        // After the widening, in the same run of schema steps: another step may stand between them (the defaults).
        (bool) preg_match('/\$this->widenColumns\(\);(?:\s*\n\s*\$this->\w+\(\);)*\s*\n\s*\$this->inheritVariantSizes\(\);/', $source),
        substr_count($source, '$this->namePartialZeroSizes()'),
        (bool) preg_match('/if \(\$tookDefault\) \{\s*\$this->namePartialZeroSizes\(\);/', $source),
    ], [true, 1, true]);
    is_same('[V7] the messages\' words are in the language file, as the fallbacks say them', [
        $sys['COM_ALFA_INSTALL_ZERO_SIZES_RESET'] ?? null,
        isset($sys['COM_ALFA_INSTALL_VARIANT_SIZES_FAILED']),
    ], [
        'Variants that follow their product\'s weight and sizes again: %d. Each held 0 for its weight, width, height and depth, the default of shops made before Alfa Commerce 2.0.0, so shipping by weight charged nothing for it; now it is charged as its product. A variant takes sizes of its own again in the product\'s Variants tab.',
        true,
    ]);

    echo "  {$pass}/" . ($pass + $fail) . " passed\n";
    exit($GLOBALS['fail'] === 0 ? 0 : 1);
}

namespace Joomla\CMS\Language {
    /** Text answers the key, so the installer says its fallback; sprintf the key and its values: KEY:value|value. */
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }

        public static function sprintf(string $key, mixed ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }
    }
}
