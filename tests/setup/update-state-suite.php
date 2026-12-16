<?php

/**
 * AN INSTALL OR AN UPDATE FROM 2.2.0 OR 2.2.1 LEAVES THE SHOP IN THE STATE THE 3.0.0 CHANGELOG DESCRIBES.
 *
 * The state is read as it is, in the database and on disk: true on a shop updated long ago and right after an update in
 * the install and update gate. Each arm names the changelog entry it proves.
 *
 *   [U1] ★ (changelog: every Options setting stored with its default) every Options setting the Options form gives a
 *        default (config.xml) is stored in the Options, but Products of an unpublished category, whose absence is its
 *        default (Hidden) by design; and the installer's defaults, read from the form (ComponentOptions::defaults()),
 *        hold each such setting with the form's default, media_mime as the list of image types its empty form default
 *        means, and the Options with no field (ComponentOptions::NOT_ON_FORM) beside them.
 *   [U2] ★ (changelog: the Address, City or Postcode field a checkout lacks) Address, City and Postcode are each at
 *        most one checkout field (the field of that role, or a field of the shop's own with that name), and one that is
 *        there has its #__alfa_user_info column, on every shop. Whether each is there is the shop's history, not the
 *        code's: the update adds a field once, on the update from 2.2.1 or earlier to a shop that has none, and
 *        staff may delete it afterwards. A shop without one is said, not judged; only a clean install or update proves
 *        the fields are there (the final gate's lanes cf220, cf221, cf220own and cffresh), and
 *        setup/address-fields-update-suite.php proves they are a new shop's fields.
 *   [U3] ★ (changelog: a web address in every language with a name) every product, category and manufacturer with a
 *        name in a language has a web address there; and in each language no two records of one scope (a category's
 *        parent; every product; every manufacturer) are routed by the same address (their own there, else the default
 *        language's), as a save makes it. A record is named by its id alone.
 *   [U4] ★ (changelog: prices stored exactly as typed, to eight decimals) #__alfa_items_prices.value and override_value
 *        are DECIMAL(24,8).
 *   [U5] ★ (changelog: the stock movements lose transfer_id) the stock movements hold no transfer_id column and no key
 *        on it, no transfer headers table is left, and the code of the REST API names no transfer_id.
 *   [U6] ★ (changelog: the price index built again by the update) the price index built again after the update, one arm
 *        for both moments. While the build runs (right after the update): the storefront reads the previous index, no
 *        switch is recorded, the catalogue job is queued or running, and Tools > Rebuild catalogue projections says how
 *        far it is. Once it has switched (later), or with no build at all: every pricing context holds a row covering
 *        now for every product it is written for, with no gap in time (the switch's own completeness count).
 *   [U7] ★ (changelog: requires Joomla 6.2; an update starts from 2.2.0) the installer refuses Joomla 6.1.4, Joomla
 *        7.0.0, PHP 8.2.29 and an update from Alfa Commerce 2.1.4 (told to update to 2.2.1 first), each before anything
 *        changes, and lets Joomla 6.2.0 or a later Joomla 6, PHP 8.3 and an update from 2.2.0 or 2.2.1 through; the
 *        site holds no update file of a release before 2.2.0.
 *        The steps a shop takes once on coming to this line (the thumbnail box raised, the address fields added, the
 *        products of an unpublished category counted) run on the update from 2.2.0 or 2.2.1, and not on one from a
 *        build of this line, nor on an installation: what staff changed since is never made again.
 *        Data kept by an uninstall at another schema is refused, naming the release to install for it; at the schema the
 *        test builds of 3.0.0 wrote, 2.3.0, which no release has, it names 3.0.0's test build, never a release 2.3.0.
 *   [U8] ★ (changelog: the exact price of one piece on an order line) the order lines hold the exact figures of a
 *        piece, exact_base_unit_tax_incl, exact_reference_unit_tax_incl and exact_final_unit_tax_incl, as DECIMAL(24,8)
 *        that may be NULL, in that order after stated_unit_tax_incl; every line with whole-line money and a quantity
 *        holds all three (the update fills a line written before them from its money over its quantity, and every
 *        writer writes them since), and a line without whole-line money holds none, never guessed. A line that breaks
 *        either is named by its id.
 *
 * How [U7] asks. The Alfa Commerce floor is asked of the pure check the installer itself calls,
 * AlfaVersion::of($installed)->atLeast(UPDATE_FLOOR), with 2.1.4, 2.2.0, 2.2.1, 2.3.0 and 3.0.0. Joomla and PHP have no
 * pure check (preflight() compares JVERSION and PHP_VERSION inline): their floors are read as the installer declares them
 * ($minimumJoomla, $untestedJoomla, $minimumPhp, UPDATE_FLOOR, PREVIOUS_LINE_RELEASE), and the installer's own
 * preflight() is asked of an update with 6.1.4, 6.2.0, 6.2.5, 7.0.0, PHP 8.2.29, 8.3.0, 8.4.1 and Alfa Commerce 2.1.4,
 * 2.2.0 and 2.2.1, through a subclass that answers its version readers. A case the floors let through is stopped
 * before anything is written, at the step of an unfinished Clear everything, which the subclass reports as one: a pass
 * is told by that stop, never by a write.
 *
 * Reads only: nothing is written. The last [U7] arm reads #__alfa_meta (the job runner's pause) and #__schemas of
 * com_alfa as they were before preflight() was asked.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/update-state-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Event\Tools\GetToolActionsEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualAliasConfig;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Setup\AddressFieldsUpdate;
use Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Administrator\Service\Setup\MissingAddressesUpdate;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Tools\CoreToolProvider;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();

// The component's words and the installer's (com_alfa.sys), wherever the site keeps them.
foreach (['com_alfa', 'com_alfa.sys'] as $extension) {
    $app->getLanguage()->load($extension, JPATH_ADMINISTRATOR);
    $app->getLanguage()->load($extension, JPATH_ADMINISTRATOR . '/components/com_alfa');
}

$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** A failure of one part of the run, in words that carry no database account, host or schema. */
$failed = static fn (Throwable $e): string => $e::class . ': ' . ErrorText::of($e) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();

