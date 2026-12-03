<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * The component Options of Alfa Commerce as an installation writes them: their defaults, and the one writer the
 * installation steps use.
 *
 * The defaults are the Options form's own (config.xml), read from it: every field that has a default is installed with
 * that default, so a shop that never saved its Options stores what the Options form shows, and a default is changed
 * on the form and nowhere else. A few Options have no field and are listed here (NOT_ON_FORM): the setup's own state
 * (setup_completed, setup_version) and what Joomla's versioning reads (save_history, history_limit). An Option whose
 * field has no default is not installed: the code that reads it falls back to its own default (the layout choices
 * and the stock messages among them). One field is stored differently from its form default on purpose: media_mime's form default is
 * empty, which means the default image types (MediaHelper::resolveAllowedMimes()), and the installation stores those
 * types as its list. One field with a default is not installed on purpose: Products of an unpublished category
 * (CatalogAccessPolicy::CATEGORY_RULE_OPTION), whose absence means its default, Hidden, so no installation or update
 * writes it.
 *
 * The installer seeds the defaults on every install and update (missing keys only), Clear everything writes them as
 * they are, and Reset to default saves them through Joomla's own Options save. The subset in
 * SyncHelper::PRICES_DISPLAY_KEYS also builds the price display of each customer group
 * (SyncHelper::buildDefaultPricesDisplay()).
 *
 * @since  2.1.0
 */
final class ComponentOptions
{
    /**
     * The Options with no field on the Options form, with what an installation stores: the setup's own state, and
     * Joomla's versioning (VersionableModelTrait), which reads save_history and history_limit.
     *
     * @var array<string, scalar>
     *
     * @since  2.3.0
     */
    public const NOT_ON_FORM = [
        'setup_completed' => 0,
        'setup_version' => '',
        'save_history' => 0,
        'history_limit' => 5,
    ];

    /**
     * The installed Options, read from the Options form once a request.
     *
     * @var array<string, mixed>|null
     *
     * @since  2.3.0
     */
    private static ?array $defaults = null;

    /**
     * The Options an installation writes: each field of the Options form (config.xml) that has a default, with that
     * default as the form saves it, and the Options with no field ({@see self::NOT_ON_FORM}).
     *
     * A whole number is stored as a number, a subform's JSON as its object (as the Options save stores it) and a
     * multiple choice as a list. media_mime's empty default is stored as the default image types it means; Products
     * of an unpublished category is left out, its absence being its default.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException When the Options form cannot be read.
     *
     * @since  2.3.0
     */
    public static function defaults(): array
    {
        if (self::$defaults !== null) {
            return self::$defaults;
        }

        $path = \dirname(__DIR__, 3) . '/config.xml';
        $form = is_file($path) ? simplexml_load_file($path) : false;

        if ($form === false) {
            throw new RuntimeException('The Options form of Alfa Commerce could not be read: ' . $path);
        }

        $defaults = [];

        foreach ($form->xpath('//field[@name and @default]') ?: [] as $field) {
            $name = (string) $field['name'];

            if ($name !== CatalogAccessPolicy::CATEGORY_RULE_OPTION) {
                $defaults[$name] = self::asSaved(field: $field);
            }
        }

        if (($defaults['media_mime'] ?? null) === []) {
            $defaults['media_mime'] = MediaHelper::DEFAULT_IMAGE_MIMES;
        }

        return self::$defaults = $defaults + self::NOT_ON_FORM;
    }

    /**
     * A field's default in the shape it is stored in (see defaults()).
     *
     * @param SimpleXMLElement $field The field of the Options form.
     *
     * @since  2.3.0
     */
    private static function asSaved(SimpleXMLElement $field): mixed
    {
        $default = (string) $field['default'];

        if ((string) $field['type'] === 'subform') {
            $decoded = json_decode($default, true);

            return \is_array($decoded) ? $decoded : $default;
        }

        if (\in_array((string) $field['multiple'], ['true', '1'], true)) {
            return $default === '' ? [] : array_map('trim', explode(',', $default));
        }

        return (string) (int) $default === $default ? (int) $default : $default;
    }

    /**
     * Keys kept in the Options that are records, not settings: Reset to default and Clear
     * everything carry them over unchanged. `setup_created_menu_ids` names the menu items the setup
     * created (Setup\MenuProvisioningService), which stay Joomla rows: once the record is lost, which
     * of them Alfa made can no longer be told.
     *
     * @var string[]
     *
     * @since  2.1.0
     */
    public const CARRIED = ['setup_created_menu_ids'];

    /**
     * The records among stored Options that a reset carries over ({@see self::CARRIED}), as stored.
     *
     * @param array<string, mixed> $stored The Options as stored.
     *
     * @return array<string, mixed>
     *
     * @since  2.1.0
     */
    public static function carried(array $stored): array
    {
        return array_intersect_key($stored, array_flip(self::CARRIED));
    }

