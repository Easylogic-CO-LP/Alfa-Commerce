<?php

/**
 * A SUITE DRAWS WITH THE SITE'S DEFAULT TEMPLATE STYLE, AND STOPS, SAYING WHY, WHEN THE SITE HAS NONE.
 *
 * tests/harness/SiteTemplate.php pins the template a suite's application draws with: the site's default style (client
 * 0, home 1), read from the database the suite runs on, its folder checked under JPATH_THEMES as Joomla checks it. It
 * is the one way the suites pin a template.
 *
 *   [ST1] ★ the site's default style is pinned, with its settings: not the administrator's default, not another
 *         site style, not the first folder under the templates folder
 *   [ST2] ★ a child style whose folder holds no index.php is found by its parent's, as Joomla finds it, and the
 *         application inherits from that parent
 *   [ST3] ★ a default style whose folder holds no index.php, and a site with no default style, are refused naming
 *         why; pin() then ends the suite red, never skipped: a FAIL line naming why and exit 1, in a process of its
 *         own
 *
 * A database of its own: SQLite in memory, with Joomla's template styles table, and a templates folder of its own in
 * the system's temporary folder, removed at the end.
 *
 *   php tests/setup/site-template-suite.php joomla=<docroot>     (from the repository)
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
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php') || !\extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Run with joomla=<docroot> and PHP's pdo_sqlite: the suite's database is SQLite in memory.\n");
    exit(2);
}

// The templates folder of the suite's own, as Joomla's JPATH_THEMES: defines.php keeps a JPATH_THEMES already defined.
$themes = (string) ($options['themes'] ?? sys_get_temp_dir() . '/site-template-' . bin2hex(random_bytes(3)));
\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
\define('JPATH_THEMES', $themes);
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';

use Joomla\Application\AbstractApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Registry\Registry;

/** A site's template styles in memory: each row [template, client, home, params, parent]. */
$site = static function (array $styles): SqliteDriver {
    $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'st_']);
    $db->connect();
    $db->setQuery(
        'CREATE TABLE `#__template_styles` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `template` TEXT NOT NULL, `client_id` INTEGER NOT NULL,'
        . " `home` TEXT NOT NULL DEFAULT '0', `params` TEXT NOT NULL DEFAULT '{}', `parent` TEXT NOT NULL DEFAULT '', `inheritable` INTEGER NOT NULL DEFAULT 0)",
    )->execute();

    foreach ($styles as [$template, $client, $home, $params, $parent]) {
        $row = (object) ['template' => $template, 'client_id' => $client, 'home' => $home, 'params' => $params, 'parent' => $parent];
        $db->insertObject('#__template_styles', $row);
    }

    return $db;
};

// [ST3]'s process: a site with no default style, pinned.
if (isset($options['child'])) {
    $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    SiteTemplate::pin($app, $site([['cassiopeia', 1, '1', '{}', '']]));
    echo "pinned\n";

    exit(0);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The site's default template style, pinned\n" . str_repeat('=', 70) . "\n";

// The templates folder: aaa first by name, atum (as if the administrator's were there), cassiopeia and zeta with their
// index.php, child without one.
foreach (['aaa' => true, 'atum' => true, 'cassiopeia' => true, 'zeta' => true, 'child' => false] as $folder => $index) {
    mkdir($themes . '/' . $folder, 0700, true);

    if ($index) {
        file_put_contents($themes . '/' . $folder . '/index.php', '<?php');
    }
}

register_shutdown_function(static function () use ($themes): void {
    foreach (glob($themes . '/*/index.php') ?: [] as $file) {
        unlink($file);
    }

    foreach (glob($themes . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
        rmdir($folder);
    }

    rmdir($themes);
});

/** An application as a suite has one, its template not yet resolved. */
$application = static function (): CMSApplication {
    $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    (new \ReflectionProperty(AbstractApplication::class, 'config'))->setValue($app, new Registry());

    return $app;
};
/** What the application holds as its template once pinned: [template, a setting, parent, inherits]. */
$pinned = static function (CMSApplication $app): array {
    $template = (new \ReflectionProperty(CMSApplication::class, 'template'))->getValue($app);

    return [$template->template, $template->params->get('colour'), $template->parent, (string) $app->get('themeInherits', '')];
};

/** A site's style pinned, as [template, a setting, parent, inherits]; why it was refused, when it was. */
$pinOrWhy = static function (SqliteDriver $db) use ($themes, $application, $pinned): array {
    try {
        SiteTemplate::defaultStyle(db: $db, themes: $themes);
    } catch (\RuntimeException $e) {
        return [$e->getMessage()];
    }

    $app = $application();
    SiteTemplate::pin($app, $db);

    return $pinned($app);
};

// ── ST1 ─────────────────────────────────────────────────────────────────────
echo "ST1 the site's default style\n";
$check('[ST1] ★ the site\'s default style with its settings: not the administrator\'s, not another site style, not the first folder', $pinOrWhy($site([
    ['atum', 1, '1', '{"colour":"admin"}', ''],
    ['aaa', 0, '0', '{"colour":"aaa"}', ''],
    ['zeta', 0, '0', '{"colour":"zeta"}', ''],
    ['cassiopeia', 0, '1', '{"colour":"blue"}', ''],
])), ['cassiopeia', 'blue', '', '']);

// ── ST2 ─────────────────────────────────────────────────────────────────────
echo "ST2 a child style\n";
$check('[ST2] ★ a child style whose folder holds no index.php is found by its parent\'s, and the application inherits from that parent',
    $pinOrWhy($site([['aaa', 0, '0', '{}', ''], ['child', 0, '1', '{"colour":"child"}', 'cassiopeia']])), ['child', 'child', 'cassiopeia', 'cassiopeia']);

// ── ST3 ─────────────────────────────────────────────────────────────────────
echo "ST3 none to draw with\n";
$refused = static function (SqliteDriver $db) use ($themes): string {
    try {
        SiteTemplate::defaultStyle(db: $db, themes: $themes);
    } catch (\RuntimeException $e) {
        return $e->getMessage();
    }

    return 'found';
};
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' ' . escapeshellarg('themes=' . $themes) . ' child=1 2>&1', $said, $code);
$check('[ST3] ★ a default style whose folder holds no index.php, and a site with no default style, are refused naming why; pin() then ends the suite red, a FAIL line naming why and exit 1, never skipped', [
    $refused($site([['aaa', 0, '0', '{}', ''], ['missing', 0, '1', '{}', '']])),
    $refused($site([['child', 0, '1', '{}', '']])),
    $refused($site([['cassiopeia', 0, '0', '{}', '']])),
    [$code, trim((string) end($said))],
], [
    "SiteTemplate: the site's default template style names missing, whose folder holds no index.php under {$themes}",
    "SiteTemplate: the site's default template style names child, whose folder holds no index.php under {$themes}",
    'SiteTemplate: the site has no default template style (site, home) to draw with',
    [1, 'FAIL the site\'s template to draw with: SiteTemplate: the site has no default template style (site, home) to draw with'],
]);

echo "\nsite template: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