echo "An install or an update leaves the state the changelog describes\n" . str_repeat('=', 70) . "\n";

$tables = $db->getTableList();

// [U1] The Options.
echo "\nthe Options (changelog: every Options setting stored with its default)\n";

try {
    $form = simplexml_load_file($admin . '/config.xml');
    $formDefaults = [];

    foreach ($form === false ? [] : ($form->xpath('//field[@default]') ?: []) as $field) {
        $formDefaults[(string) $field['name']] = (string) $field['default'];
    }

    // The one setting with a form default that no installation writes, on purpose: its absence is its default.
    $byDesign = [CatalogAccessPolicy::CATEGORY_RULE_OPTION];
    $stored = ComponentOptions::stored(db: $db);
    $installed = ComponentOptions::defaults();
    $settings = array_values(array_diff(array_keys($formDefaults), $byDesign));
    $notStored = array_values(array_filter($settings, static fn (string $name): bool => !\array_key_exists($name, $stored)));
    $notListed = array_values(array_filter($settings, static fn (string $name): bool => !\array_key_exists($name, $installed)));
    $otherDefault = [];

    foreach ($settings as $name) {
        if (\array_key_exists($name, $installed) && !\is_array($installed[$name]) && (string) $installed[$name] !== $formDefaults[$name]) {
            $otherDefault[$name] = ['form' => $formDefaults[$name], 'installer' => $installed[$name]];
        }
    }

    $check('[U1] the Options form gives defaults to read', \count($settings) > 0, true);
    $check('[U1] ★ every Options setting with a default on the form is stored in the Options', $notStored, []);
    $check('[U1] ★ the installer\'s defaults hold every setting with a default on the form', $notListed, []);
    $check('[U1] ★ and holds each with the default the form shows', $otherDefault, []);
    $check('[U1] ★ media_mime is stored as the image types its empty form default means',
        [$formDefaults['media_mime'] ?? null, $installed['media_mime'] ?? null],
        ['', MediaHelper::DEFAULT_IMAGE_MIMES]);
    $check('[U1] ★ the Options with no field are installed beside them, and stored',
        [array_intersect_key($installed, ComponentOptions::NOT_ON_FORM) === ComponentOptions::NOT_ON_FORM, array_values(array_diff(array_keys(ComponentOptions::NOT_ON_FORM), array_keys($stored)))],
        [true, []]);
    $check('[U1] ★ the installer leaves out Products of an unpublished category, its absence being its default', \array_key_exists(CatalogAccessPolicy::CATEGORY_RULE_OPTION, $installed), false);
} catch (Throwable $e) {
    $check('[U1] the Options were read', $failed($e), 'no Throwable');
}

