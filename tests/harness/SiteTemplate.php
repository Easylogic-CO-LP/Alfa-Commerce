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
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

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
}