    /**
     * The Options as stored, read from the extension row (not from the request's cached copy,
     * which an earlier write of the same request may have made stale).
     *
     * @param DatabaseInterface|null $db The connection; the container's by default.
     *
     * @return array<string, mixed>
     *
     * @since  2.1.0
     */
    public static function stored(?DatabaseInterface $db = null): array
    {
        $db ??= Factory::getContainer()->get(DatabaseInterface::class);

        $stored = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_alfa'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component')),
        )->loadResult();

        $params = !empty($stored) ? json_decode((string) $stored, true) : [];

        return \is_array($params) ? $params : [];
    }

    /**
     * Stored Options with every default they lack added: existing values always win, so an
     * update never changes a choice the shop made.
     *
     * @param array<string, mixed> $stored The Options as stored.
     *
     * @return array<string, mixed>
     *
     * @since  2.1.0
     */
    public static function withDefaults(array $stored): array
    {
        return array_merge(self::defaults(), $stored);
    }

    /**
     * Write the Options of the extension row as given, in one statement, then drop Joomla's cached
     * copy of the component records in both clients and give this request the new values.
     *
     * The installation steps' writer: an install, an update and Clear everything write through
     * here. A shop's own Options save goes through Joomla's Options save, and so does Reset to
     * default.
     *
     * Array values nest as real JSON arrays through the single json_encode below, the shape the
     * Options form writes. They must never be pre-encoded into strings: Registry->get() would
     * return the string, and MediaHelper::resolveAllowedMimes() would read it as one bogus MIME.
     *
     * @param array<string, mixed> $params The Options to store.
     * @param DatabaseInterface|null $db The connection; the container's by default.
     *
     * @throws RuntimeException When the row cannot be written.
     *
     * @since  2.1.0
     */
    public static function write(array $params, ?DatabaseInterface $db = null): void
    {
        $db ??= Factory::getContainer()->get(DatabaseInterface::class);
        $before = self::stored(db: $db);
        $json = json_encode($params);

        if ($json === false) {
            throw new RuntimeException('The Options of Alfa Commerce could not be encoded: ' . json_last_error_msg());
        }

        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote($json))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_alfa'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component')),
        )->execute();

        self::forgetCachedRecords();
        self::followStoredPages(before: $before, after: $params);

        try {
            ComponentHelper::getComponent('com_alfa')->setParams(new Registry($params));
        } catch (Throwable) {
            // A request that never loaded the component records has nothing to refresh.
        }
    }

    /**
     * The one rule for the stored guest pages after a write of the Options: when an Option that changes what such a
     * page shows changed between the two, the pages Joomla's page cache stored are dropped ({@see PageCache::forget()}).
     * Those Options are Online sales, so no stored page keeps prices and buy buttons the shop no longer shows, or the
     * reverse, When a translation is missing in a text, so no stored page keeps the default language's text where
     * the shop now leaves it out, or the reverse, and Products of an unpublished category, so no stored page keeps
     * a product the shop now hides, or misses one it now shows. Every path that writes the Options asks it: write() (an install, an
     * update, Clear everything), Reset to default, and a shop's own Options save, which Joomla writes itself, not
     * through write() (System - Alfa Commerce Sync asks it after that save).
     *
     * @param array<string, mixed> $before The Options before the write.
     * @param array<string, mixed> $after The Options written.
     *
     * @since  2.3.0
     */
    public static function followStoredPages(array $before, array $after): void
    {
        // What a stored page shows of each, as the storefront reads it.
        $shows = static fn (array $params): array => [
            'sells_online' => (int) ($params['catalogue_only'] ?? 0) !== 1,
            'missing_text_empty' => (string) ($params[MultilingualHelper::MISSING_TEXT_OPTION] ?? MultilingualHelper::MISSING_TEXT_DEFAULT)
                === MultilingualHelper::MISSING_TEXT_EMPTY,
            'category_products_shown' => (string) ($params[CatalogAccessPolicy::CATEGORY_RULE_OPTION] ?? '') === CatalogAccessPolicy::CATEGORY_RULE_SHOWN,
        ];

        $was = $shows($before);
        $now = $shows($after);

        if ($was === $now) {
            return;
        }

        PageCache::forget();
    }

    /**
     * Drop Joomla's cached component records (the `_system` cache group), so the next request of the site or the
     * administrator reads the row as it is now. Both keep them in Joomla's cache folder (the Global Configuration's
     * cache path, administrator/cache when none is set). Joomla's own Options save cleans them itself; every other write
     * of the Options asks this.
     *
     * @since  2.1.0
     */
    public static function forgetCachedRecords(): void
    {
        try {
            Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('callback', ['defaultgroup' => '_system'])
                ->clean();
        } catch (Throwable) {
            // A cache that cannot be cleaned expires on its own; the row is right.
        }
    }
}