// [U2] The address fields.
echo "\nthe checkout's address fields (changelog: the Address, City or Postcode field a checkout lacks)\n";

try {
    $userColumns = array_change_key_case($db->getTableColumns('#__alfa_user_info', true));

    foreach (array_keys(AddressFieldsUpdate::FIELDS) as $role) {
        $byRole = $role;
        $byName = $role;
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'role', 'field_name']))
                ->from($db->quoteName('#__alfa_form_fields'))
                ->where('(' . $db->quoteName('role') . ' = :role OR LOWER(' . $db->quoteName('field_name') . ') = :name)')
                ->bind(':role', $byRole)
                ->bind(':name', $byName),
        )->loadObjectList() ?: [];
        $check("[U2] ★ {$role}: at most one checkout field is it, by its role or its name", \count($rows) <= 1, true);

        if ($rows === []) {
            // The shop's history: the update adds the field once, from 2.2.1 or earlier, and staff may delete it.
            echo "  note {$role}: this shop has no checkout field of it. The update adds one once, on the update from 2.2.1"
                . " or earlier to a shop that has none, and staff may delete it afterwards, so this is the shop's history:"
                . " only a clean install or update proves the field is there (the final gate's lanes cf220, cf221, cf220own"
                . " and cffresh)\n";

            continue;
        }

        if ((string) ($rows[0]->role ?? '') !== $role) {
            echo "  note {$role}: the one field is the shop's own of that name (#" . (int) $rows[0]->id . "), kept as it was\n";
        }

        $check("[U2] ★ {$role}: the field's #__alfa_user_info column is there", isset($userColumns[strtolower((string) $rows[0]->field_name)]), true);
    }
} catch (Throwable $e) {
    $check('[U2] the address fields were read', $failed($e), 'no Throwable');
}

// [U3] The web addresses.
echo "\nthe web addresses (changelog: a web address in every language with a name)\n";

try {
    $defaultTag = MultilingualHelper::getDefaultLanguageTag();
    $languages = array_values(array_unique(array_merge([$defaultTag], MultilingualHelper::getLanguageTags())));

    foreach (MissingAddressesUpdate::TABLES as $table => $key) {
        $main = $db->quoteName($db->replacePrefix($table));
        $defaultTable = $db->replacePrefix($table . '_' . $defaultTag);
        $scope = array_map(static fn (string $column): string => $db->quoteName('m.' . $column), MultilingualAliasConfig::SCOPE[$table]);

        foreach ($languages as $language) {
            $langTable = $db->replacePrefix($table . '_' . $language);

            if (!\in_array($langTable, $tables, true)) {
                echo "  note {$table} has no table in {$language}: nothing to read there\n";

                continue;
            }

            // The records with a name in this language and no address there, as the update looks for them.
            $unaddressed = array_map('intval', $db->setQuery(
                'SELECT t.' . $db->quoteName($key) . ' FROM ' . $db->quoteName($langTable) . ' AS t'
                . ' INNER JOIN ' . $main . ' AS m ON m.id = t.' . $db->quoteName($key)
                . " WHERE COALESCE(t.alias, '') = '' AND TRIM(COALESCE(t.name, '')) <> ''"
                . ' ORDER BY t.' . $db->quoteName($key),
                0,
                20,
            )->loadColumn() ?: []);
            $check("[U3] ★ {$table}, {$language}: every record with a name there has a web address there", $unaddressed, []);

            // The address each record is routed by in this language: its own there, else the default language's.
            $joinDefault = $langTable !== $defaultTable && \in_array($defaultTable, $tables, true);
            $routed = $joinDefault ? "COALESCE(NULLIF(t.alias, ''), d.alias)" : 't.alias';
            $clashes = $db->setQuery(
                'SELECT GROUP_CONCAT(m.id ORDER BY m.id) FROM ' . $main . ' AS m'
                . ' LEFT JOIN ' . $db->quoteName($langTable) . ' AS t ON t.' . $db->quoteName($key) . ' = m.id'
                . ($joinDefault ? ' LEFT JOIN ' . $db->quoteName($defaultTable) . ' AS d ON d.' . $db->quoteName($key) . ' = m.id' : '')
                . ' WHERE COALESCE(' . $routed . ", '') <> ''"
                . ' GROUP BY ' . implode(', ', array_merge($scope, [$routed]))
                . ' HAVING COUNT(*) > 1',
                0,
                20,
            )->loadColumn() ?: [];
            $check("[U3] ★ {$table}, {$language}: no two records of one scope are routed by the same address (ids)", $clashes, []);
        }
    }
} catch (Throwable $e) {
    $check('[U3] the web addresses were read', $failed($e), 'no Throwable');
}

