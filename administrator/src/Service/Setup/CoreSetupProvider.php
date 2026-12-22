<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\SignUpHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Setup\MenuProvisioningService;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The component's own setup checks, registered through the same event plugins use,
 * and, like {@see \Alfa\Component\Alfa\Administrator\Service\Tools\CoreToolProvider},
 * NOT as a plugin: "store cannot take an order" must not be disableable.
 *
 * Every probe tests CORRECTNESS, not presence: a payment method row whose backing
 * plugin is disabled is not an active payment method, an unpublished category is not
 * a category customers can browse. (Presence-only probes are how another shop system shows
 * "Your Store Is Ready" on a store that cannot check out.)
 *
 * Probes are existence reads (LIMIT 1 on indexed columns) or params reads: cheap
 * enough that the cache in {@see SetupHelper} exists for politeness, not survival.
 *
 * The checklist holds the steps an administrator completes. What is only to be known (Joomla's page cache, a
 * library missing or disabled, an Alfa extension not built for this version, online sales switched off, products
 * priced only from a larger quantity than they sell from) is a notification ({@see InformationNotices},
 * {@see ExtensionCompatibility}), never a row.
 *
 * @since  2.0.0
 */
final class CoreSetupProvider
{
    /**
     * Reserved owner identity; mirrors CoreToolProvider so ownership rendering and
     * routing treat core and plugins uniformly.
     *
     * @var string
     * @since  2.0.0
     */
    public const OWNER_GROUP = 'core';
    public const OWNER_NAME = 'com_alfa';

    /**
     * The checks built so far by {@see self::checks()}.
     *
     * @var SetupCheck[]
     * @since  2.2.0
     */
    private array $checks = [];

