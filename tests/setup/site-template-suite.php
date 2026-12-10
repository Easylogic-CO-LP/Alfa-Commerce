<?php

/**
 * A SUITE DRAWS WITH THE DEFAULT STYLE OF ITS TEMPLATES FOLDER'S CLIENT, AND ENDS RED, SAYING WHY, WITHOUT ONE.
 *
 * tests/harness/SiteTemplate.php pins the template a suite's application draws with: the default style of the client
 * whose templates folder JPATH_THEMES is, read from the database the suite runs on, or Joomla's own fallback for that
 * client when the database has no template styles table at all, its folder checked as Joomla checks it. It is the one
 * way the suites pin a template.
 *
 *   [ST1] ★ the site's templates folder: the site's default style, with its settings; not the administrator's
 *         default, not another site style, not the first folder under the templates folder
 *   [ST2] ★ the administrator's templates folder: the administrator's default style, not the site's
 *   [ST3] ★ a child style whose folder holds no index.php is found by its parent's, as Joomla finds it, and the
 *         application inherits from that parent
 *   [ST4] ★ a database with no template styles table: Joomla's own fallback for the client (cassiopeia for the site,
 *         atum for the administrator), its folder still checked
 *   [ST5] ★ refused naming why: a table with no default style for the client (never the fallback, though its folder
 *         is there), a default style whose folder holds no index.php, a folder that is neither the site's templates
 *         folder nor the administrator's; pin() then ends the suite red, a FAIL line naming why and exit 1, never
 *         skipped, in a process of its own
 *   [ST6] ★ a child template of the suite's own, on a run: its folder <word>_<six hex digits> under the site's
 *         templates, its templateDetails.xml naming the site's default as its parent (the default's own parent when the
 *         default is a child), holding only the files given; its style the site's default (home 1, the parent's
 *         settings) in the run's table, the parent's no longer the default there; pin() then draws with it, inheriting
 *         from the parent; the shop's templates folder, the child aside, as it was (shopState()); the folder's removal
 *         kept for the process's end (ProcessEnd)
 *   [ST7] ★ off a run and outside the seal, refused before anything is written, naming the suite: no folder, no
 *         statement
 *   [ST8] ★ a child folder of the same word a killed run left, marked as a suite's, is swept when the next is made; a
 *         folder of another word, or one without the mark, stays; a file outside html/ or a path with .. is refused
 *
 * A database of its own: SQLite in memory, with Joomla's template styles table or without it, and a site's folder
 * and an administrator's folder of its own in the system's temporary folder, removed at the end.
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

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Joomla\Application\AbstractApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Registry\Registry;

// A site's folder of the suite's own, with its templates folder and the administrator's.
$root = (string) ($options['root'] ?? sys_get_temp_dir() . '/site-template-' . bin2hex(random_bytes(3)));
$siteThemes = $root . '/templates';
$adminThemes = $root . '/administrator/templates';

/** A database in memory: Joomla's template styles table with these rows [template, client, home, params, parent], or none (null). */
$database = static function (?array $styles): SqliteDriver {
    $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'st_']);
    $db->connect();

    if ($styles === null) {
        $db->setQuery('CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY)')->execute();

        return $db;
    }

    $db->setQuery(
        'CREATE TABLE `#__template_styles` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `template` TEXT NOT NULL, `client_id` INTEGER NOT NULL,'
        . " `home` TEXT NOT NULL DEFAULT '0', `title` TEXT NOT NULL DEFAULT '', `params` TEXT NOT NULL DEFAULT '{}', `parent` TEXT NOT NULL DEFAULT '',"
        . ' `inheritable` INTEGER NOT NULL DEFAULT 0)',
    )->execute();

    foreach ($styles as [$template, $client, $home, $params, $parent]) {
        $row = (object) ['template' => $template, 'client_id' => $client, 'home' => $home, 'params' => $params, 'parent' => $parent];
        $db->insertObject('#__template_styles', $row);
    }

    return $db;
};