// [U4] The price columns.
echo "\nthe price columns (changelog: prices stored exactly as typed, to eight decimals)\n";

try {
    $types = $db->setQuery(
        'SELECT COLUMN_NAME, LOWER(COLUMN_TYPE) AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        . ' AND TABLE_NAME = ' . $db->quote($db->replacePrefix('#__alfa_items_prices'))
        . " AND COLUMN_NAME IN ('value', 'override_value')",
    )->loadAssocList('COLUMN_NAME', 'type') ?: [];
    $check('[U4] ★ #__alfa_items_prices.value and override_value are DECIMAL(24,8)',
        ['value' => $types['value'] ?? null, 'override_value' => $types['override_value'] ?? null],
        ['value' => 'decimal(24,8)', 'override_value' => 'decimal(24,8)']);
} catch (Throwable $e) {
    $check('[U4] the price columns were read', $failed($e), 'no Throwable');
}

// [U5] The transfers.
echo "\nthe stock movements without transfers (changelog: the stock movements lose transfer_id)\n";

try {
    $movements = $db->quote($db->replacePrefix('#__alfa_inventory_movements'));
    $column = (int) $db->setQuery(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $movements
        . " AND COLUMN_NAME = 'transfer_id'",
    )->loadResult();
    $keys = $db->setQuery(
        'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $movements
        . " AND (INDEX_NAME = 'idx_transfer' OR COLUMN_NAME = 'transfer_id')",
    )->loadColumn() ?: [];
    $check('[U5] ★ the stock movements hold no transfer_id column', $column, 0);
    $check('[U5] ★ and no key on it', $keys, []);
    $check('[U5] ★ no transfer headers table is left', \in_array($db->replacePrefix('#__alfa_inventory_transfers'), $tables, true), false);

    $api = JPATH_ROOT . '/api/components/com_alfa/src';
    $read = 0;
    $naming = [];

    if (is_dir($api)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($api, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $read++;

            if (str_contains((string) file_get_contents($file->getPathname()), 'transfer_id')) {
                $naming[] = substr($file->getPathname(), \strlen($api) + 1);
            }
        }
    }

    $check('[U5] ★ no file of the REST API\'s code names transfer_id', [$read > 0, $naming], [true, []]);
} catch (Throwable $e) {
    $check('[U5] the stock movements were read', $failed($e), 'no Throwable');
}

// [U6] The price index.
echo "\nthe price index after the update (changelog: the price index built again by the update)\n";