    /**
     * The core checklist, each check owned by core.com_alfa (it enters the collecting event through the event's
     * constructor, before any plugin is asked, as the menu's core entries do). Priorities encode the natural DOING
     * order, higher first: identity before currency before tax before methods before catalogue.
     *
     * @return SetupCheck[]
     *
     * @since  2.0.0
     */
    public function checks(): array
    {
        $this->checks = [];

        $this->check('store.identity', 'COM_ALFA_SETUP_CHECK_IDENTITY_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_IDENTITY_REASON')
            ->cta('index.php?option=com_config&view=component&component=com_alfa')
            ->tour('com_alfa.store-options')
            ->priority(950)
            ->probe(static function (): bool {
                $params = ComponentHelper::getParams('com_alfa');

                return trim((string) $params->get('store_name', '')) !== ''
                    && trim((string) $params->get('store_email', '')) !== '';
            });

        $this->check('store.currency', 'COM_ALFA_SETUP_CHECK_CURRENCY_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_CURRENCY_REASON')
            ->cta('index.php?option=com_config&view=component&component=com_alfa')
            ->tour('com_alfa.store-options')
            ->priority(900)
            ->probe(static function (): bool {
                // The param carries the ISO-4217 NUMBER (`number` column): the
                // contract of the Options field and of Pricing\Currency, never
                // the row id.
                $number = (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 978);

                return $number > 0 && self::exists(
                    table: '#__alfa_currencies',
                    where: ['number' => $number, 'state' => 1],
                );
            });

        // The shop keeps its texts and URLs under its default content language: the site language when that is a
        // published content language, else another one, read in its place. The shop works either way, so the step is
        // recommended; it comes before the texts are written, because a content language published for the site
        // language later becomes the default and the texts written before are not in it. The content language bell
        // names the same case.
        $this->check('language.content', 'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_REASON')
            ->cta('index.php?option=com_languages&view=languages')
            ->priority(860)
            ->probe(static fn (): bool => MultilingualHelper::contentLanguageProblem() === null)
            ->reasonArguments(
                arguments: static function (): array {
                    $problem = MultilingualHelper::contentLanguageProblem();

                    // Named only when a site language is set and another content language is used for it.
                    if ($problem === null || $problem['configured'] === '' || !$problem['published']) {
                        return [];
                    }

                    return array_map(
                        static fn (string $tag): string => htmlspecialchars_decode(MultilingualHelper::languageLabel(langCode: $tag), ENT_QUOTES),
                        [$problem['configured'], $problem['used']],
                    );
                },
                unnamed:   'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_UNNAMED',
            );

        $this->check('tax.configured', 'COM_ALFA_SETUP_CHECK_TAX_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_TAX_REASON')
            ->cta('index.php?option=com_alfa&view=taxes')
            ->tour('com_alfa.taxes')
            ->priority(850)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_taxes', where: ['state' => 1]));

        // The identity fields (name, email) ship seeded and locked, so a store
        // can take orders from day one; what this checks is whether the
        // merchant added their own checkout fields (an address). RECOMMENDED,
        // not required: a digital-goods store legitimately runs on name + email.
        $this->check('checkout.form', 'COM_ALFA_SETUP_CHECK_CHECKOUT_FORM_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_CHECKOUT_FORM_REASON')
            ->cta('index.php?option=com_alfa&view=formfields')
            ->tour('com_alfa.form-fields')
            ->priority(800)
            ->probe(static fn (): bool => self::hasMerchantCheckoutFields());

        // A required field whose plugin a visitor cannot use refuses every form that asks for it: the
        // form fails closed, and this row tells staff before a customer meets it.
        $this->check('form.fields_available', 'COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_REASON')
            ->cta('index.php?option=com_plugins&view=plugins&filter[folder]=alfa-form-fields')
            ->priority(790)
            ->probe(static fn (): bool => self::requiredFieldsWithoutPublicPlugin() === [])
            ->reasonArguments(
                arguments: static fn (): array => [self::namedFields(fields: self::requiredFieldsWithoutPublicPlugin())],
                unnamed:   'COM_ALFA_SETUP_CHECK_FORM_FIELD_PLUGINS_REASON_UNNAMED',
            );

        // Payment/shipping methods are RECOMMENDED, not
        // required: a store can legitimately run without them (catalogue mode,
        // quote/offline flows), so they never block "ready" or feed the notification.
        $this->check('payments.active', 'COM_ALFA_SETUP_CHECK_PAYMENTS_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_PAYMENTS_REASON')
            ->cta('index.php?option=com_alfa&view=payments')
            ->tour('com_alfa.payments')
            ->priority(750)
            ->probe(static fn (): bool => self::methodBackedByPlugin(table: '#__alfa_payments', folder: 'alfa-payments'));

        $this->check('shipping.active', 'COM_ALFA_SETUP_CHECK_SHIPPING_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_SHIPPING_REASON')
            ->cta('index.php?option=com_alfa&view=shipments')
            ->tour('com_alfa.shipping')
            ->priority(700)
            ->probe(static fn (): bool => self::methodBackedByPlugin(table: '#__alfa_shipments', folder: 'alfa-shipments'));

        $this->check('storefront.menu', 'COM_ALFA_SETUP_CHECK_MENU_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_MENU_REASON')
            ->cta('index.php?option=com_menus&view=items')
            ->tour(self::menuTourFor(MenuProvisioningService::REQUIRED))
            ->priority(650)
            // Configured is not the same as reachable: without published menu items the
            // storefront exists for nobody (the gap every competitor wizard leaves open),
            // and on a multilingual site, "reachable" means reachable in EVERY language.
            ->probe(static fn (): bool => self::storefrontReachable())
            // Where they go is the merchant's call, not ours: the row asks before it
            // builds anything, and the shop pages may live in a different menu from
            // the customer ones. Created ids are tracked so only OUR rows are ever
            // cleanup candidates.
            ->choice('menutype', 'COM_ALFA_SETUP_MENU_TARGET_LABEL', static fn (): array => MenuProvisioningService::menuOptions())
            ->provision(static fn (array $answers = []) => MenuProvisioningService::provisionStorefront(
                menutype: $answers['menutype'] ?? null,
                views:    MenuProvisioningService::REQUIRED,
            ));

        // Recommended, never required: the pages a shop works without but a CUSTOMER
        // does not. Same one-click fix: provisionStorefront() creates only what is
        // missing, so pressing it here cannot disturb what the merchant already made.
        $this->check('storefront.customer', 'COM_ALFA_SETUP_CHECK_CUSTOMER_PAGES_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_CUSTOMER_PAGES_REASON')
            ->cta('index.php?option=com_menus&view=items')
            ->tour(self::menuTourFor(self::customerViews()))
            ->priority(645)
            ->probe(static fn (): bool => MenuProvisioningService::missingViews(self::customerViews()) === [])
            // The sign-up page is left out while Joomla refuses sign-ups; the row says so in every state, since a
            // complete row shows no reason. Turning sign-ups on stays the administrator's, in Users: Options.
            ->note(static fn (): string => SignUpHelper::open() ? '' : 'COM_ALFA_SETUP_CHECK_CUSTOMER_PAGES_NO_SIGNUP')
            ->choice('menutype', 'COM_ALFA_SETUP_MENU_TARGET_LABEL', static fn (): array => MenuProvisioningService::menuOptions())
            ->provision(static fn (array $answers = []) => MenuProvisioningService::provisionStorefront(
                menutype: $answers['menutype'] ?? null,
                views:    self::customerViews(),
            ));

        // Optional: customers cancel their own orders only once the shop has given a cancellation status the customer
        // cancel role (the status a cancelled order moves to) and marked the statuses that allow it. Neither is ever
        // inferred, so an updated shop starts with it off. Two rows, since each is a choice of its own: the role on one
        // status, and the statuses that allow the cancel.
        $this->check('orders.customer_cancel', 'COM_ALFA_SETUP_CHECK_CUSTOMER_CANCEL_LABEL')
            ->tier(SetupCheck::TIER_OPTIONAL)
            ->reason('COM_ALFA_SETUP_CHECK_CUSTOMER_CANCEL_REASON')
            ->cta('index.php?option=com_alfa&view=orderstatuses')
            ->priority(640)
            ->probe(static fn (): bool => \Alfa\Component\Alfa\Site\Service\Order\CustomerCancel::target() !== null);

        $this->check('orders.customer_cancel_statuses', 'COM_ALFA_SETUP_CHECK_CUSTOMER_CANCEL_STATUSES_LABEL')
            ->tier(SetupCheck::TIER_OPTIONAL)
            ->reason('COM_ALFA_SETUP_CHECK_CUSTOMER_CANCEL_STATUSES_REASON')
            ->cta('index.php?option=com_alfa&view=orderstatuses')
            ->priority(641)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_orders_statuses', where: ['customer_can_cancel' => 1, 'state' => 1]));

        // Multilingual only: reachable in every language is half the contract: the
        // language switcher needs the copies ASSOCIATED or it drops the shopper on
        // the front page instead of the page they were reading. Silent on a
        // monolingual site (nothing to associate) and never destructive.
        $this->check('storefront.associations', 'COM_ALFA_SETUP_CHECK_MENU_ASSOC_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_MENU_ASSOC_REASON')
            ->cta('index.php?option=com_menus&view=items')
            ->tour(self::menuTourFor(array_keys(MenuProvisioningService::unassociatedViews()) ?: MenuProvisioningService::REQUIRED))
            ->priority(640)
            ->probe(static fn (): bool => MenuProvisioningService::unassociatedViews() === [])
            ->provision(static fn () => MenuProvisioningService::associateStorefront());

        $this->check('catalog.category', 'COM_ALFA_SETUP_CHECK_CATEGORY_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_CATEGORY_REASON')
            ->cta('index.php?option=com_alfa&view=categories')
            ->tour('com_alfa.categories')
            ->priority(600)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_categories', where: ['state' => 1]));

        $this->check('catalog.item', 'COM_ALFA_SETUP_CHECK_ITEM_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_ITEM_REASON')
            ->cta('index.php?option=com_alfa&view=items')
            ->tour('com_alfa.product')
            ->priority(550)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_items', where: ['state' => 1]));

        // Item fields drive the product form's own tabs AND variant combinations
        // (options are fields flagged to build them). A store that never touched
        // them gets a gentle nudge; one that STARTED defining fields but has none
        // published is mid-task: that gap blocks the product form, so it promotes
        // itself to required. Derived, never asked (no interviews).
        $anyFields = self::exists(table: '#__alfa_item_fields', where: []);
        $liveFields = self::exists(table: '#__alfa_item_fields', where: ['state' => 1]);

        $this->check('catalog.itemfields', 'COM_ALFA_SETUP_CHECK_ITEMFIELDS_LABEL')
            ->tier($anyFields && !$liveFields ? SetupCheck::TIER_REQUIRED : SetupCheck::TIER_OPTIONAL)
            ->reason('COM_ALFA_SETUP_CHECK_ITEMFIELDS_REASON')
            ->cta('index.php?option=com_alfa&view=itemfields')
            ->tour('com_alfa.item-fields')
            ->priority(540)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_item_fields', where: ['state' => 1]));

        $this->check('docs.series', 'COM_ALFA_SETUP_CHECK_SERIES_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_SERIES_REASON')
            ->cta('index.php?option=com_alfa&view=documentseries')
            ->tour('com_alfa.document-series')
            ->priority(400)
            ->probe(static fn (): bool => self::exists(table: '#__alfa_document_series', where: ['state' => 1]));

        // SKUs held by more than one product or variant: each SKU names one unit, so the REST API cannot find such a SKU
        // and no other unit can take it. The count is all of them; the reason names the first ones, a display limit,
        // and says how many more there are. Read once per computation: the state and the reason follow.
        $duplicateCount = null;
        $skuDuplicateCount = static function () use (&$duplicateCount): int {
            return $duplicateCount ??= SkuIndex::duplicateCount();
        };
        $duplicateSkus = null;
        $skuDuplicates = static function () use (&$duplicateSkus): array {
            return $duplicateSkus ??= SkuIndex::duplicates();
        };

        $this->check('catalog.sku_unique', 'COM_ALFA_SETUP_CHECK_SKU_UNIQUE_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_SKU_UNIQUE')
            ->cta('index.php?option=com_alfa&view=items')
            ->priority(381)
            ->probe(static fn (): string => $skuDuplicateCount() === 0 ? SetupCheck::STATE_PASS : SetupCheck::STATE_WARN)
            ->reasonArguments(
                arguments: static function () use ($skuDuplicateCount, $skuDuplicates): array {
                    $total = $skuDuplicateCount();

                    if ($total === 0) {
                        return [];
                    }

                    $named = $skuDuplicates();
                    $more = $total - \count($named);

                    // "SKU (unit, unit); SKU (unit, unit) and N more" as one list, the units named in every content
                    // language and "and N more" a key: the job keeps it, the card says it for its reader.
                    $skus = [];

                    foreach ($named as $sku => $units) {
                        $skus[] = NotificationText::join(
                            items:     [SkuIndex::shown(sku: (string) $sku) . ' (', NotificationText::join(items: $units, separator: ', '), ')'],
                            separator: '',
                        );
                    }

                    $parts = [NotificationText::items(items: $skus)];

                    if ($more > 0) {
                        $parts[] = NotificationText::key('COM_ALFA_SETUP_CHECK_SKU_UNIQUE_MORE', $more);
                    }

                    return [(string) $total, NotificationText::join(items: $parts, separator: '')];
                },
                unnamed:   'COM_ALFA_SETUP_CHECK_SKU_UNIQUE_UNNAMED',
            );

        // THE SHOP'S SEARCH INDEX, built after the update and after a change of the search settings: until it is, a
        // storefront search reads the products it does not hold yet directly, a bounded number at a time, and says so
        // when more wait. It builds in the background; Tools works it now. Read from its state and two counts on keys.
        $this->check('search.words', 'COM_ALFA_SETUP_CHECK_SEARCH_WORDS_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_SEARCH_WORDS_REASON')
            ->cta('index.php?option=com_alfa&view=tools')
            ->priority(370)
            ->probe(static fn (): string => WordIndex::state()['built_at'] !== null && !WordIndex::settingsChanged()
                ? SetupCheck::STATE_PASS
                : SetupCheck::STATE_WARN)
            ->reasonArguments(
                arguments: static function (): array {
                    $progress = WordIndex::progress();

                    return [(string) $progress['current'], (string) $progress['items'], (string) WordIndex::LIVE_ITEMS];
                },
                unnamed:   'COM_ALFA_SETUP_CHECK_SEARCH_WORDS_UNNAMED',
            );

        $this->check('mail.configured', 'COM_ALFA_SETUP_CHECK_MAIL_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_MAIL_REASON')
            ->cta('index.php?option=com_config')
            ->tour('com_alfa.joomla-basics')
            ->priority(350)
            ->probe(static function (): bool {
                $app = Factory::getApplication();

                return (int) $app->get('mailonline', 1) === 1
                    && trim((string) $app->get('mailfrom', '')) !== '';
            });

        $this->check('media.writable', 'COM_ALFA_SETUP_CHECK_MEDIA_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_MEDIA_REASON')
            ->cta('index.php?option=com_config&view=component&component=com_alfa')
            ->tour('com_alfa.store-options')
            ->priority(300)
            ->probe(static function (): bool {
                $location = trim((string) ComponentHelper::getParams('com_alfa')->get('media_save_location', '/images/commerce'));
                $path = JPATH_ROOT . '/' . ltrim($location, '/');

                // A missing folder is fine when its parent can create it on first upload. The rights read are those of
                // the process that runs the check: the web server's in a request, the console user's under the console
                // (the same account where PHP runs as the site's own user).
                return is_dir($path) ? is_writable($path) : is_writable(\dirname($path));
            });

        $this->check('sef.enabled', 'COM_ALFA_SETUP_CHECK_SEF_LABEL')
            ->tier(SetupCheck::TIER_OPTIONAL)
            ->reason('COM_ALFA_SETUP_CHECK_SEF_REASON')
            ->cta('index.php?option=com_config')
            ->tour('com_alfa.joomla-basics')
            ->priority(200)
            ->probe(static fn (): bool => (int) Factory::getApplication()->get('sef', 0) === 1);

        $this->check('https.enforced', 'COM_ALFA_SETUP_CHECK_HTTPS_LABEL')
            ->tier(SetupCheck::TIER_OPTIONAL)
            ->reason('COM_ALFA_SETUP_CHECK_HTTPS_REASON')
            ->cta('index.php?option=com_config')
            ->tour('com_alfa.joomla-basics')
            ->priority(150)
            // Joomla's configuration only, never the request that runs the check: the checklist's job runs under a
            // storefront page, the REST API or the console too, whose address says nothing of the site's. Force HTTPS
            // for the entire site, or a site address (live_site) on https, which every address Joomla makes then uses.
            ->probe(static function (): bool {
                $app = Factory::getApplication();

                return (int) $app->get('force_ssl', 0) === 2
                    || str_starts_with(strtolower(trim((string) $app->get('live_site', ''))), 'https://');
            });

        return $this->checks;
    }

