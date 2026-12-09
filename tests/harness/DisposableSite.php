<?php

/**
 * TEST ONLY: whether the site a suite runs on is one the relay laid fresh for the run, where an arm may change what
 * no copy holds.
 *
 * A checkout field made, renamed, or saved while its column is missing adds or renames a column of the customers'
 * details (#__alfa_user_info). The product makes that change on a connection of its own (SchemaChange), which no
 * copy of the seam reaches (ProcessSeam::OWN_CONNECTIONS). Over the REST API it happens in the request's own process,
 * which reads the site's configuration, so no isolated run reaches it either. A column added to a shop's table is a
 * change to that shop. Such an arm runs only on a site laid fresh for the run (the clean install), and everywhere else
 * it prints SKIP with refusal().
 *
 * The relay marks that site when it lays it: it writes the file MARKER under the site's root, holding mark() of the
 * database and table prefix in the site's configuration. A site without the file is not one laid fresh for the run,
 * and neither is a site whose file holds the mark of another database or prefix (a copied site, or a changed
 * database). No suite writes the file.
 *
 *   $notFresh = DisposableSite::refusal(root: JPATH_ROOT, database: (string) $app->get('db'), prefix: $db->getPrefix());
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

final class DisposableSite
{
    /** The relay's mark, under the site's root. */
    public const MARKER = 'tmp/alfa-disposable-site';

    /**
     * The mark of a site's database and table prefix, as the relay writes it: their SHA-256, a line end between them.
     *
     * @param  string  $database  The database in the site's configuration.
     * @param  string  $prefix    The site's table prefix.
     */
    public static function mark(string $database, string $prefix): string
    {
        return hash('sha256', $database . "\n" . $prefix);
    }

    /**
     * Why the site is not one laid fresh for the run, or null when it is: its root holds MARKER, and the file holds
     * the mark of the site's own database and prefix.
     *
     * @param  string  $root      The site's root.
     * @param  string  $database  The database in the site's configuration.
     * @param  string  $prefix    The site's table prefix.
     */
    public static function refusal(string $root, string $database, string $prefix): ?string
    {
        $file = rtrim($root, '/') . '/' . self::MARKER;

        if (!is_file($file)) {
            return 'this site was not laid fresh for the run: the relay marks such a site with ' . self::MARKER . ', and this site has no such file';
        }

        if (trim((string) file_get_contents($file)) !== self::mark($database, $prefix)) {
            return 'the mark in ' . self::MARKER . ' is for another database or table prefix, not this site\'s';
        }

        return null;
    }
}