try {
    // The job is read before the flag: a build that switches between the two reads is judged as switched, never as a
    // build whose job has already ended.
    $job = Runner::latestJob(scopeKey: CatalogueRebuildJob::NAME);
    $since = PriceIndexSyncService::buildStartedAt();
    $notice = '';

    if ($since !== null) {
        // The card of Tools > Rebuild catalogue projections, as the Tools page reads it.
        $event = new GetToolActionsEvent('onGetToolActions', []);
        (new CoreToolProvider())->onGetToolActions($event);

        foreach ($event->getActions() as $action) {
            if ($action->id === 'tools.projections') {
                $notice = (string) ($action->metadata['notice'] ?? '');
            }
        }

        // Switched while the card was read: judged as switched.
        $since = PriceIndexSyncService::buildStartedAt();
    }

    if ($since !== null) {
        echo "  note the build after the update is running since {$since} UTC: " . ProjectionManager::markedCount() . " product(s) still owed\n";
        $check('[U6] ★ while it builds, the storefront reads the previous index', \in_array($db->replacePrefix(PriceIndexSyncService::PREVIOUS_TABLE), $tables, true), true);
        $check('[U6] ★ while it builds, no switch is recorded', PriceIndexSyncService::switchedAt(), null);
        $check('[U6] ★ while it builds, the catalogue job is queued or running', \in_array($job['state'] ?? '', ['pending', 'running'], true) ? 'queued or running' : ($job['state'] ?? 'no job'), 'queued or running');
        $check('[U6] ★ while it builds, Tools > Rebuild catalogue projections says how far it is', $notice !== '', true);
    } else {
        $switched = PriceIndexSyncService::switchedAt();
        echo $switched === null ? "  note no build after an update is recorded on this shop\n" : "  note the storefront switched to this index at {$switched} UTC\n";

        if ($switched !== null && \in_array($db->replacePrefix(PriceIndexSyncService::PREVIOUS_TABLE), $tables, true)) {
            echo "  note the previous index is still there: the next update removes it\n";
        }

        $count = (new PriceIndexSyncService())->completeness();
        $short = [];

        foreach ($count['contexts'] as $context) {
            if ($context['covering'] !== $context['expected'] || $context['stale'] > 0) {
                $short[$context['id']] = ['expected' => $context['expected'], 'covering' => $context['covering'], 'stale' => $context['stale']];
            }
        }

        if ($count['leftOut'] !== []) {
            echo '  note ' . \count($count['leftOut']) . " product(s) are listed with no price until they can be priced\n";
        }

        $check('[U6] ★ every pricing context holds a row covering now for every product it is written for, with no gap in time',
            ['rows' => $count['rows'], 'contexts short' => $short, 'gaps' => $count['gaps']],
            ['rows' => true, 'contexts short' => [], 'gaps' => 0]);
    }
} catch (Throwable $e) {
    $check('[U6] the price index was read', $failed($e), 'no Throwable');
}

// [U7] The installer's refusals.
echo "\nthe installer's refusals (changelog: requires Joomla 6.2; an update starts from 2.2.0)\n";