    /**
     * One core check, owned by core.com_alfa, kept for {@see self::checks()} and handed back for fluent completion.
     *
     * @param string $id Stable check id.
     * @param string $label Language key for the checklist row label.
     *
     * @since  2.2.0
     */
    private function check(string $id, string $label): SetupCheck
    {
        $check = new SetupCheck($id, $label);
        $check->metadata['owner_group'] = self::OWNER_GROUP;
        $check->metadata['owner_name'] = self::OWNER_NAME;
        $this->checks[] = $check;

        return $check;
    }

    /**
     * Whether at least one row matches all equality conditions. A point read on
     * indexed columns: the probe shape every detector prefers.
     *
     * @param string $table Table name (with #__ prefix placeholder).
     * @param array<string, mixed> $where Column => value equality conditions.
     *
     *
     * @since  2.0.0
     */
    private static function exists(string $table, array $where): bool
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName($table));

        // bind() holds the value BY REFERENCE: binding the foreach variable makes
        // every placeholder point at the LAST condition's value (number=978 AND
        // state=1 silently became number=1 AND state=1). Each param gets its own
        // array slot so the references stay distinct.
        $bound = [];
        $index = 0;

        foreach ($where as $column => $value) {
            $param = ':w' . $index;
            $query->where($db->quoteName($column) . ' = ' . $param);

            if (\is_int($value)) {
                $bound[$index] = $value;
                $query->bind($param, $bound[$index], ParameterType::INTEGER);
            } else {
                $bound[$index] = (string) $value;
                $query->bind($param, $bound[$index], ParameterType::STRING);
            }

            $index++;
        }

        $db->setQuery($query, 0, 1);

        return (string) $db->loadResult() !== '';
    }

    /**
     * Whether the merchant added a published checkout field of their own
     * (shown in the delivery or invoice section) beyond the seeded identity rows.
     *
     *
     * @since  2.0.0
     */
    private static function hasMerchantCheckoutFields(): bool
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__alfa_form_fields'))
            ->where($db->quoteName('state') . ' = 1')
            // A row the product ships carries a role (locked or not); a row the
            // merchant authored carries none. Without this the seeded phone and
            // country would answer the question the merchant is being asked.
            ->where($db->quoteName('is_system') . ' = 0')
            ->where($db->quoteName('role') . ' IS NULL')
            ->where('(' . $db->quoteName('billing') . ' >= 1 OR ' . $db->quoteName('shipping') . ' >= 1)');

        $db->setQuery($query, 0, 1);

        return (string) $db->loadResult() !== '';
    }

    /**
     * The published fields required in a section of the customer details (billing, shipping) or at registration while
     * no enabled form-field plugin of Public access renders their type: such a field cannot be filled in by every
     * visitor (a guest is never loaded a plugin of another access), and every form that asks for it refuses the
     * submission. Only a field its group serves counts, by the rule the forms read it with
     * (FieldsHelper::servedByGroup()).
     *
     * @return list<object> Each with field_name and its billing, shipping and registration levels, by field name.
     *
     * @since  2.2.1
     */
    private static function requiredFieldsWithoutPublicPlugin(): array
    {
        $db = self::db();
        $required = FieldsHelper::LEVEL_REQUIRED;
        $folder = 'alfa-form-fields';
        $public = 1;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['f.field_name', 'f.billing', 'f.shipping', 'f.registration']))
            ->from($db->quoteName('#__alfa_form_fields', 'f'))
            ->join(
                'LEFT',
                $db->quoteName('#__extensions', 'e'),
                $db->quoteName('e.element') . ' = ' . $db->quoteName('f.type')
                . ' AND ' . $db->quoteName('e.type') . ' = ' . $db->quote('plugin')
                . ' AND ' . $db->quoteName('e.folder') . ' = :folder'
                . ' AND ' . $db->quoteName('e.enabled') . ' = 1'
                . ' AND ' . $db->quoteName('e.access') . ' = :public',
            )
            ->join('LEFT', $db->quoteName('#__alfa_form_field_groups', 'g'), $db->quoteName('g.id') . ' = ' . $db->quoteName('f.group_id'))
            ->where($db->quoteName('f.state') . ' = 1')
            ->where(FieldsHelper::servedByGroup(db: $db, field: 'f', group: 'g'))
            ->where('(' . $db->quoteName('f.billing') . ' = :billing OR ' . $db->quoteName('f.shipping') . ' = :shipping OR '
                . $db->quoteName('f.registration') . ' = :registration)')
            ->where($db->quoteName('e.extension_id') . ' IS NULL')
            ->order($db->quoteName('f.field_name'))
            ->bind(':folder', $folder, ParameterType::STRING)
            ->bind(':public', $public, ParameterType::INTEGER)
            ->bind(':billing', $required, ParameterType::INTEGER)
            ->bind(':shipping', $required, ParameterType::INTEGER)
            ->bind(':registration', $required, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * The fields as the setup row names them: each field's name with the details it is required in, for example
     * "phone (billing details, shipping details)", as one list of parts, a parameter of the row's reason: the names as
     * they are, the details as keys, so the job keeps it and the card says it in its reader's language.
     *
     * @param list<object> $fields From requiredFieldsWithoutPublicPlugin().
     *
     * @return array A NotificationText parameter.
     *
     * @since  2.2.1
     */
    private static function namedFields(array $fields): array
    {
        $named = [];

        foreach ($fields as $field) {
            $sections = [];

            foreach (['billing' => 'COM_ALFA_SETUP_FORM_SECTION_BILLING', 'shipping' => 'COM_ALFA_SETUP_FORM_SECTION_SHIPPING', 'registration' => 'COM_ALFA_SETUP_FORM_SECTION_REGISTRATION'] as $column => $key) {
                if ((int) $field->{$column} === FieldsHelper::LEVEL_REQUIRED) {
                    $sections[] = NotificationText::key($key);
                }
            }

            $named[] = NotificationText::join(
                items:     [(string) $field->field_name . ' (', NotificationText::join(items: $sections, separator: ', '), ')'],
                separator: '',
            );
        }

        return NotificationText::items(items: $named);
    }

    /**
     * Whether a PUBLISHED method row exists whose `type` names an ENABLED plugin of
     * the given capability group: the correctness join. `state = 1` alone lies: a
     * method whose gateway plugin was disabled still looks configured but cannot
     * process anything (the type contract already fails such methods closed at
     * runtime; the checklist must agree with it).
     *
     * @param string $table `#__alfa_payments` or `#__alfa_shipments`.
     * @param string $folder The plugin group the method's `type` boots into.
     *
     *
     * @since  2.0.0
     */
    private static function methodBackedByPlugin(string $table, string $folder): bool
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName($table, 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__extensions', 'e'),
                $db->quoteName('e.element') . ' = ' . $db->quoteName('m.type')
                . ' AND ' . $db->quoteName('e.type') . ' = ' . $db->quote('plugin')
                . ' AND ' . $db->quoteName('e.folder') . ' = :folder'
                . ' AND ' . $db->quoteName('e.enabled') . ' = 1',
            )
            ->where($db->quoteName('m.state') . ' = 1')
            ->bind(':folder', $folder, ParameterType::STRING);

        $db->setQuery($query, 0, 1);

        return (string) $db->loadResult() !== '';
    }

    /**
     * Whether the storefront's essential pages (shop, cart) are reachable; for a
     * multilingual site, in every published content language (an all-languages `*`
     * item covers each of them).
     *
     *
     * @since  2.0.0
     */
    private static function storefrontReachable(): bool
    {
        $languages = array_keys(SetupHelper::contentLanguages());

        foreach (MenuProvisioningService::REQUIRED as $view) {
            if ($languages === []) {
                if (!MenuProvisioningService::reachable(view: $view)) {
                    return false;
                }

                continue;
            }

            foreach ($languages as $language) {
                if (!MenuProvisioningService::reachable(view: $view, language: $language)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Which page a storefront tour should build, per view.
     *
     * @var array<string, string>
     *
     * @since  2.0.0
     */
    private const MENU_TOURS = [
        'items' => 'com_alfa.menu-shop',
        'cart' => 'com_alfa.menu-cart',
        'userinfo' => 'com_alfa.menu-account',
        'registration' => 'com_alfa.menu-register',
    ];

    /**
     * The tour to offer on a storefront row: the one that BUILDS the first page
     * still missing, because "show me" should start where the work is. A row whose
     * pages all exist keeps the first tour of its group as a launcher, and anything
     * unmapped falls back to the chooser, which explains the types without building.
     *
     * @param string[] $views The row's pages, most important first.
     *
     * @return string A guided-tour uid.
     *
     * @since  2.0.0
     */
    private static function menuTourFor(array $views): string
    {
        $views = array_values($views);

        if ($views === []) {
            return 'com_alfa.storefront-menu';
        }

        $missing = MenuProvisioningService::missingViews($views);

        foreach ($views as $view) {
            if (isset($missing[$view])) {
                return self::MENU_TOURS[$view] ?? 'com_alfa.storefront-menu';
            }
        }

        return self::MENU_TOURS[$views[0]] ?? 'com_alfa.storefront-menu';
    }

    /**
     * The storefront pages that are not required: the customer's own.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    private static function customerViews(): array
    {
        return array_values(array_diff(array_keys(MenuProvisioningService::STOREFRONT), MenuProvisioningService::REQUIRED));
    }

    /**
     * The component database driver.
     *
     *
     * @since  2.0.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
