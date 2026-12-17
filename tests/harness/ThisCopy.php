<?php

/**
 * TEST ONLY: a suite refuses a docroot that runs another copy of the parts it reads.
 *
 * WHY THIS EXISTS. Joomla reads an extension's files from the docroot: the component's forms, layouts, sources and
 * install SQL, its media, a plugin's settings, a module. A suite run from the repository against a docroot that holds
 * another install of them tests this copy's code against that install's files. field-values-save-reach-suite failed
 * 22 of 45 that way on a docroot whose forms/itemfield.xml had no Values tab, and nothing said why. Ten suites each
 * held a check of their own, each in other words; this is the one check.
 *
 * WHAT IT DOES. A suite names the parts it reads; orRefuse() compares the docroot's folder of each with this copy's by
 * their real paths, links resolved. When any differs it writes one message, naming each such folder and the folder of
 * this copy it must link to, and the process ends with 2 before anything runs. This copy is the copy the suite runs
 * from: from the repository, the repository's folders (the docroot's folders must be links to them); installed, the
 * component the suite runs from and the folders of its own docroot, so a docroot given in joomla= that is another site
 * is refused too.
 *
 * THE PARTS, as a suite names them:
 *   component                   administrator/components/com_alfa   the repository's administrator folder
 *   site                        components/com_alfa                 the repository's site folder
 *   media                       media/com_alfa                      the repository's media folder
 *   plugin:<group>/<element>    plugins/<group>/<element>           the repository's plugins/<group>/<element>
 *   module:<name>               modules/<name>                      the repository's modules/<name>, and
 *                               media/<name>                        its media folder, when the module has one
 *
 *   require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
 *   ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'plugin:alfa-item-fields/choice']);
 *
 * Proved by tests/setup/this-copy-suite.php.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

final class ThisCopy
{
    /**
     * Refuse a docroot that runs another copy of a part the suite reads: the one message, and the process ends with 2.
     *
     * @param string       $docroot The docroot the suite runs Joomla from.
     * @param list<string> $parts   The parts the suite reads (THE PARTS above).
     */
    public static function orRefuse(string $docroot, array $parts): void
    {
        $differences = self::differences(docroot: $docroot, copy: \dirname(__DIR__, 2), parts: $parts);

        if ($differences === []) {
            return;
        }

        fwrite(STDERR, self::message(differences: $differences));
        exit(2);
    }

    /**
     * The docroot's folders that are not this copy's, each with the folder of this copy it must link to.
     *
     * @param string       $docroot The docroot.
     * @param string       $copy    The copy's root: the repository's, or the installed component's folder.
     * @param list<string> $parts   The parts (THE PARTS above).
     *
     * @return array<string, string> The docroot's folder, from the docroot, => this copy's folder.
     *
     * @throws LogicException For a part that is none of THE PARTS.
     */
    public static function differences(string $docroot, string $copy, array $parts): array
    {
        $docroot = rtrim($docroot, '/');
        $copy = rtrim($copy, '/');
        $differences = [];

        foreach (self::folders(copy: $copy, parts: $parts) as $folder => $own) {
            $there = realpath($docroot . '/' . $folder);
            $here = realpath($own);

            if ($there === false || $here === false || $there !== $here) {
                $differences[$folder] = $own;
            }
        }

        return $differences;
    }

    /**
     * The message a refused docroot is given, the same for every suite.
     *
     * @param array<string, string> $differences What differences() answers.
     */
    public static function message(array $differences): string
    {
        $lines = '';

        foreach ($differences as $folder => $own) {
            $lines .= '  ' . $folder . ' to ' . $own . "\n";
        }

        return "The docroot runs another copy of what this suite reads: Joomla would read those files, not this copy's. "
            . "Link each of these to this copy, or run the installed copy:\n" . $lines;
    }

    /**
     * Each part's folders: the docroot's folder, from the docroot, => this copy's folder.
     *
     * @param string       $copy  The copy's root.
     * @param list<string> $parts The parts.
     *
     * @return array<string, string>
     *
     * @throws LogicException For a part that is none of THE PARTS.
     */
    private static function folders(string $copy, array $parts): array
    {
        // Installed, the copy is the component's administrator folder, and its other folders are its own docroot's.
        $installed = !is_dir($copy . '/administrator/src');
        $own = $installed
            ? ['component' => $copy, 'site' => \dirname($copy, 3) . '/components/com_alfa', 'media' => \dirname($copy, 3) . '/media/com_alfa',
                'plugins' => \dirname($copy, 3) . '/plugins', 'modules' => \dirname($copy, 3) . '/modules', 'mediaOf' => \dirname($copy, 3) . '/media']
            : ['component' => $copy . '/administrator', 'site' => $copy . '/site', 'media' => $copy . '/media',
                'plugins' => $copy . '/plugins', 'modules' => $copy . '/modules', 'mediaOf' => ''];
        $folders = [];

        foreach ($parts as $part) {
            if ($part === 'component') {
                $folders['administrator/components/com_alfa'] = $own['component'];
            } elseif ($part === 'site') {
                $folders['components/com_alfa'] = $own['site'];
            } elseif ($part === 'media') {
                $folders['media/com_alfa'] = $own['media'];
            } elseif (preg_match('#^plugin:([a-z0-9_-]+)/([a-z0-9_-]+)$#', $part, $plugin) === 1) {
                $folders['plugins/' . $plugin[1] . '/' . $plugin[2]] = $own['plugins'] . '/' . $plugin[1] . '/' . $plugin[2];
            } elseif (preg_match('#^module:(mod_[a-z0-9_]+)$#', $part, $module) === 1) {
                $folders['modules/' . $module[1]] = $own['modules'] . '/' . $module[1];
                // A module's media: in the repository its media folder, installed the docroot's media/<name>.
                $media = $installed ? $own['mediaOf'] . '/' . $module[1] : $own['modules'] . '/' . $module[1] . '/media';

                if (is_dir($media)) {
                    $folders['media/' . $module[1]] = $media;
                }
            } else {
                throw new LogicException('ThisCopy knows no part "' . $part . '": component, site, media, plugin:<group>/<element> or module:<name>.');
            }
        }

        return $folders;
    }
}
