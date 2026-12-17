<?php

/**
 * TEST ONLY: the template a suite's application draws with, pinned one way.
 *
 * WHY THIS EXISTS. Joomla checks a template on the disk (CMSApplication::isValidTemplate(): its index.php under
 * JPATH_THEMES, else its parent's), and JPATH_THEMES is the templates folder of the folder a suite starts from: the
 * site's (a suite run from the site's root) or the administrator's (a suite run from the repository). A template the
 * application looks for that is not there makes getTemplate() throw, and every layout or page a suite draws needs one.
 * The suites each pinned one of their own, in many ways (the first folder under templates/, a style they read, a name):
 * this is the one way.
 *
 * WHAT IT PINS. The client is the one whose templates folder JPATH_THEMES is: the site's folder is client 0, the
 * administrator's client 1 (client()). That client's default style (home 1) is read from the database the suite runs
 * on: the run's own copy on a run (IsolatedRun copies the template styles with their rows), the shop's otherwise
 * (style()). A suite with no site database, whose database has no template styles table at all (a run in memory,
 * SQLite in memory, a stand-in driver), takes the template Joomla's own application falls back to for that client
 * (FALLBACK). The line between the two is the table's existence, never its content: a database that has the table and
 * no default style for the client means the harness broke (a run whose copy of the styles came up empty is such a
 * break). The style's folder is checked as Joomla checks it in both cases. A suite with none to draw with ends red,
 * with a FAIL line naming why: never skipped, and never a guess of another folder.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';
 *   SiteTemplate::pin($app);    // once the application is made; on a run, after IsolatedRun::start()
 *
 * A TEMPLATE OF THE SUITE'S OWN. A suite that needs a template override (a layout of its own, a product page of its
 * own) never writes into the site's templates: visitors are served those files. child() makes a Joomla child template
 * of the site's default, templates/<word>_<six hex digits>, its templateDetails.xml naming the parent and the folder
 * holding only the files the suite gives it or writes there later, and registers its style as the site's default only
 * in the run's own table (harness IsolatedRun) or in this process's copy of the template styles under the seal
 * (harness ProcessSeam), never in the shop's table, so the shop's pages never use it; anywhere else it refuses before
 * it writes anything, naming the suite. The folder is removed when the process ends (harness ProcessEnd), and a folder
 * of the same word an earlier process left (a killed run) is swept when the next one is made. shopState() is what a
 * suite compares before and after to prove the shop's own default style and template folders were left as they were.
 *
 *   $folder = SiteTemplate::child(db: $db, word: 'zsection', files: ['html/com_alfa/item/default.php' => $page]);
 *   SiteTemplate::pin($app);    // the application draws with the child, its parent the site's default
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessEnd.php';

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

final class SiteTemplate
{
    /**
     * The template Joomla's own application falls back to, by client, when it finds no style of its own:
     * SiteApplication::getTemplate() ("Try to find data for 'cassiopeia' template") and
     * AdministratorApplication::initialiseTemplate() ("$template->template = 'atum'").
     *
     * @var array<int, string>
     */
    public const FALLBACK = [0 => 'cassiopeia', 1 => 'atum'];

    /** The author a child template of a suite's own carries in its templateDetails.xml: the mark a sweep reads. */
    public const CHILD_AUTHOR = 'Alfa Commerce test run';

    /** @var list<string> The child templates' folders this process made (child()), which shopState() leaves out. */
    private static array $children = [];

    /**
     * Pin the default style of the client whose templates folder JPATH_THEMES is on the application, as Joomla keeps a
     * template (getTemplate()), with its parent as the template it inherits from. A suite with none to draw with ends
     * red: a FAIL line naming why, and exit 1.
     *
     * @param CMSApplication $app The suite's application.
     * @param DatabaseInterface|null $db The database to read the style from; Joomla's (the run's on a run) when not
     *                                   given.
     * @param string|null $themes The templates folder; JPATH_THEMES when not given.
     * @param string|null $site The site's folder; JPATH_SITE when not given.
     * @param string|null $administrator The administrator's folder; JPATH_ADMINISTRATOR when not given.
     *
     * @return object The style pinned: template, params, parent, inheritable.
     */
    public static function pin(CMSApplication $app, ?DatabaseInterface $db = null, ?string $themes = null, ?string $site = null, ?string $administrator = null): object
    {
        $themes ??= JPATH_THEMES;

        try {
            $client = self::client(themes: $themes, site: $site ?? JPATH_SITE, administrator: $administrator ?? JPATH_ADMINISTRATOR);
            $style = self::style(db: $db ?? Factory::getContainer()->get(DatabaseInterface::class), client: $client, themes: $themes);
        } catch (\RuntimeException $e) {
            echo '  FAIL the template to draw with: ', $e->getMessage(), "\n";
            exit(1);
        }

        (new \ReflectionProperty(CMSApplication::class, 'template'))->setValue($app, $style);
        $app->set('themeInherits', $style->parent);

        return $style;
    }

    /**
     * The client whose templates folder this is: 0 for the site's, 1 for the administrator's.
     *
     * @param string $themes The templates folder.
     * @param string $site The site's folder.
     * @param string $administrator The administrator's folder.
     *
     * @throws \RuntimeException When it is neither.
     */
    public static function client(string $themes, string $site, string $administrator): int
    {
        $folder = static fn (string $path): string => rtrim((string) (realpath($path) ?: $path), '/');

        return match ($folder($themes)) {
            $folder($site . '/templates') => 0,
            $folder($administrator . '/templates') => 1,
            default => throw new \RuntimeException("SiteTemplate: {$themes} is neither the site's templates folder nor the administrator's"),
        };
    }

    /**
     * The client's default style (home 1) from the database's template styles, or Joomla's own fallback for the client
     * when the database has no such table, once its folder is found under the templates folder: its own index.php,
     * else its parent's.
     *
     * @param DatabaseInterface $db The database to read it from.
     * @param int $client 0 for the site, 1 for the administrator.
     * @param string $themes The templates folder.
     *
     * @return object template, params (a Registry), parent, inheritable.
     *
     * @throws \RuntimeException Naming why, when the table holds no default style for the client, or neither the
     *                           style's folder nor its parent's holds an index.php.
     */
    public static function style(DatabaseInterface $db, int $client, string $themes): object
    {
        $who = $client === 1 ? 'administrator' : 'site';

        if (\in_array($db->replacePrefix('#__template_styles'), $db->getTableList(), true)) {
            $row = $db->setQuery(
                'SELECT ' . implode(', ', $db->quoteName(['template', 'params', 'parent', 'inheritable'])) . ' FROM ' . $db->quoteName('#__template_styles')
                . ' WHERE ' . $db->quoteName('client_id') . ' = ' . $client . ' AND ' . $db->quoteName('home') . " = '1'",
                0,
                1,
            )->loadObject();

            if ($row === null) {
                throw new \RuntimeException("SiteTemplate: the template styles hold no default style of the {$who} to draw with");
            }
        } else {
            $row = (object) ['template' => self::FALLBACK[$client], 'params' => '{}', 'parent' => '', 'inheritable' => 0];
        }

        $template = (string) $row->template;
        $parent = (string) ($row->parent ?? '');
        $found = static fn (string $name): bool => $name !== '' && is_file(rtrim($themes, '/') . '/' . $name . '/index.php');

        if (!$found($template) && !$found($parent)) {
            throw new \RuntimeException(
                "SiteTemplate: the {$who}'s template {$template}" . ($parent === '' ? '' : " (its parent {$parent})") . " holds no index.php under {$themes}",
            );
        }

        return (object) ['template' => $template, 'params' => new Registry((string) $row->params), 'parent' => $parent, 'inheritable' => (int) ($row->inheritable ?? 0)];
    }

    /**
     * A child template of the suite's own (the header, A TEMPLATE OF THE SUITE'S OWN): its folder made under the site's
     * templates folder, the files given written in it, and its style the site's default in the run's table or in this
     * process's copy, never in the shop's.
     *
     * @param DatabaseInterface $db The process's driver: the run's, or the sealed process's.
     * @param string $word The suite's own word, z and lowercase letters, that starts the template's name.
     * @param array<string, string> $files The overrides, by their path in the template's folder ('html/...').
     * @param string|null $site The site's folder; JPATH_SITE when not given.
     *
     * @return string The template's folder.
     *
     * @throws \InvalidArgumentException When the word or a file's path is not one this takes.
     * @throws \RuntimeException When the process is on no run and is not sealed, or the site has no default style.
     */
    public static function child(DatabaseInterface $db, string $word, array $files = [], ?string $site = null): string
    {
        if (preg_match('/^z[a-z]{2,15}$/', $word) !== 1) {
            throw new \InvalidArgumentException('SiteTemplate: a child template\'s word is z and two to fifteen lowercase letters, not ' . $word);
        }

        foreach (array_keys($files) as $path) {
            if (preg_match('#^html/[A-Za-z0-9_./-]+\.php$#', (string) $path) !== 1 || str_contains((string) $path, '..')) {
                throw new \InvalidArgumentException('SiteTemplate: a child template holds overrides under html/ alone, never ' . $path);
            }
        }

        $onRun = class_exists('IsolatedRun', false) && IsolatedRun::site() !== null;
        $sealed = class_exists('ProcessSeam', false) && ProcessSeam::sealed();

        if (!$onRun && !$sealed) {
            $suite = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['argv'][0] ?? 'the suite'));

            throw new \RuntimeException('SiteTemplate: ' . $suite . ' would register a template style in the shop\'s own table. A child template of a'
                . ' suite\'s own is the default on a run of its own tables (IsolatedRun) or under the seal, in its copies (ProcessSeam), never in the shop\'s');
        }

        if ($sealed) {
            ProcessSeam::engage($db, 'template_styles');
        }

        $default = $db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['template', 'parent', 'params'])) . ' FROM ' . $db->quoteName('#__template_styles')
            . ' WHERE ' . $db->quoteName('client_id') . ' = 0 AND ' . $db->quoteName('home') . " = '1'",
            0,
            1,
        )->loadObject();

        if ($default === null) {
            throw new \RuntimeException('SiteTemplate: the template styles hold no default style of the site to be the parent of a child template');
        }

        // Joomla's child templates have a parent of their own and no child: a default that is a child gives its parent.
        $parent = (string) ($default->parent ?: $default->template);
        $themes = rtrim($site ?? JPATH_SITE, '/') . '/templates';
        self::sweep(themes: $themes, word: $word);
        $name = $word . '_' . bin2hex(random_bytes(3));
        $folder = $themes . '/' . $name;

        if (!mkdir($folder, 0755)) {
            throw new \RuntimeException('SiteTemplate: the child template\'s folder ' . $folder . ' cannot be made');
        }

        ProcessEnd::folder($folder);
        self::$children[] = $folder;
        file_put_contents($folder . '/templateDetails.xml', '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<extension type="template" client="site">' . "\n"
            . '    <name>' . $name . '</name>' . "\n"
            . '    <author>' . self::CHILD_AUTHOR . '</author>' . "\n"
            . '    <inheritable>0</inheritable>' . "\n"
            . '    <parent>' . $parent . '</parent>' . "\n"
            . '    <files><folder>html</folder></files>' . "\n"
            . '</extension>' . "\n");

        foreach ($files as $path => $code) {
            $file = $folder . '/' . $path;

            if (!is_dir(\dirname($file)) && !mkdir(\dirname($file), 0755, true)) {
                throw new \RuntimeException('SiteTemplate: the child template\'s folder for ' . $path . ' cannot be made');
            }

            file_put_contents($file, $code);
        }

        $style = ['template' => $name, 'client_id' => 0, 'home' => '1', 'title' => $name . ' (' . self::CHILD_AUTHOR . ')', 'inheritable' => 0,
            'parent' => $parent, 'params' => (string) $default->params];

        if ($sealed) {
            ProcessSeam::update('template_styles', ['home' => '0'], ['client_id' => 0, 'home' => '1']);
            ProcessSeam::insert('template_styles', $style);
        } else {
            $db->setQuery('UPDATE ' . $db->quoteName('#__template_styles') . ' SET ' . $db->quoteName('home') . " = '0' WHERE "
                . $db->quoteName('client_id') . ' = 0 AND ' . $db->quoteName('home') . " = '1'")->execute();
            $row = (object) $style;
            $db->insertObject('#__template_styles', $row);
        }

        return $folder;
    }

    /**
     * What the shop's own template styles and site templates hold, to compare before and after a run: a checksum of
     * every style row of the shop's table, read on the connection given, and of every file under the site's templates
     * folder (its path, size and time) but the child templates this process made (child()).
     *
     * @param DatabaseInterface $db A connection that reads the shop's own tables (the census's second connection).
     * @param string $prefix The shop's table prefix.
     * @param string|null $site The site's folder; JPATH_SITE when not given.
     *
     * @return array{styles: string, templates: string}
     */
    public static function shopState(DatabaseInterface $db, string $prefix, ?string $site = null): array
    {
        $rows = $db->setQuery('SELECT * FROM ' . $db->quoteName($prefix . 'template_styles') . ' ORDER BY ' . $db->quoteName('id'))->loadAssocList() ?: [];
        $themes = rtrim($site ?? JPATH_SITE, '/') . '/templates';
        $listing = [];
        $own = array_map(static fn (string $folder): string => rtrim($folder, '/') . '/', self::$children);

        if (is_dir($themes)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($themes, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = $file->getPathname();

                if (array_filter($own, static fn (string $folder): bool => str_starts_with($path, $folder)) === []) {
                    $listing[] = substr($path, \strlen($themes)) . "\t" . $file->getSize() . "\t" . $file->getMTime();
                }
            }
        }

        sort($listing);

        return ['styles' => sha1((string) json_encode($rows)), 'templates' => sha1(implode("\n", $listing))];
    }

    /**
     * Remove the child templates of this word an earlier process left (a killed run): each folder named <word>_<six hex
     * digits> whose templateDetails.xml carries CHILD_AUTHOR; any other folder stays.
     *
     * @param string $themes The site's templates folder.
     * @param string $word The suite's word.
     */
    private static function sweep(string $themes, string $word): void
    {
        foreach (glob($themes . '/' . $word . '_*', \GLOB_ONLYDIR) ?: [] as $left) {
            if (preg_match('/^' . preg_quote($word, '/') . '_[0-9a-f]{6}$/', basename($left)) === 1
                && str_contains((string) @file_get_contents($left . '/templateDetails.xml'), '<author>' . self::CHILD_AUTHOR . '</author>')) {
                ProcessEnd::removeTree($left);
            }
        }
    }
}