// [ST5]'s process: a table with no default site style, pinned for the site's folder.
if (isset($options['child'])) {
    $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    SiteTemplate::pin($app, $database([['atum', 1, '1', '{}', '']]), $siteThemes, $root, $root . '/administrator');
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

echo "The template a suite draws with, pinned\n" . str_repeat('=', 70) . "\n";

// The site's templates: aaa first by name, atum (as if the administrator's were there too), cassiopeia and zeta with
// their index.php, child without one. The administrator's: adminx and atum with their index.php.
foreach ([$siteThemes . '/aaa' => true, $siteThemes . '/atum' => true, $siteThemes . '/cassiopeia' => true, $siteThemes . '/zeta' => true,
    $siteThemes . '/child' => false, $adminThemes . '/adminx' => true, $adminThemes . '/atum' => true] as $folder => $index) {
    mkdir($folder, 0700, true);

    if ($index) {
        file_put_contents($folder . '/index.php', '<?php');
    }
}

// Removed with everything in it when this process ends (harness ProcessEnd).
ProcessEnd::folder($root);

/** An application as a suite has one, its template not yet resolved. */
$application = static function (): CMSApplication {
    $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
    (new \ReflectionProperty(AbstractApplication::class, 'config'))->setValue($app, new Registry());

    return $app;
};
/**
 * The style pinned for a templates folder, as [template, a setting, parent, inherits]; why it was refused, when it was.
 * The refusal is read first (style()), so a refused pin never ends this suite.
 */
$pinOrWhy = static function (?array $styles, string $themes) use ($database, $application, $root): array {
    $db = $database($styles);

    try {
        SiteTemplate::style(db: $db, client: SiteTemplate::client(themes: $themes, site: $root, administrator: $root . '/administrator'), themes: $themes);
    } catch (\RuntimeException $e) {
        return [$e->getMessage()];
    }

    $app = $application();
    SiteTemplate::pin($app, $db, $themes, $root, $root . '/administrator');
    $template = (new \ReflectionProperty(CMSApplication::class, 'template'))->getValue($app);

    return [$template->template, $template->params->get('colour'), $template->parent, (string) $app->get('themeInherits', '')];
};
$styles = [
    ['adminx', 1, '1', '{"colour":"admin"}', ''],
    ['aaa', 0, '0', '{"colour":"aaa"}', ''],
    ['zeta', 0, '0', '{"colour":"zeta"}', ''],
    ['cassiopeia', 0, '1', '{"colour":"blue"}', ''],
];

// ── ST1 ─────────────────────────────────────────────────────────────────────
echo "ST1 the site's folder\n";
$check('[ST1] ★ the site\'s default style with its settings: not the administrator\'s, not another site style, not the first folder', $pinOrWhy($styles, $siteThemes), ['cassiopeia', 'blue', '', '']);

// ── ST2 ─────────────────────────────────────────────────────────────────────
echo "ST2 the administrator's folder\n";
$check('[ST2] ★ the administrator\'s default style, not the site\'s', $pinOrWhy($styles, $adminThemes), ['adminx', 'admin', '', '']);

// ── ST3 ─────────────────────────────────────────────────────────────────────
echo "ST3 a child style\n";
$check('[ST3] ★ a child style whose folder holds no index.php is found by its parent\'s, and the application inherits from that parent',
    $pinOrWhy([['aaa', 0, '0', '{}', ''], ['child', 0, '1', '{"colour":"child"}', 'cassiopeia']], $siteThemes), ['child', 'child', 'cassiopeia', 'cassiopeia']);

// ── ST4 ─────────────────────────────────────────────────────────────────────
echo "ST4 no template styles table\n";
unlink($adminThemes . '/atum/index.php');
$noAtum = $pinOrWhy(null, $adminThemes);
file_put_contents($adminThemes . '/atum/index.php', '<?php');
$check('[ST4] ★ no template styles table: Joomla\'s own fallback, cassiopeia for the site and atum for the administrator, its folder still checked', [
    $pinOrWhy(null, $siteThemes), $pinOrWhy(null, $adminThemes), $noAtum,
], [
    ['cassiopeia', null, '', ''], ['atum', null, '', ''], ["SiteTemplate: the administrator's template atum holds no index.php under {$adminThemes}"],
]);

// ── ST5 ─────────────────────────────────────────────────────────────────────
echo "ST5 none to draw with\n";
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' ' . escapeshellarg('root=' . $root) . ' child=1 2>&1', $said, $code);
$check('[ST5] ★ refused naming why: a table with no default style for the client (not the fallback), a style whose folder holds no index.php, a folder neither the site\'s nor the administrator\'s; pin() then ends red, a FAIL line and exit 1, never skipped', [
    $pinOrWhy([['atum', 1, '1', '{}', ''], ['cassiopeia', 0, '0', '{}', '']], $siteThemes),
    $pinOrWhy([['missing', 0, '1', '{}', '']], $siteThemes),
    $pinOrWhy($styles, $root),
    [$code, trim((string) end($said))],
], [
    ['SiteTemplate: the template styles hold no default style of the site to draw with'],
    ["SiteTemplate: the site's template missing holds no index.php under {$siteThemes}"],
    ["SiteTemplate: {$root} is neither the site's templates folder nor the administrator's"],
    [1, 'FAIL the template to draw with: SiteTemplate: the template styles hold no default style of the site to draw with'],
]);

// ── ST6 ─────────────────────────────────────────────────────────────────────
echo "ST6 a child template of the suite's own, on a run\n";
/** The run this process is on, as IsolatedRun keeps it (a site's run records itself so): set, or none. */
$onRun = static function (?array $state): void {
    (new \ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, $state);
};
$styles = [['cassiopeia', 0, '1', '{"brand":"1"}', ''], ['zeta', 0, '0', '{}', ''], ['atum', 1, '1', '{}', '']];
$runDb = $database($styles);
$shopDb = $database($styles);
$homes = static fn (SqliteDriver $db): array => array_map(
    static fn (array $row): array => [(string) $row['template'], (string) $row['home'], (string) $row['parent'], (string) $row['params']],
    $db->setQuery('SELECT template, home, parent, params FROM `#__template_styles` WHERE client_id = 0 ORDER BY id')->loadAssocList() ?: [],
);
$shopBefore = SiteTemplate::shopState(db: $shopDb, prefix: 'st_', site: $root);
$pending = ProcessEnd::pending();
$onRun(['prefix' => 'zsitetemplate00_', 'site' => 'st_', 'log' => sys_get_temp_dir()]);

