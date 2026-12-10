<?php

/**
 * TEST ONLY: the site's default template style, pinned on the application a suite draws with.
 *
 * WHY THIS EXISTS. A suite runs from the site's root, so JPATH_THEMES is the site's templates folder. The
 * administrator's application looks for its own template (Atum) there and does not find it: Joomla checks a template on
 * the disk (CMSApplication::isValidTemplate(), its index.php under JPATH_THEMES, else its parent's), and getTemplate()
 * then throws. Every layout or page a suite draws needs one. The suites each pinned one of their own, in many ways (the
 * first folder under templates/, a style they read, a name): this is the one way.
 *
 * WHAT IT PINS. The site's default style (client 0, home 1), read from the database the suite runs on: the run's own
 * copy on a run (IsolatedRun copies the template styles with their rows), the shop's otherwise. Its folder is checked
 * as Joomla checks it: its own index.php under JPATH_THEMES, else its parent's. A site with no default style, or whose
 * style's folder is not there, means the harness broke (every site the suites run on has a default site template; a
 * run's copy of the styles that came up empty is such a break): the suite ends red, with a FAIL line naming why, never
 * skipped and never with a guess of another folder.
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
     * Pin the site's default style on the application, as Joomla keeps a template (getTemplate()), with its parent as
     * the template it inherits from. A site that has none to draw with ends the suite red: a FAIL line naming why, and
     * exit 1.
     *
     * @param CMSApplication $app The suite's application.
     * @param DatabaseInterface|null $db The database to read the style from; Joomla's (the run's on a run) when not
     *                                     given.
     *
     * @return object The style pinned: template, params, parent, inheritable.
     */
    public static function pin(CMSApplication $app, ?DatabaseInterface $db = null): object
    {
        try {
            $style = self::defaultStyle(db: $db ?? Factory::getContainer()->get(DatabaseInterface::class), themes: JPATH_THEMES);
        } catch (\RuntimeException $e) {
            echo '  FAIL the site\'s template to draw with: ', $e->getMessage(), "\n";
            exit(1);
        }

        (new \ReflectionProperty(CMSApplication::class, 'template'))->setValue($app, $style);
        $app->set('themeInherits', $style->parent);

        return $style;
    }

    /**
     * The site's default style (client 0, home 1), as Joomla keeps a template, once its folder is found under the
     * themes folder: its own index.php, else its parent's.
     *
     * @param DatabaseInterface $db The database to read it from.
     * @param string $themes The templates folder (JPATH_THEMES).
     *
     * @return object template, params (a Registry), parent, inheritable.
     *
     * @throws \RuntimeException Naming why, when the site has no default style or neither its folder nor its parent's
     *                           holds an index.php.
     */
    public static function defaultStyle(DatabaseInterface $db, string $themes): object
    {
        $row = $db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['template', 'params', 'parent', 'inheritable'])) . ' FROM ' . $db->quoteName('#__template_styles')
            . ' WHERE ' . $db->quoteName('client_id') . ' = 0 AND ' . $db->quoteName('home') . " = '1'",
            0,
            1,
        )->loadObject();

        if ($row === null) {
            throw new \RuntimeException('SiteTemplate: the site has no default template style (site, home) to draw with');
        }

        $template = (string) $row->template;
        $parent = (string) ($row->parent ?? '');
        $found = static fn (string $name): bool => $name !== '' && is_file(rtrim($themes, '/') . '/' . $name . '/index.php');

        if (!$found($template) && !$found($parent)) {
            throw new \RuntimeException(
                "SiteTemplate: the site's default template style names {$template}" . ($parent === '' ? '' : " (its parent {$parent})")
                . ", whose folder holds no index.php under {$themes}",
            );
        }

        return (object) ['template' => $template, 'params' => new Registry((string) $row->params), 'parent' => $parent, 'inheritable' => (int) ($row->inheritable ?? 0)];
    }
}