try {
    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $admin . '/script.php';
    }

    $script = new ReflectionClass('com_alfaInstallerScript');
    $declared = $script->getDefaultProperties();
    $floor = (string) $script->getConstant('UPDATE_FLOOR');
    $check('[U7] ★ the installer asks Joomla 6.2.0 up to Joomla 7, PHP 8.3.0, and an update from 2.2.0, else 2.2.1 first',
        [$declared['minimumJoomla'] ?? null, $declared['untestedJoomla'] ?? null, $declared['minimumPhp'] ?? null, $floor, $script->getConstant('PREVIOUS_LINE_RELEASE')],
        ['6.2.0', '7.0.0', '8.3.0', '2.2.0', '2.2.1']);

    $floorSays = [];

    foreach (['2.1.4', '2.2.0', '2.2.1', '2.3.0', '3.0.0'] as $version) {
        $floorSays[$version] = AlfaVersion::of(version: $version)->atLeast(minimum: $floor);
    }

    $check('[U7] ★ the update floor refuses 2.1.4 and lets 2.2.0, 2.2.1, 2.3.0 and 3.0.0 through (AlfaVersion, as preflight asks it)',
        $floorSays, ['2.1.4' => false, '2.2.0' => true, '2.2.1' => true, '2.3.0' => true, '3.0.0' => true]);

    $onceFrom = [];

    foreach ([['update', '2.2.0'], ['update', '2.2.1'], ['update', '2.3.0'], ['update', (string) $script->getConstant('SCHEMA_VERSION')], ['update', null], ['install', null]] as [$type, $before]) {
        $installer = $script->newInstanceWithoutConstructor();
        (new ReflectionProperty($installer, 'versionBefore'))->setValue($installer, $before);
        $onceFrom[] = (new ReflectionMethod($installer, 'comesFromLineBefore'))->invoke($installer, $type);
    }

    $check('[U7] ★ the steps a shop takes once on coming to this line run on the update from 2.2.0 or 2.2.1, not from a build of this line, nor on an installation',
        $onceFrom, [true, true, false, false, false, false]);

    $refusals = [];

    foreach (['2.2.1', '2.3.0', (string) $script->getConstant('SCHEMA_VERSION')] as $schema) {
        // The words of its own language file, which the installer reads from the package.
        $installer = new class () extends com_alfaInstallerScript {
            public ?string $kept = null;

            public function __construct()
            {
            }

            protected function keptSchema(): array
            {
                return ['tables' => 1, 'schema' => $this->kept, 'prefix' => 'x_alfa_'];
            }
        };
        $installer->kept = $schema;
        (new ReflectionProperty(com_alfaInstallerScript::class, 'packageVersion'))->setValue($installer, '3.0.1');
        $refusal = (new ReflectionMethod(com_alfaInstallerScript::class, 'keptDataRefusal'))->invoke($installer);
        $refusals[$schema] = $refusal === null ? null : [
            'release' => preg_match('/Alfa Commerce ' . preg_quote($schema, '/') . ' to reconnect/', $refusal) === 1,
            'test build of 3.0.0' => str_contains($refusal, 'test build of 3.0.0') && str_contains($refusal, 'Install that test build again'),
        ];
    }

    $check('[U7] ★ data kept at 2.2.1 names that release to install, at 2.3.0 the test build of 3.0.0 and no release of that name; at this schema it is reconnected',
        $refusals, ['2.2.1' => ['release' => true, 'test build of 3.0.0' => false], '2.3.0' => ['release' => false, 'test build of 3.0.0' => true], (string) $script->getConstant('SCHEMA_VERSION') => null]);

    /** What the installer has written that a preflight could write: the job runner's pause and Joomla's schema record. */
    $written = static fn (): array => [
        'pause' => $db->setQuery(
            'SELECT ' . $db->quoteName('value') . ' FROM ' . $db->quoteName('#__alfa_meta') . ' WHERE ' . $db->quoteName('name') . " = 'runner.paused_until'",
        )->loadResult(),
        'schema' => $db->setQuery(
            'SELECT s.version_id FROM ' . $db->quoteName('#__schemas', 's') . ' INNER JOIN ' . $db->quoteName('#__extensions', 'e')
            . " ON e.extension_id = s.extension_id WHERE e.type = 'component' AND e.element = 'com_alfa'",
        )->loadResult(),
    ];
    $before = $written();
    $stop = 'the update state suite stops the update here';

    /**
     * The installer's preflight() of an update, asked with these versions: its answer and the messages it left. The
     * subclass answers the version readers, says every PHP extension is loaded, and reports an unfinished Clear
     * everything whose step stops the run: a case the floors let through ends there, before anything is written.
     */
    $ask = static function (string $joomla, string $php, string $alfa) use ($app, $stop): array {
        $app->getMessageQueue(true);
        $installer = new class ($joomla, $php, $alfa, $stop) extends com_alfaInstallerScript {
            public function __construct(
                private readonly string $askedJoomla,
                private readonly string $askedPhp,
                private readonly string $askedAlfa,
                private readonly string $stopWords,
            ) {
            }

            protected function platformVersion(): string
            {
                return $this->askedJoomla;
            }

            protected function phpVersion(): string
            {
                return $this->askedPhp;
            }

            protected function installedVersion(): string
            {
                return $this->askedAlfa;
            }

            protected function extensionLoaded(string $extension): bool
            {
                return true;
            }

            protected function componentExtensionId(): int
            {
                return 1;
            }

            protected function resetPhase(): string
            {
                return 'failed';
            }

            protected function skipUpdateFiles(Installer $installer): void
            {
                throw new RuntimeException($this->stopWords);
            }
        };
        $adapter = new class () {
            public function getParent(): Installer
            {
                return (new ReflectionClass(Installer::class))->newInstanceWithoutConstructor();
            }

            public function setRoute(string $route): void
            {
            }
        };
        $answer = $installer->preflight('update', $adapter);

        return [
            'answer' => $answer,
            'errors' => array_values(array_map(
                static fn (array $message): string => (string) $message['message'],
                array_filter($app->getMessageQueue(true), static fn (array $message): bool => ($message['type'] ?? '') === 'error'),
            )),
        ];
    };

    /** Whether one message of the run names every word given. */
    $names = static fn (array $asked, array $words): bool => \count($asked['errors']) === 1
        && array_filter($words, static fn (string $word): bool => !str_contains($asked['errors'][0], $word)) === [];

    $old = $ask('6.1.4', '8.3.0', '2.2.1');
    $check('[U7] ★ Joomla 6.1.4 is refused, the message naming 6.2.0 and 6.1.4', [$old['answer'], $names($old, ['6.2.0', '6.1.4'])], [false, true]);
    $next = $ask('7.0.0', '8.3.0', '2.2.1');
    $check('[U7] ★ Joomla 7.0.0 is refused, the message naming 7.0.0', [$next['answer'], $names($next, ['7.0.0'])], [false, true]);
    $oldPhp = $ask('6.2.0', '8.2.29', '2.2.1');
    $check('[U7] ★ PHP 8.2.29 is refused, the message naming 8.3.0 and 8.2.29', [$oldPhp['answer'], $names($oldPhp, ['8.3.0', '8.2.29'])], [false, true]);
    $older = $ask('6.2.0', '8.3.0', '2.1.4');
    $check('[U7] ★ an update from 2.1.4 is refused and told to update to 2.2.1 first (2.1.4, 2.2.0 and 2.2.1 named)', [$older['answer'], $names($older, ['2.1.4', '2.2.0', '2.2.1'])], [false, true]);

    foreach ([['6.2.0', '8.3.0', '2.2.0'], ['6.2.0', '8.3.0', '2.2.1'], ['6.2.5', '8.4.1', '2.2.1']] as [$joomla, $php, $alfa]) {
        $through = $ask($joomla, $php, $alfa);
        $check("[U7] ★ Joomla {$joomla}, PHP {$php} and an update from {$alfa} pass every floor (stopped by the suite after them)", [$through['answer'], $names($through, [$stop])], [false, true]);
    }

    $check('[U7] ★ the refusals changed nothing: the job runner\'s pause and the schema record read as before', $written(), $before);

    $updateFiles = array_map(static fn (string $file): string => basename($file, '.sql'), glob($admin . '/sql/updates/mysql/*.sql') ?: []);
    $beforeFloor = array_values(array_filter($updateFiles, static fn (string $version): bool => version_compare($version, $floor, 'lt')));
    $check('[U7] ★ the site holds update files, none of a release before 2.2.0', [$updateFiles !== [], $beforeFloor], [true, []]);
} catch (Throwable $e) {
    $check('[U7] the installer was asked', $failed($e), 'no Throwable');
}