try {
    $child = SiteTemplate::child(db: $runDb, word: 'zsttest', files: ['html/plg_system_alfaspotlight/card.php' => '<?php echo "child";'], site: $root);
} finally {
    $onRun(null);
}

$name = basename($child);
$xml = (string) file_get_contents($child . '/templateDetails.xml');
$held = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($child, FilesystemIterator::SKIP_DOTS)) as $file) {
    $held[] = substr($file->getPathname(), \strlen($child) + 1);
}

sort($held);
$app = $application();
$pinned = SiteTemplate::pin($app, $runDb, $siteThemes, $root, $root . '/administrator');
$check('[ST6] ★ the child: its folder under the site\'s templates, its templateDetails.xml naming cassiopeia, only the file given', [
    preg_match('/^zsttest_[0-9a-f]{6}$/', $name), \dirname($child) === $siteThemes, str_contains($xml, '<parent>cassiopeia</parent>'),
    str_contains($xml, '<author>' . SiteTemplate::CHILD_AUTHOR . '</author>'), $held,
], [1, true, true, true, ['html/plg_system_alfaspotlight/card.php', 'templateDetails.xml']]);
$check('[ST6] ★ its style the site\'s default in the run\'s table, with the parent\'s settings; the parent\'s no longer the default; pin() draws with it, inheriting from cassiopeia', [
    $homes($runDb), [$pinned->template, $pinned->parent, $pinned->params->get('brand')],
], [[['cassiopeia', '0', '', '{"brand":"1"}'], ['zeta', '0', '', '{}'], [$name, '1', 'cassiopeia', '{"brand":"1"}']], [$name, 'cassiopeia', '1']]);
$check('[ST6] ★ the shop\'s styles and templates folder, the child aside, as they were; the child\'s removal kept for the process\'s end', [
    SiteTemplate::shopState(db: $shopDb, prefix: 'st_', site: $root) === $shopBefore, ProcessEnd::pending() - $pending,
], [true, 1]);

// ── ST7 ─────────────────────────────────────────────────────────────────────
echo "ST7 refused off a run and outside the seal\n";
$offDb = $database($styles);
$watch = new \Joomla\Database\Monitor\DebugMonitor();
$offDb->setMonitor($watch);
$foldersBefore = glob($siteThemes . '/zstoff_*') ?: [];

try {
    SiteTemplate::child(db: $offDb, word: 'zstoff', site: $root);
    $offRefused = 'made';
} catch (RuntimeException $e) {
    $offRefused = $e->getMessage();
}

$offDb->setMonitor(null);
$check('[ST7] ★ refused before anything is written, naming the suite: no folder, no statement', [
    str_starts_with($offRefused, 'SiteTemplate: site-template-suite.php would register a template style in the shop\'s own table'),
    glob($siteThemes . '/zstoff_*') ?: [], $watch->getLogs(),
], [true, $foldersBefore, []]);

// ── ST8 ─────────────────────────────────────────────────────────────────────
echo "ST8 a killed run's child, swept\n";
$plant = static function (string $name, bool $marked) use ($siteThemes): string {
    mkdir($siteThemes . '/' . $name);
    file_put_contents($siteThemes . '/' . $name . '/templateDetails.xml', $marked ? '<extension><author>' . SiteTemplate::CHILD_AUTHOR . '</author></extension>' : '<extension/>');

    return $siteThemes . '/' . $name;
};
$killed = $plant('zstsweep_abc123', true);
$unmarked = $plant('zstsweep_def456', false);
$other = $plant('zstother_abc123', true);
$onRun(['prefix' => 'zsitetemplate00_', 'site' => 'st_', 'log' => sys_get_temp_dir()]);

try {
    $next = SiteTemplate::child(db: $database($styles), word: 'zstsweep', site: $root);
    $refusedFiles = [];

    foreach (['templateDetails.xml', 'html/../index.php'] as $path) {
        try {
            SiteTemplate::child(db: $database($styles), word: 'zstsweep', files: [$path => ''], site: $root);
            $refusedFiles[] = 'made';
        } catch (InvalidArgumentException $e) {
            $refusedFiles[] = $e->getMessage();
        }
    }
} finally {
    $onRun(null);
}

$check('[ST8] ★ the killed run\'s child is swept; one without the mark, and another word\'s, stay; a file outside html/ or with .. refused', [
    is_dir($killed), is_dir($unmarked), is_dir($other), is_dir($next), $refusedFiles,
], [false, true, true, true, [
    'SiteTemplate: a child template holds overrides under html/ alone, never templateDetails.xml',
    'SiteTemplate: a child template holds overrides under html/ alone, never html/../index.php',
]]);
ProcessEnd::removeTree($unmarked);
ProcessEnd::removeTree($other);

echo "\nsite template: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