// [U8] The exact figures of an order line's piece.
echo "\nthe exact figures of an order line's piece (changelog: the exact price of one piece on an order line)\n";

try {
    $lines = $db->replacePrefix('#__alfa_order_items');
    $exact = ['exact_base_unit_tax_incl', 'exact_reference_unit_tax_incl', 'exact_final_unit_tax_incl'];
    $shape = [];

    foreach ($db->setQuery(
        'SELECT COLUMN_NAME, LOWER(COLUMN_TYPE) AS type, IS_NULLABLE, ORDINAL_POSITION FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($lines)
        . " AND COLUMN_NAME IN ('stated_unit_tax_incl', " . implode(', ', array_map([$db, 'quote'], $exact)) . ')'
        . ' ORDER BY ORDINAL_POSITION',
    )->loadAssocList() ?: [] as $column) {
        $shape[] = [(string) $column['COLUMN_NAME'], (string) $column['type'], (string) $column['IS_NULLABLE']];
    }

    $check('[U8] ★ the order lines hold the three as DECIMAL(24,8) that may be NULL, in order after stated_unit_tax_incl', $shape, [
        ['stated_unit_tax_incl', 'decimal(24,8)', 'YES'],
        ['exact_base_unit_tax_incl', 'decimal(24,8)', 'YES'],
        ['exact_reference_unit_tax_incl', 'decimal(24,8)', 'YES'],
        ['exact_final_unit_tax_incl', 'decimal(24,8)', 'YES'],
    ]);

    $anyNull = '(' . implode(' IS NULL OR ', $exact) . ' IS NULL)';
    $anyHeld = '(' . implode(' IS NOT NULL OR ', $exact) . ' IS NOT NULL)';
    $named = static fn (string $where): array => array_map('intval', $db->setQuery(
        'SELECT id FROM ' . $db->quoteName($lines) . ' WHERE ' . $where . ' ORDER BY id',
        0,
        20,
    )->loadColumn() ?: []);

    $check('[U8] ★ every line with whole-line money and a quantity holds all three (ids of those that do not)',
        $named('base_total_tax_excl IS NOT NULL AND base_total_tax_incl IS NOT NULL AND reference_total_tax_incl IS NOT NULL AND quantity > 0 AND ' . $anyNull),
        []);
    $check('[U8] ★ a line without whole-line money holds none of them (ids of those that do)', $named('base_total_tax_excl IS NULL AND ' . $anyHeld), []);
} catch (Throwable $e) {
    $check('[U8] the order lines were read', $failed($e), 'no Throwable');
}

echo "\nupdate state: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
