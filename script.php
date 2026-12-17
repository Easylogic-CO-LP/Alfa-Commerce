<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Language\Text;

/**
 * Installer / uninstaller script for the Alfa Commerce component.
 *
 *
 * Responsibilities:
 *  - Refuse the install before anything is touched when the site runs a Joomla this
 *    build is not tested on (older than 6.2, or 7 and later), a PHP that is too old
 *    or lacks a required extension, or an Alfa Commerce older than the update floor (preflight).
 *  - Install / update bundled libraries, plugins and modules alongside the component.
 *  - Seed sensible default configuration parameters after install/update (postflight).
 *  - Bulk-sync existing Joomla users and usergroups into Alfa tables on install/update.
 *  - Clean up libraries, plugins, modules, guided tours and the language files earlier
 *    versions left when the component is uninstalled, keeping every Alfa table and its data.
 *
 * Sync logic lives entirely in SyncHelper so it is shared with the runtime
 * plugin (PlgSystemAlfasync) and any frontend registration code; there is no
 * duplicated INSERT/SELECT logic anywhere.
 *
 * The steps after the install SQL (the schema marker, the Options, the delivery
 * mapping, the download store, the users, groups and language tables) are the
 * component's own (Service\Setup\InstallSteps), shared with Clear everything,
 * which recreates a fresh installation with them. The installed Options are
 * the Options form's defaults (config.xml), read by Service\Setup\ComponentOptions::defaults():
 *  - Fresh install  -> all of them are written.
 *  - Update         -> only keys absent from the current stored params are added;
 *                     existing admin choices are never touched.
 * This script says what each step did on the installation page.
 *
 * Library bundling:
 *  - Libraries are declared in com_alfa.xml under <libraries>:
 *        <library folder="lib_libphonenumber" libraryname="libphonenumber"/>
 *    where `folder`      = path inside the component zip holding the library's files
 *          `libraryname` = matches <libraryname> in the library's own manifest
 *  - Libraries are installed BEFORE plugins/modules so plugins can `use` their classes.
 *  - Libraries are uninstalled AFTER plugins/modules for reverse dependency safety.
 *  - After any library install/update the PSR-4 namespace cache is flushed so the
 *    library's <namespace> tag is picked up on the very next request.
 *
 * @since  1.0.0
 */
class com_alfaInstallerScript extends InstallerScript
{
    // Class-level configuration

    /** @var string */
    protected $extension = 'Alfa Commerce';

    /**
     * Platform floor, enforced in {@see self::preflight()}.
     *
     * Only what is tested is accepted: the release suites
     * run on Joomla 6.2, so a site on an older Joomla is told to update Joomla first. Below 5.3
     * nothing would work at all: the admin views build their forms with
     * Joomla\CMS\Form\Form::addControlField() (`@since 5.3.0`, libraries/src/Form/Form.php).
     *
     * @var string
     */
    protected $minimumJoomla = '6.2.0';

    /**
     * The first Joomla version this build is not tested on, refused in
     * {@see self::preflight()}. Joomla 7 is accepted by a later release, once it
     * has been tested.
     *
     * @var string
     */
    protected $untestedJoomla = '7.0.0';

    /**
     * PHP floor, enforced in {@see self::preflight()}.
     *
     * The oldest PHP the release suites run on: 8.3, 8.4 and 8.5 are tested, and
     * 8.4 is recommended. The update server states the same floor as php_minimum,
     * but a package uploaded by hand never reads the update server, so the
     * installer checks it as well.
     *
     * @var string
     */
    protected $minimumPhp = '8.3.0';

    /**
     * PHP extensions the component cannot run without, enforced in
     * {@see self::preflight()}: bcmath (exact decimal arithmetic of stock
     * quantities), intl (text normalisation, currency and date formatting),
     * mbstring (multibyte text: search, aliases, names), gd (image thumbnails
     * and upload validation) and openssl (HTTPS calls to payment gateways and
     * the update server).
     *
     * @var string[]
     */
    protected array $requiredExtensions = ['bcmath', 'intl', 'mbstring', 'gd', 'openssl'];

    /**
     * The oldest Alfa Commerce version this build updates: the first release of the line before it.
     *
     * An update runs the update files newer than the schema Joomla recorded for the installed version
     * (InstallerAdapter::parseQueries()) and the steps of {@see self::postflight()}; both start from this line. A
     * site below it is refused in preflight, the last point at which nothing has been touched, and is told to update
     * to {@see self::PREVIOUS_LINE_RELEASE} first.
     *
     * @var string
     */
    public const UPDATE_FLOOR = '2.2.0';

    /**
     * The release a site below {@see self::UPDATE_FLOOR} updates to first: the last release of the line before.
     *
     * @var string
     */
    public const PREVIOUS_LINE_RELEASE = '2.2.1';

    /**
     * The database schema this package's install SQL creates: the newest file in
     * sql/updates/mysql, the version Joomla records for the component at install.
     *
     * The Alfa tables carry it themselves, as schema_version in #__alfa_meta: the
     * install SQL writes it first and {@see self::postflight()} raises it after an
     * update. It stays when the component is uninstalled, together with every
     * other Alfa table, and {@see self::preflight()} reconnects kept tables only
     * when it equals this. A release with a new update file raises it, in the
     * install SQL as well.
     *
     * @var string
     */
    public const SCHEMA_VERSION = '3.0.0';

    /**
     * The schema version the test builds of 3.0.0 wrote before the release was named so. No release carries it, so data
     * kept at it is reconnected only by the build that left it ({@see self::keptDataRefusal()}).
     *
     * @var string
     * @since 3.0.0
     */
    private const TEST_BUILD_SCHEMA = '2.3.0';

    /**
     * Whether this run completes an install that never finished: preflight ran
     * its install SQL on Joomla's update route, and postflight does what an
     * install does ({@see self::postflightType()}).
     *
     * @since 2.0.0
     */
    private bool $completingUnfinishedInstall = false;

    /**
     * The version of this package ({@see self::ownVersion()}), set in preflight. The
     * installer's messages name it; {@see self::UPDATE_FLOOR} is only the
     * oldest version an update may start from.
     *
     * @since 2.0.1
     */
    private string $packageVersion = self::UPDATE_FLOOR;

    /**
     * The Alfa Commerce version installed before this run, read in preflight from the manifest
     * still on disk ({@see self::installedVersion()}); null on a fresh install. The update removes
     * the files of {@see self::OBSOLETE_LANGUAGE_FILES} only when it starts below the release
     * that dropped them.
     *
     * @since 2.1.1
     */
    private ?string $versionBefore = null;

    /**
     * Whether a Clear everything did not finish on this site (it failed, or its process died), read
     * in preflight. Core's schema may then be half made: the update route runs no update file over
     * it, the install route does not judge the kept tables, and postflight leaves the steps that
     * write Alfa data to Clear everything's Run again ({@see self::postflight()}). A paused Clear
     * everything left core's schema whole, and the installer behaves normally.
     *
     * @since 2.1.0
     */
    private bool $resetUnfinished = false;

    /**
     * Columns no code reads: written only as empty or never at all. The installation drops each one a table
     * still has ({@see self::dropLeftoverColumns()}). The orders' invoice_number was never written either: the order
     * number is the order's id (EmailService::orderNumber()). The discounts' tag_list_show and tag_item_show are carried
     * into their positions first ({@see self::discountTagPlaces()}). The page sections' type and field_id: a section is
     * a text with variables, {ashipping} or {afield 3}, and no longer of a type. The item fields' field_name: a field is
     * named by its id everywhere, and the visibility rules that named one by it are given its number first
     * ({@see self::showonRulesByNumber()}). The sets of pricing groups' requested_at, prepared_through and left_out (and
     * idx_requested, a key of requested_at alone): a set's preparation before 3.0.0 wrote them, and nothing reads them
     * since a context is prepared instead; the set's prepared_at stays until the build of the price index has switched
     * ({@see self::migratePriceIndex()}). The document types' requires_original: whether a document names the one it
     * corrects is its type's family's (a credit does, every other type does not), and a stored copy said otherwise.
     *
     * @var array<string, string[]>
     * @since 2.2.1
     */
    private const LEFTOVER_COLUMNS = [
        '#__alfa_orders' => ['id_coupon', 'code_coupon', 'invoice_date', 'invoice_number'],
        '#__alfa_order_items' => ['id_order_invoice'],
        '#__alfa_order_cart_rule' => ['id_order_invoice'],
        '#__alfa_order_shipments' => ['id_order_invoice'],
        '#__alfa_discounts' => ['tag_list_show', 'tag_item_show'],
        '#__alfa_page_sections' => ['type', 'field_id'],
        '#__alfa_item_fields' => ['field_name'],
        '#__alfa_price_group_sets' => ['requested_at', 'prepared_through', 'left_out'],
        '#__alfa_document_types' => ['requires_original'],
        // The New days per category (decision 3 of 11 Dec): a product's own New until and the shop's days cover it.
        '#__alfa_categories' => ['new_days'],
        '#__alfa_items' => ['category_new_days'],
    ];

    /**
     * The discounts' sale tag positions as the install SQL's CREATE has them: empty is no badge there, the default.
     *
     * @var array<string, string>
     * @since 3.0.0
     */
    private const DISCOUNT_TAG_SLOTS = [
        'tag_list_slot' => "varchar(50) NOT NULL DEFAULT '' COMMENT 'ItemListSurface slot of the discount name''s badge on catalogue cards; empty = no badge there'",
        'tag_item_slot' => "varchar(50) NOT NULL DEFAULT '' COMMENT 'ItemSurface slot of the discount name''s badge on the product page; empty = no badge there'",
    ];

    /**
     * The e-mail texts of the per-language status tables (#__alfa_orders_statuses_<language>): no code reads
     * them; a status e-mail is built from its positions and its layout. Dropped from every language's table that
     * still has them.
     *
     * @var string[]
     * @since 2.2.1
     */
    private const LEFTOVER_STATUS_TEXT_COLUMNS = ['email_subject_customer', 'email_body_customer', 'email_subject_admin', 'email_body_admin'];

    /**
     * Tables a release adds: the installation creates each one the site lacks, from this package's install SQL
     * ({@see self::createMissingTables()}). Joomla runs an update file once per schema version it recorded, so a
     * table added to this release's file after a site recorded this schema would never be made there otherwise.
     *
     * @var list<string>
     * @since 3.0.0
     */
    private const NEW_TABLES = [
        '#__alfa_search_words',
        '#__alfa_items_shipments',
        '#__alfa_items_payments',
        '#__alfa_discount_items',
        '#__alfa_discount_excluded_items',
        '#__alfa_discount_excluded_categories',
        '#__alfa_tax_items',
        '#__alfa_labels',
        '#__alfa_item_labels',
        '#__alfa_label_categories',
        '#__alfa_label_excluded_categories',
        '#__alfa_item_sections',
        '#__alfa_page_sections',
        '#__alfa_page_section_categories',
        '#__alfa_page_section_excluded_categories',
        '#__alfa_places_tree',
        '#__alfa_stock_alerts',
    ];

    /**
     * Columns a release adds to a table an earlier one created: table => column => its definition, exactly as
     * the install SQL's CREATE has it, and the column it follows. The installation adds each one a table lacks
     * ({@see self::addMissingColumns()}); the install SQL creates them for a new shop.
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     * @since 2.2.1
     */
    private const NEW_COLUMNS = [
        '#__alfa_cart_item_fields' => [
            'value_text' => ["longtext DEFAULT NULL COMMENT 'What the field''s plugin says was typed or composed, {lang:text} map; NULL = a plain selection, or it said nothing'", 'payload'],
        ],
        '#__alfa_customer_credit_accounts' => [
            'customer_name' => ["varchar(400) NOT NULL DEFAULT '' COMMENT 'The holder''s name when the holder''s account was deleted, as an order keeps its customer; empty while the account exists'", 'modified'],
            'customer_email' => ["varchar(254) NOT NULL DEFAULT '' COMMENT 'The holder''s e-mail address when the holder''s account was deleted; empty while the account exists'", 'customer_name'],
            'holder_deleted' => ["datetime DEFAULT NULL COMMENT 'When the holder''s Joomla account was deleted (UTC); NULL while it exists. The account and its entries stay for the books'", 'customer_email'],
        ],
        '#__alfa_form_field_groups' => [
            'checked_out_time' => ["datetime DEFAULT NULL COMMENT 'When the user in checked_out opened the record in its form; NULL while nobody holds it'", 'checked_out'],
        ],
        '#__alfa_form_fields' => [
            'checked_out_time' => ["datetime DEFAULT NULL COMMENT 'When the user in checked_out opened the record in its form; NULL while nobody holds it'", 'checked_out'],
        ],
        '#__alfa_items_links' => [
            'linked_combination_id' => ["int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination of the linked product its card opens on; 0 for none'", 'link_type'],
        ],
        '#__alfa_places' => [
            'subdivision_code' => ["varchar(6) DEFAULT NULL COMMENT 'The ISO 3166-2 code of a place below a country (GR-I, ES-CN); NULL for a country (its codes are code2 and code3) and for a place without one'", 'code3'],
            'source_key' => ["varchar(40) DEFAULT NULL COMMENT 'The place''s key in the countries and regions list (GR, GR-I), never changed; NULL for a place the shop made'", 'modified_by'],
            'source_retired' => ["date DEFAULT NULL COMMENT 'The day the shop learned the list no longer has the place; NULL while the list has it'", 'source_key'],
            'source_record' => ["mediumtext DEFAULT NULL COMMENT 'JSON: what the list last gave the place (its English and Greek names, its codes, the name written in each content language), so a name or a code the shop changed is never written over'", 'source_retired'],
        ],
        '#__alfa_items' => [
            'opening_combination_id' => ["int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination the product''s listing card opens on (the card''s own rule over its published combinations and their stock verdicts); 0 = none. Kept by the inventory commands, the price index writer and the stock settings'", 'projection_dirty_at'],
            'price_combination_id' => ["int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination whose price the listing card shows: the opening combination when it is priced apart (price rows of its own, its own discount rules switch, or a discount rule naming it), else 0 (the product''s own price). Kept with opening_combination_id; the listing reads its price index row by it'", 'opening_combination_id'],
            'commerce_changed_at' => ["datetime(6) NULL DEFAULT NULL COMMENT 'UTC: when the product stock, prices, a price period that began, or the product itself last changed; the REST API filter[changed_since]'", 'modified'],
            'discount_rules' => ["tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = the discount rules apply; 0 = excluded from every discount rule, whatever the rules say'", 'is_virtual'],
            'created' => ["datetime DEFAULT NULL COMMENT 'UTC: when the product was made; NULL on a product made before the date was kept, which is then never new'", 'created_by'],
            'label_settings' => ["text DEFAULT NULL COMMENT 'JSON: the product''s own labels (own: a list, each with its name by language, colours, class, where it shows, its corner and its period) and the corner of the automatic New label on it (new: corner); NULL = no own label and the New label in its own corner'", 'discount_rules'],
            'new_label' => ["tinyint(1) DEFAULT NULL COMMENT 'The automatic New label on this product: NULL = as the shop (while the product is new: until new_until, else for the shop''s days, Options), 1 = always, 0 = never'", 'label_settings'],
            'new_until' => ["datetime DEFAULT NULL COMMENT 'UTC: the product counts as new until this moment, whatever the shop''s days, while its New label is as the shop; NULL = for the shop''s days (Options)'", 'new_label'],
            'search_build' => ["int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The build of the shop''s search index (#__alfa_search_words) this product''s search words were written in; 0 = none written yet, or the product changed and its words are owed'", 'price_combination_id'],
            'featured' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Products list): shown where a menu item or a module asks for featured products only, and first under the Featured first order; 0 = not featured'", 'state'],
        ],
        '#__alfa_categories' => [
            'featured' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Categories list): shown where a module tab asks for featured categories only; 0 = not featured'", 'state'],
        ],
        '#__alfa_manufacturers' => [
            'featured' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Manufacturers list): shown where a module tab asks for featured manufacturers only; 0 = not featured'", 'state'],
        ],
        '#__alfa_item_labels' => [
            'list_slot' => ["varchar(50) DEFAULT NULL COMMENT 'The place of the catalogue card this product shows the label at: image, title, buy-form or specifications; NULL = the label''s own place'", 'corner'],
            'item_slot' => ["varchar(50) DEFAULT NULL COMMENT 'The place of the product page this product shows the label at: image, title, buy-form, short-description, full-description, near-add-to-cart or specifications; NULL = the label''s own place'", 'list_slot'],
            'hidden' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the product does not show the label its categories would show it; 0 = the product is given the label one by one'", 'item_slot'],
        ],
        '#__alfa_labels' => [
            'with_subcategories' => ["tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only'", 'filterable'],
        ],
        '#__alfa_item_combinations' => [
            'discount_rules' => ["tinyint(1) DEFAULT NULL COMMENT 'NULL = as the product; 1 = the discount rules apply; 0 = excluded from every discount rule'", 'min_qty'],
        ],
        '#__alfa_discount_items' => [
            'combination_id' => ["int(11) UNSIGNED DEFAULT NULL COMMENT 'The product''s combination the rule names; NULL for the whole product'", 'item_id'],
        ],
        '#__alfa_discount_excluded_items' => [
            'combination_id' => ["int(11) UNSIGNED DEFAULT NULL COMMENT 'The product''s combination the rule leaves out; NULL for the whole product'", 'item_id'],
        ],
        '#__alfa_discounts' => [
            'new_products' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 = reaches new products; 1 = leaves out products new within the shop''s days (Options > General > Products); 2 = leaves out products new within new_days'", 'apply_before_tax'],
            'new_days' => ["int(11) NOT NULL DEFAULT 0 COMMENT 'The rule''s own days a product counts as new for, when new_products is 2; else 0'", 'new_products'],
            'filterable' => ["tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = the shop''s filters offer the rule (the Discount section of a filters panel, the listing''s bar); 0 = not offered there, though a menu item''s preset or the REST API''s filter[discount] may still name it'", 'new_days'],
            'tag_corner' => ["varchar(12) NOT NULL DEFAULT 'top-left' COMMENT 'The corner of the image the badge sits in when its position is the image: top-left, top-right, bottom-left or bottom-right'", 'tag_class'],
        ],
        '#__alfa_item_field_values' => [
            'code' => ["varchar(64) DEFAULT NULL COMMENT 'The value''s machine key, unique in its field (a to z, 0 to 9, - and _); NULL = none'", 'item_field_id'],
        ],
        '#__alfa_item_fields' => [
            'placement' => ["varchar(32) NOT NULL DEFAULT 'specifications' COMMENT 'Where the product page shows an informational field (FieldPlacement): title, price, short-description, full-description, near-add-to-cart, specifications (the buy box), specifications-section, manual (a template override prints it). Not read for a field the customer chooses, which is in the buy box while the shop sells online and in the Specifications section in catalogue-only mode'", 'show_on_listing'],
        ],
        '#__alfa_orders' => [
            'customer_name_rest' => ["varchar(400) GENERATED ALWAYS AS (TRIM(SUBSTRING(TRIM(`customer_name`), LOCATE(' ', TRIM(`customer_name`)) + 1))) STORED COMMENT 'The customer''s name from its second word on, kept by the database: the orders list finds an order by the beginning of a later word of the name too (a surname written second)'", 'created_by'],
            'external_source' => ["varchar(32) DEFAULT NULL COMMENT 'The other system the order came from: lower-case letters, digits, _ and -; NULL = none. Written with external_reference, once'", 'source'],
            'external_reference' => ["varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'The order id in the system external_source names, compared exactly; NULL = none. Unique with external_source'", 'external_source'],
        ],
        '#__alfa_media' => [
            'source_url' => ["varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'The address the image was fetched from, as the REST API client gave it; NULL for an image uploaded or picked'", 'thumbnail_origin'],
            'source_url_hash' => ["char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'sha256 of source_url: the same address is not fetched twice for one record'", 'source_url'],
        ],
        '#__alfa_order_cart_rule' => [
            'line_shares' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the rule''s money is held as its shares of the order lines (#__alfa_order_item_cart_rule) and this row is their sum; 0 = a shipping rule, or an order placed before shares were kept'", 'free_shipping'],
        ],
        '#__alfa_orders_statuses' => [
            'customer_can_cancel' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT 'When 1, a customer may cancel their own order in this status from their account; the order moves to the status that holds is_customer_cancel. Never inferred from the name or the role flags.'", 'is_completed'],
            'is_customer_cancel' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Singleton: the status an order moves to when its customer cancels it from their account (CustomerCancel::target()). At most one row holds it, and only a row of the cancelled family; OrderstatusModel enforces both. No row holds it: customers cannot cancel their orders.'", 'is_completed'],
        ],
        '#__alfa_order_items' => [
            'stated_unit_tax_excl' => ["decimal(24,8) DEFAULT NULL COMMENT 'The stored price (a price row''s own value or a sale''s own price) the line''s final net unit is, frozen at placement: the unit prints as it by the stored-price rule. NULL when that unit was computed, on a line whose quantity or money changed since, and on a line placed before this column'", 'payable_unit'],
            'stated_unit_tax_incl' => ["decimal(24,8) DEFAULT NULL COMMENT 'The stored price the line''s final gross unit is, frozen at placement; NULL as stated_unit_tax_excl'", 'stated_unit_tax_excl'],
            'exact_base_unit_tax_incl' => ["decimal(24,8) DEFAULT NULL COMMENT 'The undiscounted gross of one piece, exact to 8 decimals, that base_total_tax_incl is rounded from: what the saving percent is measured against. NULL on a line without whole-line money; a line written before this column holds base_total_tax_incl over its quantity'", 'stated_unit_tax_incl'],
            'exact_reference_unit_tax_incl' => ["decimal(24,8) DEFAULT NULL COMMENT 'The gross of one piece the ordinary pricing charges, exact to 8 decimals: what a manual discount is taken off and cleared back to on a line without a custom price. NULL and filled as exact_base_unit_tax_incl, from reference_total_tax_incl'", 'exact_base_unit_tax_incl'],
            'exact_final_unit_tax_incl' => ["decimal(24,8) DEFAULT NULL COMMENT 'The gross charged for one piece after every discount, exact to 8 decimals (a custom price of 0.125 is 0.125, where 3 pieces are charged 0.38): what the saving percent measures. NULL and filled as exact_base_unit_tax_incl, from total_price_tax_incl'", 'exact_reference_unit_tax_incl'],
        ],
        '#__alfa_document_items' => [
            'stated_unit_tax_excl' => ["decimal(24,8) DEFAULT NULL COMMENT 'FROZEN AT ISSUE: the stored price the line''s net unit prints as, from the order line when the document carries the whole of it (on a credit, from the corrected line when it credits the whole of that). NULL on a partial line, on every line without money and on every document issued before this column: the unit prints by the line rule'", 'custom_unit_price_tax_incl'],
            'stated_unit_tax_incl' => ["decimal(24,8) DEFAULT NULL COMMENT 'FROZEN AT ISSUE: the stored price the line''s gross unit prints as; NULL as stated_unit_tax_excl'", 'stated_unit_tax_excl'],
        ],
        '#__alfa_payments' => [
            'fee_amount' => ["decimal(24,8) NOT NULL DEFAULT 0.00000000 COMMENT 'Fixed fee in the order currency; 0 = none'", 'show_on_product'],
            'fee_percent' => ["decimal(10,4) NOT NULL DEFAULT 0.0000 COMMENT 'Fee as a percentage of the order total before the fee; 0 = none'", 'fee_amount'],
            'fee_entry_mode' => ["enum('tax_included','tax_excluded') NOT NULL DEFAULT 'tax_included' COMMENT 'What the fee figures mean: tax_included (the customer pays them, the tax is inside, and the percentage is of the gross total) or tax_excluded (the tax is added on top, and the percentage is of the net total)'", 'fee_percent'],
        ],
        '#__alfa_tasks' => [
            'owner' => ["varchar(100) NOT NULL DEFAULT '' COMMENT 'Whose work it is: com_alfa, or the plugin that declared it as group.element; never empty once written'", 'finished_at'],
            'result' => ["mediumtext DEFAULT NULL COMMENT 'JSON written with the done settle of an extension task or job, at most 16 KiB; NULL otherwise'", 'owner'],
            'cancel_requested' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT 'job: cancelled while running; the row stays running until its step has ended, then cancelled'", 'result'],
            'rank' => ["tinyint UNSIGNED GENERATED ALWAYS AS (CASE `state` WHEN 'running' THEN 0 WHEN 'pending' THEN 1 WHEN 'failed' THEN 2 WHEN 'held' THEN 2 ELSE 3 END) STORED COMMENT 'The Background screen''s order: running, waiting, needs attention, finished; indexed with id'", 'cancel_requested'],
            'background' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT 'single: 1 = the request that wrote it left it to the background instead of running it (an order''s e-mails at its placement): due for the runner at once, not after the grace'", 'cancel_requested'],
        ],
        '#__alfa_outbound_consumers' => [
            'batch_size' => ["smallint(5) UNSIGNED NOT NULL DEFAULT 100 COMMENT 'The most changes one batch carries, 1 to 100: set on the webhook''s screen, halved by a webhook''s 413 answer'", 'topics'],
            'last_duration_ms' => ["int(11) UNSIGNED NULL DEFAULT NULL COMMENT 'Milliseconds the last attempt or test took; NULL before the first, or when nothing was sent'", 'last_result'],
            'previous_secret' => ["varchar(255) NOT NULL DEFAULT '' COMMENT 'kind webhook: the secret it replaced, sealed, while it still signs alongside it; empty when none'", 'secret'],
            'previous_until' => ["datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the replaced secret stops signing: the rotation''s overlap; NULL when none'", 'previous_secret'],
            'fault_status' => ["smallint(5) UNSIGNED NULL DEFAULT NULL COMMENT 'kind webhook: the 3xx its address answered; nothing is sent until staff save it or a test is taken; NULL when none'", 'last_duration_ms'],
            'fault_location' => ["varchar(2048) NOT NULL DEFAULT '' COMMENT 'The Location that 3xx named, shown to staff and never followed'", 'fault_status'],
        ],
        '#__alfa_outbound_deliveries' => [
            'rank' => ["tinyint UNSIGNED GENERATED ALWAYS AS (CASE `state` WHEN 'pending' THEN 0 WHEN 'dead' THEN 1 ELSE 2 END) STORED COMMENT 'The Background screen''s order: waiting (running while its job runs), given up, finished; indexed with id'", 'dead_at'],
            'last_attempt_at' => ["datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the change was last handed to its consumer; NULL before the first'", 'last_error'],
            'last_duration_ms' => ["int(11) UNSIGNED NULL DEFAULT NULL COMMENT 'Milliseconds that hand-over took: the request of its whole batch'", 'last_attempt_at'],
            'sent_json' => ["text NULL DEFAULT NULL COMMENT 'The change as it was told on that hand-over, JSON: what staff read as sent'", 'last_duration_ms'],
        ],
        '#__alfa_order_payments' => [
            'id_dispute' => ["int(11) DEFAULT NULL COMMENT 'Chargeback or reversal: the dispute that booked this row; written once, by the ledger'", 'id_reversed_payment'],
        ],
        '#__alfa_page_sections' => [
            'placement' => ["varchar(32) NOT NULL DEFAULT 'sections' COMMENT 'Where the product page shows the section (PageSectionPlacement): sections (with the sections under the product, as the menu item presents them), or title, price, short-description, full-description, near-add-to-cart or specifications (the buy box), where it is a small block of its title and its content, or manual (nowhere by itself: where a product''s text writes its code, {asection 164}, or a template override prints it)'", 'section_key'],
            'publish_up' => ["datetime DEFAULT NULL COMMENT 'UTC: the section is shown from this moment; NULL = no start'", 'state'],
            'publish_down' => ["datetime DEFAULT NULL COMMENT 'UTC: the section is shown until this moment and not after it; NULL = no end'", 'publish_up'],
            'access' => ["int(11) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'The Joomla viewing access level (#__viewlevels) a visitor needs to be shown the section; 1 = Public'", 'publish_down'],
            'with_subcategories' => ["tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only'", 'access'],
        ],
        '#__alfa_item_sections' => [
            'page_section_id' => ["int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The page section (#__alfa_page_sections) this one replaces on the product page, in its place; 0 for a section of its own'", 'item_id'],
            'ordering' => ["int(11) NOT NULL DEFAULT 0 COMMENT 'Its row on the product''s Sections tab: the product''s sections of their own follow the page sections in this order'", 'page_section_id'],
            'hidden' => ["tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the page section this row replaces is not shown on the product''s page; 0 = it is, with the row''s title and body where they are written, else the page section''s own'", 'ordering'],
            'placement' => ["varchar(32) NOT NULL DEFAULT 'sections' COMMENT 'Where the product page shows a section of its own (PageSectionPlacement): sections (with the sections under the product, after the page sections there), or title, price, short-description, full-description, near-add-to-cart or specifications (the buy box), as a small block after the page sections placed there, or manual (nowhere by itself: where a product''s text writes its code, {asection own-5}); a row that replaces a page section is shown in that section''s place and keeps sections'", 'hidden'],
        ],
        '#__alfa_shipments' => [
            'shipping_tax_mode' => ["enum('fixed','proportional','highest') NOT NULL DEFAULT 'proportional' COMMENT 'How the method''s charge is taxed: fixed (its own tax rules, #__alfa_shipment_taxes), proportional (split by the value of the order''s shipped goods at each tax rate, each part taxed at its rate) or highest (the highest rate of those goods). Set on each method; there is no shop default. A parcel freezes how its charge was taxed'", 'price_entry_mode'],
        ],
        '#__alfa_order_shipments' => [
            'shipping_tax_mode' => ["varchar(16) NOT NULL DEFAULT 'fixed' COMMENT 'How the charge''s tax was decided, frozen with it: fixed (one chain: the method''s own tax rules, or the one rate a carrier stated), proportional (the value of the order''s shipped goods at each tax rate) or highest (the highest rate of those goods). A later change of the method''s setting changes no parcel'", 'shipping_tax_chain'],
            'shipping_tax_parts' => ["text NOT NULL DEFAULT ('[]') COMMENT 'The charge at each rate when it is split over several (proportional, goods at more than one rate), frozen with it: a JSON list, each entry {\"rate\":\"6\",\"name\":\"VAT 6%\",\"items_net\":\"10.00\",\"net\":\"0.83\",\"tax\":\"0.05\"}, items_net the goods'' net the charge was split by. The nets add up to shipping_cost_tax_excl and the taxes to its tax; shipping_tax_chain is then []. A change of the charge is split again by items_net. [] = the charge is at one rate (shipping_tax_chain) or untaxed'", 'shipping_tax_mode'],
        ],
    ];

    /**
     * Columns a release makes longer: table => column => its definition, exactly as the install SQL's CREATE has it.
     * The installation widens each one a table holds shorter than its definition says ({@see self::widenColumns()});
     * the install SQL creates them so for a new shop.
     *
     * @var array<string, array<string, string>>
     * @since 3.0.0
     */
    private const WIDER_COLUMNS = [
        '#__alfa_media' => [
            'path' => "varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'The image: its file from the site''s root (images/commerce/photo.jpg), or for type url the outside address whole'",
            'thumbnail' => "varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'The thumbnail file from the site''s root; empty or NULL for none'",
        ],
    ];

    /**
     * The address of a back-in-stock request, exactly as the install SQL's CREATE has it: compared letter by letter, as
     * an address that differs by an accent alone is another person's. A table an earlier build of this version made
     * compared it as the database compares names; the installation gives it this definition
     * ({@see self::exactAlertAddresses()}).
     *
     * @since 3.0.0
     */
    private const EXACT_ALERT_ADDRESS = "varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'The address to tell, in lower case, compared letter by letter: an accent makes it another person''s'";

    /**
     * Columns a release gives a default: table => column => its definition, exactly as the install SQL's CREATE has it.
     * Without one, a save that leaves the column out (a REST POST with no colours, a payment method saved from code)
     * failed with the database's error. The installation gives each one a table holds with no default its definition
     * ({@see self::giveColumnDefaults()}); the install SQL creates them so for a new shop. The defaults are the forms'.
     *
     * @var array<string, array<string, string>>
     * @since 3.0.0
     */
    private const DEFAULTED_COLUMNS = [
        '#__alfa_payments' => [
            'color' => "varchar(50) NOT NULL DEFAULT 'rgba(0, 0, 0, 1)' COMMENT 'Text colour of its badge in the lists (CSS colour), as the form starts it'",
            'bg_color' => "varchar(50) NOT NULL DEFAULT 'rgba(214, 214, 214, 1)' COMMENT 'Background colour of its badge in the lists (CSS colour), as the form starts it'",
            'show_on_product' => "tinyint(4) NOT NULL DEFAULT 1 COMMENT '1 = the product page lists it; 0 = not'",
        ],
        '#__alfa_shipments' => [
            'color' => "varchar(50) NOT NULL DEFAULT 'rgba(0, 0, 0, 1)' COMMENT 'Text colour of its badge in the lists (CSS colour), as the form starts it'",
            'bg_color' => "varchar(50) NOT NULL DEFAULT 'rgba(214, 214, 214, 1)' COMMENT 'Background colour of its badge in the lists (CSS colour), as the form starts it'",
            'params' => "longtext NOT NULL DEFAULT ('{}')",
            'show_on_product' => "tinyint(4) NOT NULL DEFAULT 1 COMMENT '1 = the product page lists it; 0 = not'",
        ],
        '#__alfa_orders_statuses' => [
            'color' => "varchar(50) NOT NULL DEFAULT 'rgba(0, 0, 0, 1)' COMMENT 'Text colour of its badge in the lists (CSS colour), as the form starts it'",
            'bg_color' => "varchar(50) NOT NULL DEFAULT 'rgba(214, 214, 214, 1)' COMMENT 'Background colour of its badge in the lists (CSS colour), as the form starts it'",
        ],
    ];

    /**
     * A variant's weight, width, height and depth: column => its definition, exactly as the install SQL's CREATE of
     * #__alfa_item_combinations has it since 2.0.0. NULL is "as the product". A shop made before 2.0.0 holds them with a
     * default of 0; the installation gives them this definition ({@see self::inheritVariantSizes()}).
     *
     * @var array<string, string>
     * @since 3.0.0
     */
    private const VARIANT_SIZES = [
        'weight' => "decimal(24,8) DEFAULT NULL COMMENT 'NULL = inherit item'",
        'width' => 'decimal(24,8) DEFAULT NULL',
        'height' => 'decimal(24,8) DEFAULT NULL',
        'depth' => 'decimal(24,8) DEFAULT NULL',
    ];

    /**
     * Keys over the columns of {@see self::NEW_COLUMNS}: table => key name => its definition, exactly as the install
     * SQL's CREATE has it. The installation adds each one a table lacks ({@see self::addMissingKeys()}).
     *
     * @var array<string, array<string, string>>
     * @since 3.0.0
     */
    private const NEW_KEYS = [
        '#__alfa_cart' => [
            'idx_user_info_delivery' => 'KEY `idx_user_info_delivery` (`id_user_info_delivery`)',
            'idx_user_info_invoice' => 'KEY `idx_user_info_invoice` (`id_user_info_invoice`)',
        ],
        '#__alfa_items' => [
            'idx_search_build' => 'KEY `idx_search_build` (`search_build`)',
            'idx_featured_state' => 'KEY `idx_featured_state` (`featured`, `state`)',
        ],
        '#__alfa_categories' => [
            'idx_featured_state' => 'KEY `idx_featured_state` (`featured`, `state`)',
        ],
        '#__alfa_manufacturers' => [
            'idx_featured_state' => 'KEY `idx_featured_state` (`featured`, `state`)',
        ],
        '#__alfa_orders' => [
            'idx_customer_name' => 'KEY `idx_customer_name` (`customer_name`(100))',
            'idx_customer_name_rest' => 'KEY `idx_customer_name_rest` (`customer_name_rest`(100))',
        ],
        '#__alfa_documents' => [
            'idx_number' => 'KEY `idx_number` (`number`)',
            'idx_number_formatted' => 'KEY `idx_number_formatted` (`number_formatted`)',
            'idx_buyer_vat' => 'KEY `idx_buyer_vat` (`buyer_vat_number`)',
            'idx_buyer_name' => 'KEY `idx_buyer_name` (`buyer_name`(100))',
        ],
        '#__alfa_item_field_values' => [
            'uq_field_code' => 'UNIQUE KEY `uq_field_code` (`item_field_id`, `code`)',
        ],
        '#__alfa_discount_items' => [
            'uq_rule_unit' => 'UNIQUE KEY `uq_rule_unit` (`discount_id`, `item_id`, `combination_id`)',
            'idx_combination_id' => 'KEY `idx_combination_id` (`combination_id`)',
        ],
        '#__alfa_discount_excluded_items' => [
            'uq_rule_unit' => 'UNIQUE KEY `uq_rule_unit` (`discount_id`, `item_id`, `combination_id`)',
            'idx_combination_id' => 'KEY `idx_combination_id` (`combination_id`)',
        ],
        '#__alfa_tasks' => [
            'idx_rank_id' => 'KEY `idx_rank_id` (`rank`, `id`)',
        ],
        '#__alfa_outbound_deliveries' => [
            'idx_rank_id' => 'KEY `idx_rank_id` (`rank`, `id`)',
        ],
        '#__alfa_item_sections' => [
            'idx_item_ordering' => 'KEY `idx_item_ordering` (`item_id`, `ordering`)',
            'idx_page_section_id' => 'KEY `idx_page_section_id` (`page_section_id`)',
        ],
        '#__alfa_places' => [
            'uq_source_key' => 'UNIQUE KEY `uq_source_key` (`source_key`)',
            'idx_parent_state' => 'KEY `idx_parent_state` (`parent_id`, `state`)',
        ],
    ];

    /**
     * The tables this release's update file drops (sql/updates/mysql, DROP TABLE IF EXISTS): Alfa tables an earlier
     * release created that nothing reads or writes any more. The install SQL no longer creates them; the package's
     * checks allow exactly these drops.
     *
     * @var string[]
     * @since 3.0.0
     */
    public const REMOVED_TABLES = ['#__alfa_inventory_transfers'];

    /**
     * The plugins earlier builds of this line installed that the release no longer ships, as group => elements: the
     * shop's variables in texts are Alfa Commerce's own now, drawn through its layouts by its system plugin, and Alfa
     * Commerce puts no button of its own on the editors. An update uninstalls each one the site has
     * ({@see self::uninstallRemovedPlugins()}).
     *
     * @var array<string, list<string>>
     * @since 3.0.0
     */
    private const REMOVED_PLUGINS = [
        'content' => ['alfafields', 'alfaitems'],
        'editors-xtd' => ['alfafields', 'alfaitems'],
    ];

    /**
     * The notifications no code of this version raises or clears any more, by key: an update deletes them once, so
     * none stays open with nothing to close it: alfa.collation named Alfa tables left in another collation, and
     * setup.shipping_options_move said the shipping Options were not moved onto the shipping methods.
     *
     * @var string[]
     * @since 3.0.0
     */
    public const RETIRED_NOTICES = ['alfa.collation', 'setup.shipping_options_move'];

    /**
     * The cache groups an update cleans once: Joomla's page cache, where the version before could store a guest's
     * completed order under the arrival address and serve it to the next guest, and every group the component writes
     * (the dashboard's cards, the setup checks, the storefront's category tree, the integrity verdict and the
     * throttles of the notices, the tasks and the stock effects), whose entries the version before computed, and the
     * group of the bundled catalog module (mod_alfa_catalog: its best sellers rankings and its listings), the group of
     * the filters module (its facet counts, and the copies Joomla kept of it while its manifest declared a cache
     * setting), and the group of the search module, whose cached copy could hold the search term of the visitor it was
     * drawn for. A group added
     * to the component or to a bundled mod_alfa_ module is added here; the release tests compare this list with the
     * source.
     *
     * @var string[]
     * @since 2.2.0
     */
    public const UPDATE_CACHE_GROUPS = [
        'page',
        'com_alfa.cards',
        'com_alfa.setup',
        'com_alfa.categories',
        'com_alfa.integrity',
        'com_alfa.notices',
        'com_alfa.notifications',
        'com_alfa.stockeffects',
        'com_alfa.tasks',
        'mod_alfa_catalog',
        'mod_alfa_filters',
        'mod_alfa_search',
    ];

    /**
     * The settings that go, by the place they are stored in: the component's Options (its row in #__extensions), its
     * product and product list menu items (#__menu), and the modules of the package (#__modules). An update drops a key
     * of a place's list from every row of that place where the release no longer declares it (config.xml, the view's
     * default.xml, the module's manifest), so a key still declared stays and a stored value never outlives its field
     * ({@see self::retireSettings()}). A setting that moves elsewhere is moved by its own step before this one.
     * - Options: the methods on the product page (item_methods: each method's own switch shows it, decision 1), the time
     *   allowed for an image fetch and the largest image fetched (media_fetch_timeout, media_fetch_max_size: the fetch's
     *   own 15 seconds and Joomla's Media limit, decisions 2 and 8).
     * - Menus: the methods on the product page, on the product and the product list menu items (decision 1).
     * - Modules: the settings Joomla reads from a module's own parameters to cache what it draws, "cache", "cache_time"
     *   and "cachemode" where it draws the module (Document\Renderer\Html\ModuleRenderer), "owncache" and
     *   "cache_time" where a module caches through ModuleHelper::moduleCache(), which Joomla reads whatever the
     *   module's form shows; the filters module's options per group (group_lengths: a number on each row of the
     *   sections composer, decision 7).
     *
     * @var array{options: string[], menus: string[], modules: string[]}
     * @since 3.0.0
     */
    private const RETIRED_SETTINGS = [
        'options' => ['item_methods', 'media_fetch_timeout', 'media_fetch_max_size'],
        'menus'   => ['item_methods'],
        'modules' => ['cache', 'cache_time', 'cachemode', 'owncache', 'group_lengths'],
    ];

    /**
     * The component's views whose menu items keep settings of {@see self::RETIRED_SETTINGS}' menus: the product and the
     * product list.
     *
     * @var string[]
     * @since 3.0.0
     */
    private const RETIRED_SETTINGS_VIEWS = ['item', 'items'];

    /**
     * Module settings that were a Yes or No switch and are now Use Global (''), Show ('1') or Hide ('0'), by module.
     * A switch was stored as Joomla's boolean filter writes it, true or false; the update stores a Yes or No a module
     * holds as its own Show or Hide, so a site keeps its choice, and a module that holds none follows the Options. The
     * filters module's Discount rules (show_discount), decision 6 of 11 Dec ({@see self::switchesToChoices()}).
     *
     * @var array<string, string[]>
     * @since 3.0.0
     */
    private const SWITCHES_NOW_CHOICES = ['mod_alfa_filters' => ['show_discount']];

    /**
     * Colour settings of the bundled modules whose manifest stored a fixed default until 3.0.0, by module, then
     * setting, then that old default. Joomla wrote the default into every module saved since, so an emptied box came
     * back as the default and a stored one cannot be told from a choice. From 3.0.0 these store nothing by default and
     * an empty one takes the storefront's colour for its role: the filters' checkbox, its border, the results button,
     * its colour under the pointer and its text, the button that opens the panel, the subcategory toggle and its
     * colour under the pointer, and the price slider's range. The Checkbox Disabled Color's old default was never read
     * by the stylesheet, so no one ever saw it. The update from the line before empties each old default where it is
     * stored; any other value is the shop's own choice and stays ({@see self::dropOldDefaults()}).
     *
     * @var array<string, array<string, string>>
     * @since 3.0.0
     */
    public const OLD_DEFAULTS = ['mod_alfa_filters' => [
        'checkbox_color' => '#007bff',
        'checkbox_color_before' => '#0056b3',
        'checkbox_color_disabled' => '#cccccc',
        'submit_color' => '#007bff',
        'submit_color_hover' => '#0056b3',
        'submit_color_text' => '#ffffff',
        'filter_btn_color' => '#0056b3',
        'subcategory_toggle_color' => '#0056b3',
        'subcategory_hover_toggle_color' => '#0056b3',
        'slider_color' => '#1a1a1a',
    ]];

    // Installer lifecycle hooks

    /**
     * Pre-flight: the last point at which nothing has been touched.
     *
     * InstallerAdapter::install() calls triggerManifestScript('preflight') at
     * line 714 and only afterwards createExtensionRoot() (730), copyBaseFiles()
     * (740), storeExtension() (758) and parseQueries() (767); on the
     * discover_install route preflight (386) likewise precedes storeExtension
     * (401) and parseQueries (410). triggerManifestScript turns a `false` return
     * into a RuntimeException, which install() catches and hands to
     * Installer::abort(). So a refusal here happens before a single file is
     * copied and before a single query runs: the existing installation is left
     * exactly as it was found.
     *
     * Joomla asks preflight before an uninstall as well (InstallerAdapter::uninstall()),
     * and a false there stops the removal. Removing the component is never refused:
     * a site that has since moved to a Joomla, a PHP or an extension set this build
     * does not accept must still be able to remove it.
     *
     * The state of Clear everything refuses nothing: running, paused or unfinished, Alfa Commerce
     * may be installed, updated or uninstalled (an install over an unfinished run leaves its data
     * steps and update files to Run again, below). The uninstall route returns at once. On the
     * other routes, six refusals, in order of how early they can be known:
     *
     *  1. The platform floor ({@see self::$minimumJoomla}).
     *  2. A Joomla this build is not tested on yet ({@see self::$untestedJoomla}).
     *  3. The PHP floor ({@see self::$minimumPhp}).
     *  4. A required PHP extension this PHP lacks ({@see self::$requiredExtensions}),
     *     every missing one named.
     *  5. An Alfa Commerce older than {@see self::UPDATE_FLOOR} already
     *     installed, which updates to {@see self::PREVIOUS_LINE_RELEASE} first. The
     *     version is read from the manifest still on disk; ComponentAdapter::setupUpdates()
     *     reads the same file for its own oldFiles bookkeeping, and copyBaseFiles() has
     *     not run yet, so what is on disk is the OLD manifest, whatever route Joomla
     *     took to get here. The check therefore runs whenever a manifest is found
     *     at all: a genuinely clean install finds none and proceeds, a
     *     reinstall or update meets the floor and proceeds, and a leftover
     *     tree below the floor is refused on 'install' exactly as it is on 'update'.
     *  6. Alfa tables kept in the database that this package cannot reconnect
     *     ({@see self::keptDataRefusal()}). Uninstalling keeps every Alfa table,
     *     and an install runs the install SQL over whatever it finds, which
     *     creates what is missing and changes nothing that exists. That is a
     *     reconnection, never a migration, so it is allowed only over tables at
     *     this package's schema. Asked on the routes that run the install SQL,
     *     and on the update route of an install that never finished (no installed
     *     manifest: Joomla copies it last), which is then completed by running the
     *     install SQL here ({@see self::completeUnfinishedInstall()}).
     *
     * Joomla takes the update route whenever the component's folder exists. A folder with no
     * extension row is a stray one, whether or not its manifest is still in it, and the run is
     * put on Joomla's install route: a fresh install, which runs the install SQL (over kept
     * tables only after the kept-data check) and records its schema, so no update file runs
     * from a schema Joomla has no record of.
     *
     * @param   string  $type    Install route: install, update, discover_install, uninstall.
     * @param   object  $parent  The installer adapter.
     *
     * @return  bool  False aborts the install before anything is modified.
     * @since  2.0.0
     */
    public function preflight($type, $parent): bool
    {
        $app = Factory::getApplication();

        // Never refused for Clear everything: running, paused or unfinished, Alfa Commerce may be
        // updated, uninstalled or installed again. Over an unfinished run the data steps wait for
        // Run again (below).
        if ($type === 'uninstall') {
            return true;
        }

        $this->packageVersion = $this->ownVersion();
        $this->resetUnfinished = \in_array($this->resetPhase(), ['failed', 'running'], true);

        if (version_compare($this->platformVersion(), $this->minimumJoomla, 'lt')) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ERROR_MINIMUM_JOOMLA',
                    fallback: 'Alfa Commerce %1$s requires Joomla %2$s or newer; this site runs Joomla %3$s.'
                        . ' Update Joomla first, then install Alfa Commerce again.'
                        . ' Nothing was installed and the site was not modified.',
                    values:   [$this->packageVersion, $this->minimumJoomla, $this->platformVersion()],
                ),
                'error'
            );

            return false;
        }

        // A pre-release of the next major ("7.0.0-alpha1") counts as that major.
        if (version_compare(preg_replace('/-.*$/', '', $this->platformVersion()), $this->untestedJoomla, 'ge')) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ERROR_UNTESTED_JOOMLA',
                    fallback: 'Alfa Commerce %1$s is tested on Joomla %2$s only; this site runs Joomla %3$s,'
                        . ' which it is not tested on yet. Nothing was installed and the site was not modified.',
                    values:   [$this->packageVersion, $this->testedJoomla(), $this->platformVersion()],
                ),
                'error'
            );

            return false;
        }

        if (version_compare($this->phpVersion(), $this->minimumPhp, 'lt')) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ERROR_MINIMUM_PHP',
                    fallback: 'Alfa Commerce %1$s requires PHP %2$s or newer; this site runs PHP %3$s.'
                        . ' Nothing was installed and the site was not modified.',
                    values:   [$this->packageVersion, $this->minimumPhp, $this->phpVersion()],
                ),
                'error'
            );

            return false;
        }

        $missing = $this->missingExtensions();

        if ($missing !== []) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ERROR_PHP_EXTENSIONS',
                    fallback: 'Alfa Commerce %1$s requires the PHP extensions %2$s; this site\'s PHP is missing %3$s.'
                        . ' Enable the missing extensions, then install Alfa Commerce again.'
                        . ' Nothing was installed and the site was not modified.',
                    values:   [
                        $this->packageVersion,
                        implode(separator: ', ', array: $this->requiredExtensions),
                        implode(separator: ', ', array: $missing),
                    ],
                ),
                'error'
            );

            return false;
        }

        $installed = $this->installedVersion();
        $this->versionBefore = $installed;

        if ($installed !== null && !\Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion::of(version: $installed)->atLeast(minimum: self::UPDATE_FLOOR)) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ERROR_OLDER_LINE',
                    fallback: 'Alfa Commerce %1$s updates Alfa Commerce %3$s or later, and this site has Alfa Commerce %2$s.'
                        . ' Update it to Alfa Commerce %4$s first, then install %1$s.'
                        . ' Nothing was modified: no file was replaced and no database change was made.',
                    values:   [$this->packageVersion, $installed, self::UPDATE_FLOOR, self::PREVIOUS_LINE_RELEASE],
                ),
                'error'
            );

            return false;
        }

        // A stray component folder (a broken uninstall, a folder or a row removed by hand): Joomla takes the
        // update route because the folder exists, but it has no record of the component, so it would run
        // every update file from schema 0.0.0. Joomla's install route makes the fresh install it is.
        if ($type === 'update' && $this->componentExtensionId() === 0) {
            $parent->setRoute('install');
            $type = 'install';
        }

        // An install that never finished: Joomla takes the update route because the extension row
        // and the component folder exist, but no manifest is installed (it is copied last). That run
        // is the install it is: the install route's kept-data check, then the install SQL.
        $unfinished = $type === 'update' && $installed === null;

        // Over an unfinished Clear everything the kept tables are half made, and Run again makes them
        // whole from this package's install SQL: they are not judged here.
        if ((\in_array($type, ['install', 'discover_install'], true) || $unfinished) && !$this->resetUnfinished) {
            $refusal = $this->keptDataRefusal();

            if ($refusal !== null) {
                $app->enqueueMessage($refusal, 'error');

                return false;
            }
        }

        if ($unfinished) {
            if (!$this->completeUnfinishedInstall(installer: $parent->getParent())) {
                $app->enqueueMessage(
                    $this->installerText(
                        key:      'COM_ALFA_INSTALL_ERROR_UNFINISHED',
                        fallback: 'Alfa Commerce %1$s found an installation that had stopped before it finished, and could'
                            . ' not complete its database tables: the database refused a statement of the installation'
                            . ' SQL. No file was replaced. Correct the cause, then install %1$s again.',
                        values:   [$this->packageVersion],
                    ),
                    'error',
                );

                return false;
            }

            $this->completingUnfinishedInstall = true;
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_COMPLETED_UNFINISHED',
                    fallback: 'Alfa Commerce %1$s found an installation that had stopped before it finished, and completed'
                        . ' its database tables; existing tables and rows were left as they were.',
                    values:   [$this->packageVersion],
                ),
            );
        }

        // Over an unfinished Clear everything Joomla runs no update file: the schema it would change may
        // be half made, and Run again makes it from this package's install SQL.
        if ($type === 'update' && !$unfinished && $this->resetUnfinished) {
            try {
                $this->skipUpdateFiles(installer: $parent->getParent());
            } catch (\Throwable $e) {
                $app->enqueueMessage(
                    $this->installerText(
                        key:      'COM_ALFA_INSTALL_ERROR_RESET_SCHEMA',
                        fallback: 'Alfa Commerce %1$s could not prepare its update over the unfinished Clear everything: %2$s'
                            . ' No file was replaced and no table was changed.',
                        values:   [$this->packageVersion, $e->getMessage()],
                    ),
                    'error',
                );

                return false;
            }
        }

        // Nothing is refused any more: the job runner waits until the update is done.
        $this->pauseRunner();

        return true;
    }

    /**
     * The version in the manifest beside this script: the package's own while Joomla installs it
     * (the script runs from the package), the installed one afterwards.
     *
     * @return  string
     * @since   2.0.1
     */
    private function ownVersion(): string
    {
        self::loadVersionReader();

        return \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion::ofManifest(path: __DIR__ . '/alfa.xml')?->toString()
            ?? self::UPDATE_FLOOR;
    }

    /**
     * Load the version reader this script ships with (Service\Setup\AlfaVersion).
     *
     * Preflight runs before Joomla copies this package's files, so an older installed component
     * has no such class and its autoloader is not asked. The class is taken from beside this
     * script: from the package while Joomla installs it (administrator/src), from the installed
     * component when Joomla runs the script there (src). A class this request has already loaded
     * is used as it is.
     *
     * @return  void
     *
     * @throws  \RuntimeException  When neither place holds it: the package is incomplete.
     *
     * @since   2.1.0
     */
    private static function loadVersionReader(): void
    {
        self::loadFromPackage(
            class: \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion::class,
            file:  'Service/Setup/AlfaVersion.php',
            what:  'read versions',
        );
    }

    /**
     * Load the installer gate this script ships with (Service\Setup\AlfaInstallerGate), the one every
     * Alfa extension's installer uses, the same way as the version reader: from beside this script.
     *
     * @return  void
     *
     * @throws  \RuntimeException  When neither place holds it: the package is incomplete.
     *
     * @since   2.1.0
     */
    private static function loadInstallerGate(): void
    {
        self::loadFromPackage(
            class: \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaInstallerGate::class,
            file:  'Service/Setup/AlfaInstallerGate.php',
            what:  'read the state of Clear everything',
        );
    }

    /**
     * Load one of the plain classes preflight uses from beside this script: from the package while
     * Joomla installs it (administrator/src), from the installed component when Joomla runs the
     * script there (src). The installed tree's autoloader is never asked: an older installed
     * component has no such class. A class this request has already loaded is used as it is.
     *
     * @param   string  $class  The class.
     * @param   string  $file   Its file, relative to the component's src folder.
     * @param   string  $what   What the installer cannot do without it, for the message.
     *
     * @return  void
     *
     * @throws  \RuntimeException  When neither place holds it: the package is incomplete.
     *
     * @since   2.1.0
     */
    private static function loadFromPackage(string $class, string $file, string $what): void
    {
        if (class_exists($class, false)) {
            return;
        }

        foreach (['/administrator/src/', '/src/'] as $folder) {
            if (is_file(__DIR__ . $folder . $file)) {
                require_once __DIR__ . $folder . $file;

                return;
            }
        }

        throw new \RuntimeException('The Alfa Commerce installer cannot ' . $what . ': ' . $file . ' is not beside ' . __FILE__ . '.');
    }

    /**
     * The phase of a Clear everything that has not finished on this site, or null when none (or when
     * the state table does not exist yet). Read through the installer gate's plain query.
     *
     * @return  string|null  running (at work, or stopped without a word), paused or failed.
     *
     * @since   2.1.0
     */
    protected function resetPhase(): ?string
    {
        self::loadInstallerGate();

        try {
            return \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaInstallerGate::phase();
        } catch (\Throwable) {
            // No state can be read: no Clear everything is known to be unfinished.
            return null;
        }
    }

    /**
     * Let Joomla's update route run no update file over an unfinished Clear everything: its schema
     * record of the component is set to this package's newest update file, and Joomla runs only the
     * files newer than the record (Installer::parseSchemaUpdates()). Run again then makes the whole
     * schema from this package's install SQL.
     *
     * @param   Installer  $installer  The installer running this package.
     *
     * @return  void
     *
     * @throws  \RuntimeException  When the package holds no update file or the record cannot be written.
     *
     * @since   2.1.0
     */
    protected function skipUpdateFiles(Installer $installer): void
    {
        $versions = array_map(
            static fn (string $file): string => basename($file, '.sql'),
            glob(rtrim((string) $installer->getPath('source'), '/\\') . '/administrator/sql/updates/mysql/*.sql') ?: [],
        );

        if ($versions === []) {
            throw new \RuntimeException('the package holds no update file');
        }

        usort($versions, 'version_compare');
        $newest = (string) end($versions);
        $db = Factory::getContainer()->get('DatabaseDriver');
        $id = $this->componentExtensionId();

        if ($id < 1) {
            throw new \RuntimeException('Joomla has no record of the installed component');
        }

        $db->setQuery(
            $db->createQuery()
                ->delete($db->quoteName('#__schemas'))
                ->where($db->quoteName('extension_id') . ' = ' . $id)
        )->execute();
        $db->setQuery(
            $db->createQuery()
                ->insert($db->quoteName('#__schemas'))
                ->columns($db->quoteName(['extension_id', 'version_id']))
                ->values($id . ', ' . $db->quote($newest))
        )->execute();
    }

    /**
     * Joomla's record of the component: its extension id, or 0 when #__extensions has no row for it.
     *
     * @return  int
     *
     * @since   2.1.4
     */
    protected function componentExtensionId(): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return (int) $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_alfa'))
        )->loadResult();
    }

    /**
     * Add the columns this release adds to a table an earlier one created ({@see self::NEW_COLUMNS}), each only where
     * the table lacks it.
     *
     * The table's own columns are read first, from the database's catalogue, so the step adds nothing twice: a fresh
     * install (the install SQL created them), an update run again after it stopped, a table kept by an uninstall and
     * connected again, and a site whose database check already added a column all go on. A table that refuses is named
     * in an error and the maintenance log: the screens that read the column need it, and the next installation adds it.
     * The schema version is recorded after it all the same ({@see self::recordSchemaVersion()}): this step runs on every
     * install and update and adds what is still missing, while a version left behind would make a reconnect of kept
     * tables, which already hold the release's other changes, refuse this package ({@see self::keptDataRefusal()}).
     *
     * @return  void
     * @since   2.2.1
     */
    private function addMissingColumns(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (self::NEW_COLUMNS as $name => $columns) {
            $table = $db->replacePrefix($name);

            try {
                $present = $db->setQuery(
                    'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                    . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                    . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
                )->loadColumn() ?: [];

                // A table the installation did not make is not this step's to change.
                if ($present === []) {
                    continue;
                }

                $add = array_diff_key($columns, array_flip(array_map('strval', $present)));

                if ($add === []) {
                    continue;
                }

                $clauses = [];
                // A column may follow one added by an earlier clause of the same statement.
                $known = array_map('strval', $present);

                foreach ($add as $column => [$definition, $after]) {
                    $clauses[] = 'ADD COLUMN ' . $db->quoteName($column) . ' ' . $definition
                        . (\in_array($after, $known, true) ? ' AFTER ' . $db->quoteName($after) : '');
                    $known[] = $column;
                }

                $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' ' . implode(', ', $clauses))->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s gained the columns %s.', self::SCHEMA_VERSION, $table, implode(', ', array_keys($add))),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ': ' . implode(', ', array_keys($columns)) . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_NEW_COLUMNS_FAILED',
                fallback: 'Alfa Commerce %1$s could not add columns this version needs: %2$s. Install the package again; the pages that read them need them.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Give the columns of {@see self::DEFAULTED_COLUMNS} their definition where a table holds one with no default: the
     * default read from the database's catalogue decides, never the version recorded, so it runs on a shop already at
     * this schema version too (3.0.0.sql does not run there again), and a fresh install, or an update run again, changes
     * nothing. A column with a default of its own, set by hand, keeps it. Giving a default keeps every value. A table
     * that refuses is named in an error and the maintenance log, and the next installation gives it.
     *
     *   #__alfa_payments.color NOT NULL with no default -> DEFAULT 'rgba(0, 0, 0, 1)': a save without a colour is saved
     *
     * @return  void
     * @since   3.0.0
     */
    private function giveColumnDefaults(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (self::DEFAULTED_COLUMNS as $name => $columns) {
            $table = $db->replacePrefix($name);

            try {
                $clauses = [];

                foreach ($db->setQuery(
                    'SELECT ' . implode(', ', $db->quoteName(['COLUMN_NAME', 'COLUMN_DEFAULT', 'IS_NULLABLE']))
                    . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                    . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                    . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
                )->loadAssocList() ?: [] as $row) {
                    $column = (string) $row['COLUMN_NAME'];

                    // A table or a column the installation did not make is not this step's to change; a column with a
                    // default, or one that takes NULL, has one.
                    if (isset($columns[$column]) && $row['COLUMN_DEFAULT'] === null && strtoupper((string) $row['IS_NULLABLE']) === 'NO') {
                        $clauses[$column] = 'MODIFY ' . $db->quoteName($column) . ' ' . $columns[$column];
                    }
                }

                if ($clauses === []) {
                    continue;
                }

                $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' ' . implode(', ', $clauses))->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s gives %s a default.', self::SCHEMA_VERSION, $table, implode(', ', array_keys($clauses))),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ': ' . implode(', ', array_keys($columns)) . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_COLUMN_DEFAULTS_FAILED',
                fallback: 'Alfa Commerce %1$s could not give columns the default this version needs: %2$s. Install the package again; until then a payment method, a shipping method or an order status saved without its colours is refused.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Give a variant's weight, width, height and depth the install SQL's definition ({@see self::VARIANT_SIZES}) where a
     * shop made before 2.0.0 holds them with a default of 0, and give back to the product the variants that took that
     * default. The default read from the database's catalogue decides, never the version recorded, so it runs on a shop
     * already at this schema version too (a build of it that had not this step), and a fresh install, or an update run
     * again, changes nothing.
     *
     * Where the four had a default of 0, a variant made without sizes took four 0 of its own: a weight of 0 in place of
     * the product's (shipping by weight charged nothing for it) and four overrides the variants list counted. Such a
     * variant, all four exactly 0, follows the product again; one with some 0 and others not keeps them and its product
     * is named ({@see self::namePartialZeroSizes()}). Where the default is NULL already (every shop made from 2.0.0 on)
     * nothing changes: a variant of 0, 0, 0, 0 there was typed so, a gift card of a 1.5 kg product, and keeps it.
     *
     *   defaults 0, 0, 0, 0, 19 of 40 variants all 0  -> the columns DEFAULT NULL, the 19 follow the product, said once
     *   defaults NULL                                 -> nothing
     *
     * The variants are given back before the columns change when the four may already hold NULL, so a failure between
     * the two leaves the defaults at 0 and the next installation does both again.
     *
     * @return void
     *
     * @since  3.0.0
     */
    private function inheritVariantSizes(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_item_combinations');
        $zeroDefault = [];
        $tookDefault = false;
        $given = 0;
        $failed = false;

        try {
            $columns = [];

            foreach ($db->setQuery(
                'SELECT ' . implode(', ', $db->quoteName(['COLUMN_NAME', 'COLUMN_DEFAULT', 'IS_NULLABLE']))
                . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
            )->loadAssocList() ?: [] as $row) {
                $columns[(string) $row['COLUMN_NAME']] = $row;
            }

            // A default of 0 as MySQL or MariaDB states it (0.00000000, '0'); NULL is absent, or the word NULL in MariaDB.
            $zeroDefault = array_keys(array_filter(
                array_intersect_key($columns, self::VARIANT_SIZES),
                static function (array $row): bool {
                    $default = $row['COLUMN_DEFAULT'] === null ? null : trim((string) $row['COLUMN_DEFAULT'], "'");

                    return $default !== null && is_numeric($default) && (float) $default === 0.0;
                },
            ));

            if ($zeroDefault === []) {
                return;
            }

            // Only where all four had the default could a variant take 0 for all four without anyone typing them.
            $tookDefault = \count($zeroDefault) === \count(self::VARIANT_SIZES);
            $nullable = array_filter(
                array_intersect_key($columns, self::VARIANT_SIZES),
                static fn (array $row): bool => strtoupper((string) $row['IS_NULLABLE']) === 'YES',
            );
            $zero = static fn (string $column): string => $db->quoteName($column) . ' = 0';
            $giveBack = static function () use ($db, $zero): int {
                $db->setQuery(
                    'UPDATE ' . $db->quoteName('#__alfa_item_combinations') . ' SET '
                    . implode(', ', array_map(static fn (string $column): string => $db->quoteName($column) . ' = NULL', array_keys(self::VARIANT_SIZES)))
                    . ' WHERE ' . implode(' AND ', array_map($zero, array_keys(self::VARIANT_SIZES))),
                )->execute();

                return (int) $db->getAffectedRows();
            };

            if ($tookDefault && \count($nullable) === \count(self::VARIANT_SIZES)) {
                $given = $giveBack();
            }

            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($table) . ' '
                . implode(', ', array_map(static fn (string $column): string => 'MODIFY ' . $db->quoteName($column) . ' ' . self::VARIANT_SIZES[$column], $zeroDefault)),
            )->execute();

            if ($tookDefault && \count($nullable) !== \count(self::VARIANT_SIZES)) {
                $given = $giveBack();
            }
        } catch (\Throwable $e) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_VARIANT_SIZES_FAILED',
                fallback: 'Alfa Commerce %1$s could not let the variants\' weight and sizes follow their product: %2$s. Install the package again; until then a variant made without a weight weighs 0.',
                values:   [$this->packageVersion, $table . ' (' . $e->getMessage() . ')'],
                type:     'error',
            );
            $failed = true;
        }

        if (!$failed) {
            self::maintenanceLog(
                line: sprintf('Update to %s: %s holds %s with no default (as the product); %d variants of 0 for all four follow their product.', self::SCHEMA_VERSION, $table, implode(', ', $zeroDefault), $given),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        }

        if ($given > 0) {
            Factory::getApplication()->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_ZERO_SIZES_RESET',
                    fallback: 'Variants that follow their product\'s weight and sizes again: %d. Each held 0 for its weight, width, height and depth, the default of shops made before Alfa Commerce 2.0.0, so shipping by weight charged nothing for it; now it is charged as its product. A variant takes sizes of its own again in the product\'s Variants tab.',
                    values:   [(string) $given],
                ),
                'message',
            );
        }

        if ($tookDefault) {
            $this->namePartialZeroSizes();
        }
    }

    /**
     * Name the products whose variants hold some of their weight, width, height and depth at 0 and others not, after
     * {@see self::inheritVariantSizes()} gave back to the product the variants whose four were all 0 (a default of 0 on
     * shops made before 2.0.0). Such a variant may have been set so by the merchant, so it is kept and said once, the
     * products by id, the first twenty, with how many there are: the merchant opens each and clears a size meant to
     * follow the product with its Same as the product button. Nothing is said when there is none, or when the table
     * cannot be read.
     *
     * @return void
     *
     * @since  3.0.0
     */
    private function namePartialZeroSizes(): void
    {
        try
        {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $zero = static fn (string $column): string => $db->quoteName($column) . ' = 0';
            $sizes = ['weight', 'width', 'height', 'depth'];
            $itemIds = $db->setQuery(
                $db->getQuery(true)
                    ->select('DISTINCT ' . $db->quoteName('item_id'))
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where('(' . implode(' OR ', array_map($zero, $sizes)) . ')')
                    ->where('NOT (' . implode(' AND ', array_map($zero, $sizes)) . ')')
                    ->order($db->quoteName('item_id')),
            )->loadColumn() ?: [];
        }
        catch (\Throwable $e)
        {
            return;
        }

        if ($itemIds === [])
        {
            return;
        }

        Factory::getApplication()->enqueueMessage(
            Text::sprintf('COM_ALFA_INSTALL_PARTIAL_ZERO_SIZES', \count($itemIds), implode(', ', array_map('intval', \array_slice($itemIds, 0, 20)))),
            'warning',
        );
    }

    /**
     * Make longer the columns this release widens ({@see self::WIDER_COLUMNS}), each only where the table holds it
     * shorter: the length read from the database's catalogue decides, never the version recorded, so a fresh install
     * and an update run again change nothing. Widening keeps every value. A table that refuses is named in an error
     * and the maintenance log, and the next installation widens it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function widenColumns(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (self::WIDER_COLUMNS as $name => $columns) {
            $table = $db->replacePrefix($name);

            try {
                $lengths = \Alfa\Component\Alfa\Administrator\Helper\KeyedColumn::read(
                    db: $db,
                    query: 'SELECT ' . $db->quoteName('COLUMN_NAME') . ', ' . $db->quoteName('CHARACTER_MAXIMUM_LENGTH')
                        . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                        . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                        . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
                    key: 'COLUMN_NAME',
                    column: 'CHARACTER_MAXIMUM_LENGTH',
                );
                $clauses = [];

                foreach ($columns as $column => $definition) {
                    preg_match('/^\w+\((\d+)\)/', $definition, $length);

                    // A table or a column the installation did not make is not this step's to change.
                    if (isset($lengths[$column], $length[1]) && (int) $lengths[$column] < (int) $length[1]) {
                        $clauses[$column] = 'MODIFY ' . $db->quoteName($column) . ' ' . $definition;
                    }
                }

                if ($clauses === []) {
                    continue;
                }

                $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' ' . implode(', ', $clauses))->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s holds longer %s.', self::SCHEMA_VERSION, $table, implode(', ', array_keys($clauses))),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ': ' . implode(', ', array_keys($columns)) . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_WIDER_COLUMNS_FAILED',
                fallback: 'Alfa Commerce %1$s could not make longer columns this version needs: %2$s. Install the package again; until then an image of a long address or file name cannot be saved.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Give the address of the back-in-stock requests its definition ({@see self::EXACT_ALERT_ADDRESS}) where the table
     * compares it otherwise: the collation read from the database's catalogue decides, never the version recorded, so
     * a fresh install and an update run again change nothing. Every request stays: what two addresses were one under
     * the old comparison, the table's key refused then. A table that refuses is named in an error and the maintenance
     * log, and the next installation does it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function exactAlertAddresses(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_stock_alerts');

        try {
            $collation = $db->setQuery(
                'SELECT ' . $db->quoteName('COLLATION_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table)
                . ' AND ' . $db->quoteName('COLUMN_NAME') . ' = ' . $db->quote('email'),
            )->loadResult();

            // No such column is not this step's to make.
            if ($collation === null || $collation === 'utf8mb4_bin') {
                return;
            }

            $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' MODIFY ' . $db->quoteName('email') . ' ' . self::EXACT_ALERT_ADDRESS)->execute();
            self::maintenanceLog(
                line: sprintf('Update to %s: %s compares its addresses letter by letter.', self::SCHEMA_VERSION, $table),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        } catch (\Throwable $e) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_ALERT_ADDRESSES_FAILED',
                fallback: 'Alfa Commerce %1$s could not change how the back-in-stock requests compare their e-mail addresses: %2$s. Install the package again; until then two addresses that differ only by an accent count as one.',
                values:   [$this->packageVersion, $table . ' (' . $e->getMessage() . ')'],
                type:     'error',
            );
        }
    }

    /**
     * Key the two discount product pivots by a row id where a build of this version made them keyed by the rule and the
     * product. A rule names a product whole or by its variants (combination_id, NULL for the whole product), so one
     * product may stand in several rows of a rule; the row id is the key, and the unique key over the rule, the product
     * and the variant ({@see self::NEW_KEYS}) keeps a variant row from being written twice. The rows are kept: each
     * becomes the whole product it named. A table that has the row id, or no table, is left alone; one that refuses is
     * named in an error and the maintenance log, and the next installation keys it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function keyDiscountUnits(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (['#__alfa_discount_items', '#__alfa_discount_excluded_items'] as $name) {
            $table = $db->replacePrefix($name);

            try {
                $columns = array_map('strval', $db->setQuery(
                    'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                    . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                    . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
                )->loadColumn() ?: []);

                if ($columns === [] || \in_array('id', $columns, true)) {
                    continue;
                }

                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($table) . ' DROP PRIMARY KEY,'
                    . ' ADD COLUMN ' . $db->quoteName('id') . ' int(11) UNSIGNED NOT NULL AUTO_INCREMENT FIRST,'
                    . ' ADD PRIMARY KEY (' . $db->quoteName('id') . ')',
                )->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s is keyed by a row id, so a rule can name a product whole or by its variants.', self::SCHEMA_VERSION, $table),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ': id (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_NEW_COLUMNS_FAILED',
                fallback: 'Alfa Commerce %1$s could not add columns this version needs: %2$s. Install the package again; the pages that read them need them.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Drop `#__alfa_item_labels` where it still has the shape a build of this version made before the labels became
     * records: a label_key column naming a label of the Options, and the product's own label as JSON in the row. No
     * release carried that shape and it held only test rows, so the table is dropped here, and
     * {@see self::createMissingTables()} makes it again from the install SQL in its shape of today (item_id, label_id,
     * corner, list_slot, item_slot). A table of today's shape, or none, is left alone.
     *
     * @return  void
     * @since   3.0.0
     */
    private function recreateItemLabels(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_item_labels');

        try {
            $columns = $db->setQuery(
                'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
            )->loadColumn() ?: [];

            if (!\in_array('label_key', array_map('strval', $columns), true)) {
                return;
            }

            $db->setQuery('DROP TABLE ' . $db->quoteName($table))->execute();
            self::maintenanceLog(
                line: sprintf('Update to %s: %s held the shape of a build before the labels became records and was dropped, to be made again.', self::SCHEMA_VERSION, $table),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        } catch (\Throwable $e) {
            self::maintenanceLog(line: $table . ' could not be dropped: ' . $e->getMessage(), priority: \Joomla\CMS\Log\Log::ERROR);
        }
    }

    /**
     * Create the tables this release adds ({@see self::NEW_TABLES}), each only where the site lacks it.
     *
     * The table's presence is read first, from the database's catalogue, so a fresh install (the install SQL
     * created it) and an update run again go on. Each definition is read from the install SQL, the one place it is
     * written (CREATE TABLE IF NOT EXISTS). A table that refuses is named in an error and the maintenance log; the
     * screens that read it need it, and the next installation creates it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function createMissingTables(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $sql = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
        $failed = [];

        foreach (self::NEW_TABLES as $name) {
            $table = $db->replacePrefix($name);

            try {
                $present = $db->setQuery(
                    'SELECT ' . $db->quoteName('TABLE_NAME') . ' FROM ' . $db->quoteName('information_schema.TABLES')
                    . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                    . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
                )->loadResult();

                if ($present !== null) {
                    continue;
                }

                // The statement ends at the first semicolon that closes a line: a column or table comment may hold one.
                if (preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($name, '/') . '` \(.*?\) ENGINE=[^\n]*;[ \t]*$/ms', $sql, $match) !== 1) {
                    throw new \RuntimeException('the install SQL holds no definition of ' . $name);
                }

                $db->setQuery($match[0])->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: the table %s was created.', self::SCHEMA_VERSION, $table),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_NEW_TABLES_FAILED',
                fallback: 'Alfa Commerce %1$s could not create tables this version needs: %2$s. Install the package again; the pages that read them need them.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Add the keys this release adds over its new columns ({@see self::NEW_KEYS}), each only where the table lacks it:
     * the table's keys are read first, so a fresh install, an update run again and a table kept by an uninstall all go
     * on. A key a table refuses (rows that break it) is named in an error and the maintenance log; the shop works and
     * the next installation adds it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function addMissingKeys(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (self::NEW_KEYS as $name => $keys) {
            try {
                $present = array_map('strval', array_column($db->setQuery('SHOW KEYS FROM ' . $db->quoteName($name))->loadAssocList() ?: [], 'Key_name'));

                foreach ($keys as $key => $definition) {
                    if (!\in_array($key, $present, true)) {
                        $db->setQuery('ALTER TABLE ' . $db->quoteName($name) . ' ADD ' . $definition)->execute();
                    }
                }
            } catch (\Throwable $e) {
                $failed[] = $db->replacePrefix($name) . ': ' . implode(', ', array_keys($keys)) . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_NEW_COLUMNS_FAILED',
                fallback: 'Alfa Commerce %1$s could not add columns this version needs: %2$s. Install the package again; the pages that read them need them.',
                values:   [$this->packageVersion, $failed],
                type:     'error',
            );
        }
    }

    /**
     * Give the column of every place field of the addresses a key where it has none
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces::ensureKeys()}): deleting a place looks up
     * the addresses that hold it by that key. The columns are found through their fields, whatever they are named, and
     * only a column without such a key is changed, so a fresh install, an update and an update run again all go on. A
     * column left without a key is named in a warning and the maintenance log; deleting a place still reads it, without
     * the key, and the next installation adds the key.
     *
     * @return  void
     * @since   3.0.0
     */
    private function keyPlaceColumns(): void
    {
        try {
            $failed = \Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces::ensureKeys(db: Factory::getContainer()->get('DatabaseDriver'));
        } catch (\Throwable $e) {
            $failed = ['#__alfa_user_info' => $e->getMessage()];
        }

        if ($failed === []) {
            return;
        }

        $named = [];

        foreach ($failed as $column => $reason) {
            $named[] = $column . ' (' . $reason . ')';
        }

        $this->sayAndLog(
            key:      'COM_ALFA_INSTALL_PLACE_KEYS_FAILED',
            fallback: 'Alfa Commerce %1$s could not add the key that finds the addresses of a place to these columns: %2$s. Deleting a place still checks those addresses, more slowly; the next installation adds the key.',
            values:   [$this->packageVersion, $named],
            type:     'warning',
        );
    }

    /**
     * Carry the discounts' sale tag switches into their positions, while the switches are there: a badge switched off on
     * the cards or on the product page has no position there (empty), the one way a badge or a label says it is not
     * shown, and empty becomes the positions' default, as a new discount has no badge. The switches are then columns no
     * code reads ({@see self::LEFTOVER_COLUMNS}). Each switch is set on as its row is carried, so a run that stopped
     * before the drop carries no row twice; a table without the switches changes nothing. A table that refuses is named
     * in a warning and the maintenance log and keeps its switches: the drop leaves them for the next installation to
     * carry. It never fails the installation.
     *
     * @return  bool False when the table refused, so its switches stay.
     * @since   3.0.0
     */
    private function discountTagPlaces(): bool
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_discounts');

        try {
            $columns = array_map('strval', $db->setQuery(
                'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
            )->loadColumn() ?: []);
            $carried = [];

            foreach (['tag_list_show' => 'tag_list_slot', 'tag_item_show' => 'tag_item_slot'] as $switch => $slot) {
                if (!\in_array($switch, $columns, true) || !\in_array($slot, $columns, true)) {
                    continue;
                }

                $db->setQuery(
                    'UPDATE ' . $db->quoteName($table)
                    . ' SET ' . $db->quoteName($slot) . ' = ' . $db->quote('') . ', ' . $db->quoteName($switch) . ' = 1'
                    . ' WHERE ' . $db->quoteName($switch) . ' = 0',
                )->execute();
                $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' MODIFY ' . $db->quoteName($slot) . ' ' . self::DISCOUNT_TAG_SLOTS[$slot])->execute();
                $carried[] = $switch;
            }

            if ($carried !== []) {
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s carried %s into the badge positions.', self::SCHEMA_VERSION, $table, implode(', ', $carried)),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            }

            return true;
        } catch (\Throwable $e) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_DISCOUNT_TAGS_FAILED',
                fallback: 'Alfa Commerce %1$s could not carry the discounts\' sale tag switches into their positions: %2$s. The discounts keep them; the next installation carries them.',
                values:   [$this->packageVersion, $e->getMessage()],
                type:     'warning',
            );

            return false;
        }
    }

    /**
     * The visibility rules name a field by its number (7.value) where they named it by its key (colour.value): a checkout
     * field's name may change and an item field's key is dropped ({@see self::LEFTOVER_COLUMNS}), and a rule by number
     * keeps working through both. The rules are those of the checkout fields
     * (#__alfa_form_fields) and of the item fields, the products' and the variants' own among them
     * (#__alfa_item_fields, #__alfa_item_field_overrides, #__alfa_item_combination_field_params), each in its params'
     * showon.
     *
     * Each family is carried once, the rules written before 3.0.0 being the only ones by key: the operands are read
     * against the family's keys as its fields hold them now, before field_name is dropped, and every operand whose field
     * part is one of those keys is given that field's number, whatever its shape: a key made only of digits (2026, from
     * a field named 2026) is a key too ({@see self::operandsByNumber()}). An operand that names no field of the family
     * (a field deleted since, or a surface of the checkout such as invoice_differs) stays as it is; the storefront reads
     * a rule naming a field that does not exist as 2.2.1 did. A row is written back only when one of its operands
     * changed. The rows and the fact that the family is carried (#__alfa_meta showon.by_number.<table>) are written in
     * one transaction, so a later installation never reads a rule by number as one by key again (a checkout field may
     * be named 7), and one that stops part way leaves the family as it was. A fresh install has nothing to carry and
     * records the fact at once. A table that refuses is named in a warning and the maintenance log, keeps its rules as
     * they are and the shop works; the next installation carries them, so the keys of that family stay till then. It
     * never fails the installation.
     *
     * @return  string[] The fields' tables whose rules still name keys: their keys stay this time.
     * @since   3.0.0
     */
    private function showonRulesByNumber(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $families = [
            '#__alfa_form_fields' => ['#__alfa_form_fields' => ['id']],
            '#__alfa_item_fields' => [
                '#__alfa_item_fields' => ['id'],
                '#__alfa_item_field_overrides' => ['item_id', 'field_id'],
                '#__alfa_item_combination_field_params' => ['scope', 'scope_id', 'field_id'],
            ],
        ];
        $columnsOf = static fn (string $table): array => array_map('strval', $db->setQuery(
            'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
            . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
            . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($db->replacePrefix($table)),
        )->loadColumn() ?: []);
        $unmoved = [];

        foreach ($families as $fieldsTable => $ruleTables) {
            $carried = 'showon.by_number.' . substr($fieldsTable, \strlen('#__'));

            try {
                $done = (bool) $db->setQuery(
                    $db->getQuery(true)
                        ->select('1')
                        ->from($db->quoteName('#__alfa_meta'))
                        ->where($db->quoteName('name') . ' = :name')
                        ->bind(':name', $carried),
                )->loadResult();

                if ($done) {
                    continue;
                }

                // The family's keys as its fields hold them: key => number. A field without a key names nothing.
                $ids = [];

                if (\in_array('field_name', $columnsOf($fieldsTable), true)) {
                    $fieldsQuery = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'field_name']))
                        ->from($db->quoteName($fieldsTable))
                        ->order($db->quoteName('id'));

                    foreach ($db->setQuery($fieldsQuery)->loadObjectList() ?: [] as $field) {
                        $key = (string) $field->field_name;

                        if ($key !== '') {
                            $ids[$key] ??= (int) $field->id;
                        }
                    }
                }

                $rewritten = 0;
                $driver = \Alfa\Component\Alfa\Administrator\Helper\TransactionState::driver(db: $db);
                $driver->transactionStart(true);

                try {
                    foreach ($ids === [] ? [] : $ruleTables as $table => $primary) {
                        $columns = $columnsOf($table);

                        if (!\in_array('params', $columns, true) || array_diff($primary, $columns) !== []) {
                            continue;
                        }

                        $rulesQuery = $db->getQuery(true)
                            ->select($db->quoteName([...$primary, 'params']))
                            ->from($db->quoteName($table))
                            ->where($db->quoteName('params') . ' LIKE ' . $db->quote('%showon%'));
                        $rows = $db->setQuery($rulesQuery)->loadAssocList() ?: [];

                        foreach ($rows as $row) {
                            $params = json_decode((string) $row['params'], true);

                            if (!\is_array($params) || empty($params['showon'])) {
                                continue;
                            }

                            $stored = $params['showon'];
                            $rule = \is_string($stored) ? json_decode($stored, true) : $stored;

                            if (!\is_array($rule)) {
                                continue;
                            }

                            $byNumber = self::operandsByNumber(node: $rule, ids: $ids);

                            if ($byNumber === $rule) {
                                continue;
                            }

                            $params['showon'] = \is_string($stored) ? json_encode($byNumber, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $byNumber;
                            $where = array_map(static fn (string $column): string => $db->quoteName($column) . ' = ' . $db->quote((string) $row[$column]), $primary);
                            $db->setQuery(
                                'UPDATE ' . $db->quoteName($table)
                                . ' SET ' . $db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                                . ' WHERE ' . implode(' AND ', $where),
                            )->execute();
                            $rewritten++;
                        }
                    }

                    $value = gmdate('Y-m-d H:i:s');
                    $db->setQuery(
                        $db->getQuery(true)->setQuery(
                            'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ') VALUES (:name, :value)',
                        )->bind(':name', $carried)->bind(':value', $value),
                    )->execute();
                    \Alfa\Component\Alfa\Administrator\Helper\TransactionState::commitLevel(db: $driver);
                } catch (\Throwable $e) {
                    \Alfa\Component\Alfa\Administrator\Helper\TransactionState::rollBackLevel(db: $driver, failure: $e);

                    throw $e;
                }

                if ($rewritten > 0) {
                    self::maintenanceLog(
                        line: sprintf('Update to %s: %d visibility rules of %s name their fields by number.', self::SCHEMA_VERSION, $rewritten, $db->replacePrefix($fieldsTable)),
                        priority: \Joomla\CMS\Log\Log::INFO,
                    );
                }
            } catch (\Throwable $e) {
                $this->sayAndLog(
                    key:      'COM_ALFA_INSTALL_SHOWON_BY_NUMBER_FAILED',
                    fallback: 'Alfa Commerce %1$s could not make the visibility rules of %2$s name their fields by number: %3$s. The rules and the fields\' keys stay as they are; the next installation carries them.',
                    values:   [$this->packageVersion, $db->replacePrefix($fieldsTable), $e->getMessage()],
                    type:     'warning',
                );
                $unmoved[] = $fieldsTable;
            }
        }

        return $unmoved;
    }

    /**
     * A visibility rule whose operands name their fields by number: colour.value becomes 7.value when the field keyed
     * colour is 7, in every group at any depth. The field part of an operand is looked up among the keys as it is
     * written, never judged by its shape: 2026.value becomes 2.value when the field keyed 2026 is 2. An operand whose
     * field part is no key of the family is left as it is. For example, {"rules": [{"operand": "colour.value"},
     * {"match": "any", "rules": [{"operand": "2026.value"}, {"operand": "invoice_differs.value"}]}]} with colour 7 and
     * 2026 2 gives 7.value, 2.value and invoice_differs.value.
     *
     * @param   array                  $node  The rule, or a group of it.
     * @param   array<array-key, int>  $ids   The family's fields: key => number (a key of digits is held as an int).
     *
     * @return  array The rule with its operands by number.
     * @since   3.0.0
     */
    private static function operandsByNumber(array $node, array $ids): array
    {
        if (!\is_array($node['rules'] ?? null)) {
            return $node;
        }

        foreach ($node['rules'] as $index => $child) {
            if (!\is_array($child)) {
                continue;
            }

            if (isset($child['rules'])) {
                $node['rules'][$index] = self::operandsByNumber(node: $child, ids: $ids);

                continue;
            }

            [$field, $facet] = explode('.', (string) ($child['operand'] ?? ''), 2) + [1 => 'value'];

            if ($field !== '' && isset($ids[$field])) {
                $node['rules'][$index]['operand'] = $ids[$field] . '.' . $facet;
            }
        }

        return $node;
    }

    /**
     * Drop the columns no code reads ({@see self::LEFTOVER_COLUMNS} and the status texts of every language's
     * status table, {@see self::LEFTOVER_STATUS_TEXT_COLUMNS}), each only where the table still has it.
     *
     * The tables' own columns are read first, from the database's catalogue, so the step drops nothing twice and
     * changes nothing where the columns are already gone: a fresh install, an update run again after it stopped, or
     * tables kept by an uninstall and connected again. One statement per table drops all of its leftover columns at
     * once; a key made only of them (the orders' idx_invoice_number) is dropped before, in a statement of its own, so
     * that the column drop can stay a change of the table's definition alone where the server makes it one. No data a
     * shop uses is in them: the order columns were written only empty or not at all, the status texts were never
     * read. A table that refuses is named in a warning and the maintenance log, keeps its columns and the shop works;
     * the next installation drops them. It never fails the installation.
     *
     * @param   string[]  $keep  Tables of {@see self::LEFTOVER_COLUMNS} whose columns stay this time (their data not carried yet).
     *
     * @return  void
     * @since   2.2.1
     */
    private function dropLeftoverColumns(array $keep = []): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $prefix = $db->getPrefix();
        $wanted = [];

        foreach (self::LEFTOVER_COLUMNS as $table => $columns) {
            if (!\in_array($table, $keep, true)) {
                $wanted[$db->replacePrefix($table)] = $columns;
            }
        }

        $failed = [];

        try {
            // The prefix's _ and % must match themselves: addcslashes() escapes them for LIKE, whose escape character
            // is the backslash, and quote() escapes those backslashes again for the string literal, which MySQL reads
            // back to one before LIKE sees the pattern.
            $statusTables = $db->setQuery(
                'SELECT DISTINCT ' . $db->quoteName('TABLE_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' LIKE ' . $db->quote(addcslashes($prefix . 'alfa_orders_statuses_', '_%\\') . '%')
                . ' AND ' . $db->quoteName('COLUMN_NAME') . ' IN (' . implode(', ', array_map([$db, 'quote'], self::LEFTOVER_STATUS_TEXT_COLUMNS)) . ')',
            )->loadColumn() ?: [];

            foreach ($statusTables as $table) {
                $wanted[(string) $table] = self::LEFTOVER_STATUS_TEXT_COLUMNS;
            }

            $present = [];

            foreach ($db->setQuery(
                'SELECT ' . $db->quoteName('TABLE_NAME') . ', ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' IN (' . implode(', ', array_map([$db, 'quote'], array_keys($wanted))) . ')',
            )->loadAssocList() ?: [] as $row) {
                $present[(string) $row['TABLE_NAME']][(string) $row['COLUMN_NAME']] = true;
            }

            // The tables' keys other than the primary one, each with its columns.
            $keys = [];

            foreach ($db->setQuery(
                'SELECT ' . $db->quoteName('TABLE_NAME') . ', ' . $db->quoteName('INDEX_NAME') . ', ' . $db->quoteName('COLUMN_NAME')
                . ' FROM ' . $db->quoteName('information_schema.STATISTICS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' IN (' . implode(', ', array_map([$db, 'quote'], array_keys($wanted))) . ')'
                . ' AND ' . $db->quoteName('INDEX_NAME') . ' <> ' . $db->quote('PRIMARY'),
            )->loadAssocList() ?: [] as $row) {
                $keys[(string) $row['TABLE_NAME']][(string) $row['INDEX_NAME']][] = (string) $row['COLUMN_NAME'];
            }
        } catch (\Throwable $e) {
            $failed[] = 'information_schema (' . $e->getMessage() . ')';
            $present = [];
            $keys = [];
        }

        foreach ($wanted as $table => $columns) {
            $drop = array_values(array_filter($columns, static fn (string $column): bool => isset($present[$table][$column])));

            if ($drop === []) {
                continue;
            }

            $dropKeys = array_keys(array_filter(
                $keys[$table] ?? [],
                static fn (array $keyColumns): bool => array_diff($keyColumns, $drop) === [],
            ));

            try {
                foreach ($dropKeys as $key) {
                    $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' DROP KEY ' . $db->quoteName((string) $key))->execute();
                }

                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($table) . ' '
                    . implode(', ', array_map(static fn (string $column): string => 'DROP COLUMN ' . $db->quoteName($column), $drop)),
                )->execute();
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s dropped the columns no code reads: %s.', self::SCHEMA_VERSION, $table, implode(', ', $drop)),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            } catch (\Throwable $e) {
                $failed[] = $table . ': ' . implode(', ', $drop) . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_LEFTOVER_COLUMNS_FAILED',
                fallback: 'Alfa Commerce %1$s could not drop columns no code reads: %2$s. The shop works with them; the next installation drops them.',
                values:   [$this->packageVersion, $failed],
                type:     'warning',
            );
        }
    }

    /**
     * Run this package's install SQL for an install that never finished, before Joomla copies a
     * file, so that nothing after it (the update files, postflight's language and user sync, the
     * tours, the task) builds on a schema the install SQL has not completed.
     *
     * Joomla's own runner (Installer::parseSQLFiles(), the one the install route uses) reads the
     * package's copy: the extension root is pointed at the package's administrator folder for the
     * call and put back after it. The install SQL is re-runnable: it creates what is missing and
     * changes nothing that exists. Joomla's record of the schema is then set as its install route
     * sets it (Installer::setSchemaVersion(), the package's newest update file), so the update route
     * runs no update file over the completed tables.
     *
     * @param Installer $installer The installer running this package.
     *
     * @return bool False when a statement failed. Joomla's runner reports a statement the
     *              database refused to run; one it refused to prepare is reported here.
     * @since 2.0.0
     */
    protected function completeUnfinishedInstall(Installer $installer): bool
    {
        $manifest = $installer->getManifest();
        $root = $installer->getPath('extension_root');

        $installer->setPath(
            'extension_root',
            rtrim((string) $installer->getPath('source'), '/\\') . '/' . trim((string) $manifest->administration->files['folder']),
        );

        try {
            if ($installer->parseSQLFiles($manifest->install->sql) === false) {
                return false;
            }

            // The schema the install SQL made is recorded as Joomla's install route records it
            // (InstallerAdapter::parseQueries()), so Joomla runs no update file over it.
            if ($manifest->update) {
                $installer->setSchemaVersion($manifest->update->schemas, $this->componentExtensionId());
            }

            return true;
        } catch (\RuntimeException $e) {
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');

            return false;
        } finally {
            $installer->setPath('extension_root', $root);
        }
    }

    /**
     * Why the Alfa tables kept in this site's database cannot be reconnected by
     * this package, or null when they can (or when there are none).
     *
     * No schema version among them means tables an earlier Alfa Commerce left
     * behind, from before the version was recorded: they need a clean
     * installation, as the betas before the baseline do. A recorded version other than
     * {@see self::SCHEMA_VERSION} means a database this install SQL does not
     * describe: it would create what is missing and leave every other table in
     * its old shape, so the release that matches it has to be installed instead
     * and updated from there. {@see self::TEST_BUILD_SCHEMA} names no release: there the
     * test build that left the tables is the one to install.
     *
     * @return  string|null  The refusal, in the site's language when it can be.
     * @since   2.0.0
     */
    private function keptDataRefusal(): ?string
    {
        $kept = $this->keptSchema();

        if ($kept['tables'] === 0) {
            return null;
        }

        if ($kept['schema'] === null) {
            return $this->installerText(
                key:      'COM_ALFA_INSTALL_ERROR_KEPT_DATA_UNMARKED',
                fallback: 'Alfa Commerce %1$s requires a clean installation and cannot use the Alfa Commerce tables'
                    . ' an earlier version left in this site\'s database (their names start with %2$s).'
                    . ' Nothing was modified: no file was replaced and no database change was made.'
                    . ' Back up the database, delete those tables, then install %1$s again.',
                values:   [$this->packageVersion, $kept['prefix']],
            );
        }

        if ($kept['schema'] === self::TEST_BUILD_SCHEMA) {
            return $this->installerText(
                key:      'COM_ALFA_INSTALL_ERROR_KEPT_DATA_TEST_BUILD',
                fallback: 'Alfa Commerce %1$s cannot reconnect the Alfa Commerce data kept in this site\'s database:'
                    . ' a test build of 3.0.0 left its tables, at database schema %2$s, which no release has.'
                    . ' Reinstalling does not convert a database.'
                    . ' Nothing was modified: no file was replaced and no database change was made.'
                    . ' Install that test build again to reconnect the data, then update it to %1$s.',
                values:   [$this->packageVersion, $kept['schema']],
            );
        }

        if ($kept['schema'] !== self::SCHEMA_VERSION) {
            return $this->installerText(
                key:      'COM_ALFA_INSTALL_ERROR_KEPT_DATA_SCHEMA',
                fallback: 'Alfa Commerce %1$s cannot reconnect the Alfa Commerce data kept in this site\'s database:'
                    . ' its tables are at database schema %2$s, and this package installs schema %3$s.'
                    . ' Reinstalling does not convert a database.'
                    . ' Nothing was modified: no file was replaced and no database change was made.'
                    . ' Install Alfa Commerce %2$s to reconnect the data, then update it.',
                values:   [$this->packageVersion, $kept['schema'], self::SCHEMA_VERSION],
            );
        }

        return null;
    }

    /**
     * What this site's database keeps of Alfa Commerce: how many Alfa tables it
     * holds (every Alfa table is named with the site's table prefix followed by
     * "alfa_"), and the schema version recorded among them, or null when none is.
     *
     * @return  array{tables: int, schema: string|null, prefix: string}
     * @since   2.0.0
     */
    protected function keptSchema(): array
    {
        $db     = Factory::getContainer()->get('DatabaseDriver');
        $prefix = strtolower($db->getPrefix() . 'alfa_');
        $tables = array_values(array_filter(
            array:    array_map('strtolower', $db->getTableList()),
            callback: static fn (string $table): bool => str_starts_with($table, $prefix),
        ));
        $schema = null;

        if (\in_array(strtolower($db->replacePrefix('#__alfa_meta')), $tables, true)) {
            $value = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('value'))
                    ->from($db->quoteName('#__alfa_meta'))
                    ->where($db->quoteName('name') . ' = ' . $db->quote('schema_version'))
            )->loadResult();
            $schema = $value === null ? null : (string) $value;
        }

        return ['tables' => \count($tables), 'schema' => $schema, 'prefix' => $db->getPrefix() . 'alfa_'];
    }

    /**
     * The Alfa Commerce version currently installed on this site, or null when
     * none is.
     *
     * Read from the manifest on disk rather than from #__extensions: on the
     * discover_install route the files are present with no database row at all,
     * and the files are what this build is about to overwrite. The one reader of
     * it is Service\Setup\AlfaVersion, taken from this package.
     *
     * @return  string|null
     * @since  2.0.0
     */
    protected function installedVersion(): ?string
    {
        self::loadVersionReader();

        return \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion::installed()?->toString();
    }

    /**
     * The Joomla version this refusal is measured against.
     *
     * @return  string
     * @since  2.0.0
     */
    protected function platformVersion(): string
    {
        return JVERSION;
    }

    /**
     * The PHP version this refusal is measured against.
     *
     * @return  string
     * @since  2.0.0
     */
    protected function phpVersion(): string
    {
        return PHP_VERSION;
    }

    /**
     * Whether the PHP this refusal is measured against has the extension loaded.
     *
     * @param   string  $extension  The extension's name as PHP reports it.
     *
     * @return  bool
     * @since  2.0.0
     */
    protected function extensionLoaded(string $extension): bool
    {
        return \extension_loaded(extension: $extension);
    }

    /**
     * The required PHP extensions this PHP lacks, in the order of
     * {@see self::$requiredExtensions}.
     *
     * @return  string[]
     * @since  2.0.0
     */
    private function missingExtensions(): array
    {
        return array_values(array: array_filter(
            array:    $this->requiredExtensions,
            callback: fn (string $extension): bool => !$this->extensionLoaded(extension: $extension),
        ));
    }

    /**
     * The tested Joomla range as people read it: the floor's major and minor
     * followed by "+" ("6.2+"). The range ends before {@see self::$untestedJoomla}.
     *
     * @return  string
     * @since  2.0.0
     */
    private function testedJoomla(): string
    {
        [$major, $minor] = array_pad(explode('.', $this->minimumJoomla), 2, '0');

        return $major . '.' . $minor . '+';
    }

    /**
     * An installer message in the site's language, falling back to English.
     *
     * A clean install has no com_alfa language file on disk when preflight runs,
     * so Text::_() answers with the key itself. A refusal has to be readable in
     * exactly that case, which is the only case a clean-install refusal happens in.
     *
     * @param   string                $key       Language key.
     * @param   string                $fallback  English sprintf pattern used when the key is unresolved.
     * @param   array                 $values    Substituted into whichever pattern is used: words and versions for %s,
     *                                           counts and sizes for %d (%2$d products, %4$d x %5$d), an array of words
     *                                           for a list, joined by the language's separator.
     *
     * @return  string
     * @since  2.0.0
     */
    private function installerText(string $key, string $fallback, array $values): string
    {
        $pattern = Text::_($key);
        $separator = Text::_('COM_ALFA_LIST_SEPARATOR');

        return self::filled(
            pattern:   $pattern === $key ? $fallback : $pattern,
            values:    $values,
            separator: $separator === 'COM_ALFA_LIST_SEPARATOR' ? '; ' : $separator,
        );
    }

    /**
     * A pattern with its values put in, a list among them as its items with a separator between.
     *
     * @param string $pattern The sprintf pattern.
     * @param array $values Its values, an array for a list.
     * @param string $separator What stands between a list's items.
     *
     * @since 3.0.0
     */
    private static function filled(string $pattern, array $values, string $separator): string
    {
        return vsprintf($pattern, array_map(static fn (mixed $value): mixed => \is_array($value) ? implode($separator, $value) : $value, $values));
    }

    /**
     * Say a step that went wrong on the installation page, in the words of {@see self::installerText()}, and write it to
     * the maintenance log in English, whatever language the administrator reads.
     *
     * @param string $key The language key.
     * @param string $fallback The English text, its values numbered.
     * @param array $values The values, an array for a list.
     * @param string $type The message's type and the line's priority: warning or error.
     *
     * @since 3.0.0
     */
    private function sayAndLog(string $key, string $fallback, array $values, string $type): void
    {
        Factory::getApplication()->enqueueMessage($this->installerText(key: $key, fallback: $fallback, values: $values), $type);
        self::maintenanceLog(line: self::filled(pattern: $fallback, values: $values, separator: '; '), priority: $type === 'error' ? \Joomla\CMS\Log\Log::ERROR : \Joomla\CMS\Log\Log::WARNING);
    }

    /**
     * Install-time hook.
     *
     * Order matters: the component's namespace first (the bundled extensions'
     * install scripts use component classes), then libraries (plugins may `use`
     * library classes), then plugins, then modules.
     *
     * @param   object  $parent
     *
     * @return  void
     * @since  1.0.0
     */
    public function install($parent): void
    {
        $this->registerComponentNamespace();
        $this->installLibraries($parent);
        $this->installPlugins($parent, 'install');
        $this->installModules($parent);
    }

    /**
     * Update-time hook.
     *
     * Same order as install(): a library might have been added in this
     * release that a new/updated plugin relies on.
     *
     * @param   object  $parent
     *
     * @return  void
     * @since  1.0.0
     */
    public function update($parent): void
    {
        $this->registerComponentNamespace();
        $this->installLibraries($parent);
        $this->installPlugins($parent, 'update');
        $this->uninstallRemovedPlugins();
        $this->installModules($parent);
    }

    /**
     * Uninstall the plugins the release no longer ships ({@see self::REMOVED_PLUGINS}), each one the site has, through
     * Joomla's installer, so its files, its language files and its row go together. A plugin that refuses is named in a
     * warning and the maintenance log; the shop works without it, since nothing calls it any more, and the next update
     * tries again. It never fails the installation.
     *
     * @return  void
     * @since   3.0.0
     */
    private function uninstallRemovedPlugins(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $failed = [];

        foreach (self::REMOVED_PLUGINS as $group => $elements) {
            foreach ($elements as $element) {
                try {
                    $extensionId = (int) $db->setQuery(
                        $db->getQuery(true)
                            ->select($db->quoteName('extension_id'))
                            ->from($db->quoteName('#__extensions'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                            ->where($db->quoteName('folder') . ' = ' . $db->quote($group))
                            ->where($db->quoteName('element') . ' = ' . $db->quote($element)),
                    )->loadResult();

                    if ($extensionId <= 0) {
                        continue;
                    }

                    // The plugin holds no data (no table, no file outside its folder): its uninstall is this update's
                    // own, so the shop is not told that its data stays, nor sent to Clear Data for it. The gate's method
                    // is one every published release has, as the gate this request loaded may be the one installed.
                    self::loadInstallerGate();
                    \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaInstallerGate::clearedBeforeRemoval(keys: ['plg_' . $group . '_' . $element]);
                    $installer = new Installer();
                    $installer->setDatabase($db);

                    if (!$installer->uninstall('plugin', $extensionId)) {
                        $failed[] = 'plg_' . $group . '_' . $element;

                        continue;
                    }

                    self::maintenanceLog(
                        line: sprintf('Update to %s: the plugin plg_%s_%s, no longer shipped, was uninstalled.', self::SCHEMA_VERSION, $group, $element),
                        priority: \Joomla\CMS\Log\Log::INFO,
                    );
                } catch (\Throwable $e) {
                    $failed[] = 'plg_' . $group . '_' . $element . ' (' . $e->getMessage() . ')';
                }
            }
        }

        if ($failed !== []) {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_REMOVED_PLUGINS_FAILED',
                fallback: 'Alfa Commerce %1$s could not uninstall plugins it no longer ships: %2$s. The shop works without them; uninstall them in System > Manage > Extensions.',
                values:   [$this->packageVersion, $failed],
                type:     'warning',
            );
        }
    }

    /**
     * Make the component's administrator and site classes autoloadable in this request.
     *
     * Joomla adds a newly installed extension's namespace to its autoloader only
     * on a later request, while the bundled extensions are installed in this one
     * and their install scripts use component classes (the standard shipments
     * plugin completes its log table with PluginLogTable). The installer has
     * copied the component's files before it calls install(), update() or
     * postflight(), so the folder is in place.
     *
     * @return  void
     * @since  2.0.0
     */
    private function registerComponentNamespace(): void
    {
        \JLoader::registerNamespace(
            'Alfa\\Component\\Alfa\\Administrator',
            JPATH_ADMINISTRATOR . '/components/com_alfa/src'
        );

        // The site half too: the update names the rules that have not ended by the pricing's own reading of a
        // rule's end (Site\Service\Pricing\ActiveDateCondition).
        \JLoader::registerNamespace(
            'Alfa\\Component\\Alfa\\Site',
            JPATH_SITE . '/components/com_alfa/src'
        );
    }

    /**
     * Uninstall-time hook.
     *
     * The Alfa Commerce language packs go first, through Joomla's installer
     * ({@see self::uninstallLanguagePacks()}): each translates Alfa Commerce and
     * does not outlive it. Then the reverse of install order: remove plugins and
     * modules (they may reference classes from our libraries), then the libraries
     * themselves, then the guided tours, which Joomla does not remove with a
     * component, then the language files earlier versions installed and this one
     * no longer ships ({@see self::removeObsoleteLanguageFilesOnUninstall()}).
     *
     * Every Alfa table and every row in it stays: orders, documents, payments,
     * credit, customers, stock, the catalogue and its translations, and the
     * tables of the bundled plugins. The component declares no uninstall SQL,
     * so neither an uninstall nor the rollback of a failed install can drop
     * them (Joomla runs a manifest's uninstall SQL as that rollback too), and
     * installing the same schema again reconnects the shop to its data
     * ({@see self::preflight()}). Joomla removes its own records of the
     * extension: its row, Options, permissions, admin menu and files.
     *
     * @param   object  $parent
     *
     * @return  void
     * @since  1.0.0
     */
    public function uninstall($parent): void
    {
        $this->registerComponentNamespace();
        $this->uninstallLanguagePacks();
        $this->uninstallPlugins($parent);
        $this->uninstallModules($parent);
        $this->uninstallLibraries($parent);
        $this->removeGuidedTours();
        $this->removeObsoleteLanguageFilesOnUninstall();
    }

    /**
     * Uninstall every Alfa Commerce language pack through Joomla's installer
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\LanguagePacks::uninstallAll()}).
     * Joomla removes each package with its file extensions and every file they list; its own
     * languages and every other extension stay. Each pack is named on the installation page and
     * in the maintenance log, removed or not; a pack Joomla removed but whose files stayed is named
     * as uninstalled with files left, a pack Joomla did not uninstall as not uninstalled, and a pack
     * with no package manifest as not uninstalled for that reason; the log says why, with the files.
     *
     * @return  void
     * @since   2.1.4
     */
    private function uninstallLanguagePacks(): void
    {
        $app = Factory::getApplication();
        $this->packageVersion = $this->ownVersion();

        try {
            $result = \Alfa\Component\Alfa\Administrator\Service\Setup\LanguagePacks::uninstallAll();
        } catch (\Throwable $e) {
            $app->enqueueMessage(
                $this->installerText(
                    key: 'COM_ALFA_UNINSTALL_LANGUAGE_PACKS_ERROR',
                    fallback: 'Alfa Commerce %1$s did not uninstall its language packs, because looking for them failed: %2$s.'
                        . ' Uninstall them in System > Manage > Extensions.',
                    values: [$this->packageVersion, $e->getMessage()],
                ),
                'warning',
            );
            self::maintenanceLog(
                line: sprintf('Uninstall of %s: the language packs were not uninstalled, because looking for them failed: %s', $this->packageVersion, $e->getMessage()),
                priority: \Joomla\CMS\Log\Log::WARNING,
            );

            return;
        }

        $outcomes = [
            'removed' => ['COM_ALFA_UNINSTALL_LANGUAGE_PACKS_REMOVED', 'Alfa Commerce %1$s also uninstalled these language packs,'
                . ' which only work with it: %2$s.', 'message', 'uninstalled the language pack %s', \Joomla\CMS\Log\Log::INFO],
            'files_left' => ['COM_ALFA_UNINSTALL_LANGUAGE_PACKS_FILES_LEFT', 'Alfa Commerce %1$s uninstalled these language packs, but some'
                . ' files could not be removed: %2$s. Remove the remaining files manually. The maintenance log (com_alfa_maintenance.php)'
                . ' lists the files that could not be deleted.', 'warning', 'uninstalled the language pack %s, but files of it stayed',
                \Joomla\CMS\Log\Log::WARNING],
            'failed' => ['COM_ALFA_UNINSTALL_LANGUAGE_PACKS_FAILED', 'Alfa Commerce %1$s could not uninstall these language packs:'
                . ' %2$s. Uninstall them in System > Manage > Extensions.', 'warning', 'could not uninstall the language pack %s',
                \Joomla\CMS\Log\Log::WARNING],
            // A fixed sentence; the maintenance log names each pack and why.
            'no_manifest' => ['COM_ALFA_UNINSTALL_LANGUAGE_PACKS_NO_MANIFEST', 'This language pack does not include a package manifest.',
                'warning', 'could not uninstall the language pack %s', \Joomla\CMS\Log\Log::WARNING],
        ];

        foreach ($outcomes as $outcome => [$key, $fallback, $type, $line, $priority]) {
            if (($result[$outcome] ?? []) === []) {
                continue;
            }

            $app->enqueueMessage(
                $this->installerText(key: $key, fallback: $fallback, values: [$this->packageVersion, implode(separator: ', ', array: $result[$outcome])]),
                $type,
            );

            foreach ($result[$outcome] as $element) {
                $why = implode('; ', $result['reasons'][$element] ?? []);
                self::maintenanceLog(line: sprintf('Uninstall of %s: ' . $line . '%s.', $this->packageVersion, $element, $why === '' ? '' : ': ' . $why), priority: $priority);
            }
        }
    }

    /**
     * Remove the component's guided tours, with their steps and the per-user keys
     * that refer to them. Joomla removes a component's menu items and assets on
     * uninstall, but not the tours it seeded.
     *
     * @return  void
     * @since  2.0.0
     */
    private function removeGuidedTours(): void
    {
        $app = Factory::getApplication();

        try {
            $removed = \Alfa\Component\Alfa\Administrator\Setup\TourSeeder::removeAll();
            $app->enqueueMessage(sprintf('Alfa guided tours removed: %d.', \count($removed)));
        } catch (\Throwable $e) {
            $app->enqueueMessage('The guided tours of Alfa Commerce were not removed: ' . $e->getMessage(), 'warning');
        }
    }

    /**
     * Post-flight: runs after install or update is complete.
     *
     * Execution order (the work of each step is InstallSteps', shared with
     * Clear everything; this script says what each did):
     *  0. recordSchemaVersion()             - the schema the Alfa tables are at.
     *  1. applyDefaultParams()              - seeds / merges component config.
     *     seedDeliveryPlaceMapping()        - fresh installs only.
     *     moveCustomerCancelStatusToRole()  - updates only.
     *     provisionDownloadStore()          - the download store and its Options path.
     *  2. InstallSteps::syncUsers()         - batch-inserts missing users.
     *  3. InstallSteps::syncUsergroups()    - batch-inserts missing groups.
     *  4. InstallSteps::syncLanguageSchema() - the per-language tables.
     *
     * An install that never finished, completed by preflight, runs as an
     * install ({@see self::postflightType()}).
     *
     * Over a Clear everything that did not finish ({@see self::$resetUnfinished})
     * only the shipped records are refreshed (the integrity verdict, the guided
     * tours); every step that writes Alfa data is left to its Run again, which
     * makes the whole schema first.
     *
     * @param   string  $type
     * @param   object  $parent
     *
     * @return  bool
     * @since  1.0.0
     */
    public function postflight($type, $parent): bool
    {
        try {
            return $this->postflightSteps(type: $type, parent: $parent);
        } finally {
            // Last, whatever the steps did.
            $this->resumeRunner();
        }
    }

    /**
     * The steps of {@see self::postflight()}.
     *
     * @param   string  $type    Install route.
     * @param   object  $parent  The installer adapter.
     *
     * @return  bool
     * @since  2.2.0
     */
    private function postflightSteps($type, $parent): bool
    {
        $type = $this->postflightType(type: $type);

        if (!in_array($type, ['install', 'update'], true))
        {
            return true;
        }

        // Every Alfa\Component\Alfa\Administrator\... class autoloads here: install()
        // and update() registered the namespace already, and it is registered again
        // so this method does not depend on them. SyncHelper::syncLanguageSchema()
        // pulls in further helpers (e.g. MultilingualAliasConfig) that a single
        // require_once would miss.
        $this->registerComponentNamespace();

        $syncHelperPath = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/SyncHelper.php';

        if (file_exists($syncHelperPath))
        {
            require_once $syncHelperPath;
        }
        else
        {
            Factory::getApplication()->enqueueMessage('SyncHelper not found at: ' . $syncHelperPath, 'error');
            return false;
        }

        $db  = Factory::getContainer()->get('DatabaseDriver');
        $app = Factory::getApplication();

        // On update, the files earlier versions left in Alfa's own folders and this version no
        // longer ships are removed first, so the integrity check below starts from the result.
        if ($type === 'update')
        {
            $this->removeObsoleteFilesOnUpdate(parent: $parent);
        }

        // On update, what the version before cached is cleaned once: a stored page or card it drew is never
        // served by this version.
        if ($type === 'update')
        {
            $this->cleanCachesOnUpdate();
            $this->clearRetiredNotices();
        }

        // On update, a module's switch that is now a choice keeps a stored Yes or No as the module's own, and a filters
        // module's numbers per group move onto their rows of its sections composer; a setting that goes is dropped
        // where the release no longer declares it: the Options, the product and product list menu items, the modules of
        // the package (a module's cache setting among them, so what the release declares decides whether Joomla caches
        // it).
        if ($type === 'update')
        {
            $this->switchesToChoices();
            $this->moveGroupLengths();
            $this->retireSettings($parent);
        }

        // File integrity is verified online against the signed canonical checksums on the
        // CDN (single source of truth: IntegrityHelper::verifyAgainstOfficial), so there
        // is no local baseline to capture. The verdict is cached for 24h, though, and an
        // update changes the files, so drop the cache here, as the Tools page's Recheck
        // button does, and the next read re-verifies this version cleanly.
        $integrityHelperPath = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/IntegrityHelper.php';

        if (file_exists($integrityHelperPath))
        {
            require_once $integrityHelperPath;

            try
            {
                \Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper::clearVerdictCache();
            }
            catch (\Throwable $e)
            {
                // Non-fatal: a stale cache only delays the re-check by up to 24h.
            }
        }

        // Guided tours: make the DB match the shipped tours/*.json (upsert by uid,
        // stable ids, version-stamped, cheap on updates, see TourSeeder).
        try
        {
            $seederPath = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Setup/TourSeeder.php';

            if (file_exists($seederPath))
            {
                require_once $seederPath;

                $tours = \Alfa\Component\Alfa\Administrator\Setup\TourSeeder::seedAll();

                if ($tours['seeded'] !== [] || $tours['removed'] !== [])
                {
                    Factory::getApplication()->enqueueMessage(
                        'Alfa guided tours: ' . count($tours['seeded']) . ' seeded, ' . count($tours['removed']) . ' removed.',
                    );
                }

                if ($tours['errors'] !== [])
                {
                    Factory::getApplication()->enqueueMessage('Alfa guided tours: ' . implode('; ', $tours['errors']), 'warning');
                }
            }
        }
        catch (\Throwable $e)
        {
            // Non-fatal: the Tools "Reseed tours" action re-runs this on demand.
            Factory::getApplication()->enqueueMessage('Alfa guided tours seeding skipped: ' . $e->getMessage(), 'warning');
        }

        // A Clear everything that has not finished (failed, stopped, or still at work: the installer is
        // never refused) may have left core's schema half made: the new files are in place, and Run again
        // makes the whole schema from this package's install SQL and takes the steps below then.
        if ($this->resetUnfinished)
        {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_RESET_UNFINISHED',
                    fallback: 'Alfa Commerce is in maintenance after an unfinished Clear everything: run it again in Tools > Maintenance.'
                        . ' The installation steps that write Alfa data were left to it.',
                    values:   [],
                ),
                'warning',
            );

            return true;
        }

        // 0. The visibility rules name their fields by number, the columns no code reads are gone, the tables and columns
        //    this release adds are there, then the Alfa tables are at this package's schema: say so among them.
        $keep = $this->showonRulesByNumber();

        if (!$this->discountTagPlaces()) {
            $keep[] = '#__alfa_discounts';
        }

        $this->dropLeftoverColumns(keep: $keep);
        $this->recreateItemLabels();
        $this->createMissingTables();
        $this->addMissingColumns();
        $this->widenColumns();
        $this->exactAlertAddresses();
        $this->giveColumnDefaults();
        $this->inheritVariantSizes();
        $this->keyDiscountUnits();
        $this->addMissingKeys();
        $this->keyPlaceColumns();
        $this->exactPriceValues();
        $this->fillExactLineUnits();
        $this->wideMetaValues();
        $this->migratePriceIndex(type: $type);
        $this->recordSchemaVersion();
        $this->seedPriceWindowsCursor();

        // A discount or a tax scoped to a place reaches every place inside it: the product list's prices are
        // rebuilt once, in the background, and staff are told which rules now reach further.
        if ($type === 'update' && $this->versionBefore !== null && version_compare($this->versionBefore, '2.2.1', '<'))
        {
            $this->owePlaceRulesRebuild();
        }

        // Once, on the update from the line before:
        // The thumbnail box: a side stored below 500 is raised to 500; nothing else is changed or made.
        // The checkout's Address, City and Postcode, as a new shop has them, for a shop that has none of its own,
        // before the language sync names them in every content language.
        // A filters module's colours that still hold an old fixed default are emptied: they take the storefront's. From
        // 3.0.0 on such a colour is there only because staff chose it.
        if ($this->comesFromLineBefore(type: $type))
        {
            $this->raiseThumbnailBox();
            $this->addAddressFields();
            $this->dropOldDefaults();
        }

        // Every SKU in use, once, in the registry the item saves and the REST API read: filled on every update (what
        // is registered already stays), the SKUs held by more than one unit named.
        if ($type === 'update')
        {
            $this->fillSkuRegistry();
        }

        // A webhook's secret kept as it was made is sealed with the site's own secret: no secret is kept readable.
        $this->sealWebhookSecrets();

        // The web cron's key: made when none is kept; nobody sees it, staff make the one they copy on the Background
        // tab of Tools. A failure is said, never a failed install: the web cron refuses every call until a key exists.
        try
        {
            \Alfa\Component\Alfa\Administrator\Service\Task\RunnerCronKey::ensure();
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_CRON_KEY_FAILED',
                fallback: 'Alfa Commerce %1$s could not make the web cron\'s key: %2$s The cron command still runs the background work.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }

        // Core's background work as its handler classes declare it, which the runner's schedules and Background read.
        // A failure is said, never a failed install: core's own work still runs; its schedules wait for the rows.
        try
        {
            \Alfa\Component\Alfa\Administrator\Service\Task\WorkDeclarations::writeCore();
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_WORK_DECLARATIONS_FAILED',
                fallback: 'Alfa Commerce %1$s could not write the background work it declares: %2$s Install the package again.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }

        // The shop's search index: begun for the shop's settings and its job queued.
        $this->beginWordIndex(type: $type);

        // 1. The installed Options (ComponentOptions::defaults()), missing keys only.
        $this->applyDefaultParams(type: $type);

        // 1b. Point the shop's delivery destination at the country field the
        //     install SQL just seeded. Fresh installs only; see the method.
        $this->seedDeliveryPlaceMapping(type: $type);

        // 1b2. A status the Options still name as the one a customer's cancel moves an
        //      order to takes the customer cancel role, and the Options value goes. A new
        //      installation has the role from its install SQL.
        if ($type === 'update')
        {
            $this->moveCustomerCancelStatusToRole();
        }

        // 1c. The download store: its recorded location, the folder, and the
        //     Options path that shows it (a reinstall resets the Options).
        $this->provisionDownloadStore();

        $steps = new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: $db);

        // 2. Bulk-sync users
        try
        {
            $count = $steps->syncUsers();
            $app->enqueueMessage(
                sprintf('Users synced successfully (%d new records).', $count)
            );
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage('Failed to sync users: ' . $e->getMessage(), 'error');
        }

        // 3. Bulk-sync usergroups: each new group's price display is built from the
        //    installed Options (ComponentOptions::defaults()).
        try
        {
            $count = $steps->syncUsergroups();
            $app->enqueueMessage(
                sprintf('Usergroups synced successfully (%d new records).', $count)
            );
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage('Failed to sync usergroups: ' . $e->getMessage(), 'error');
        }

        // 4. Create / update the per-language translation tables, discovered from
        //    the form XML (every field with a multilingual_table attribute).
        //    MultilingualHelper is loaded explicitly; the component autoloader
        //    may not be registered yet at postflight time.
        $multilingualHelperPath = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/MultilingualHelper.php';

        if (file_exists($multilingualHelperPath))
        {
            require_once $multilingualHelperPath;

            try
            {
                $result = $steps->syncLanguageSchema();
                $app->enqueueMessage(
                    sprintf('Language tables synced (%d translatable tables processed).', count($result['tables']))
                );

                if (!empty($result['errors']))
                {
                    $app->enqueueMessage(
                        'Some language tables failed: ' . implode('; ', array_keys($result['errors'])),
                        'warning'
                    );
                }
            }
            catch (\Throwable $e)
            {
                $app->enqueueMessage('Failed to sync language tables: ' . $e->getMessage(), 'error');
            }
        }

        // 4b. The countries and regions list the package carries, applied to the places: every id and every name or
        //     code the shop wrote kept; the names of another content language arrive in the background.
        $this->importPlaces(steps: $steps);

        if ($type === 'update')
        {
            // 4c. The products, categories and manufacturers with no web address in a language where they have a name
            //     get one made from it; an address a record has is never changed.
            $this->fillMissingAddresses();

            // 4d. The products that Products of an unpublished category (Hidden unless the shop chose Shown) hides from
            //     now on, counted once, on the update from the line before; nothing is written.
            if ($this->comesFromLineBefore(type: $type))
            {
                $this->sayUnpublishedCategoryProducts();
            }

            // 5. Thumbnails that are not images: a thumbnail made before the thumbnail rule held could be a copy of
            //    any file the site could read; the update lists what is left, deleting nothing.
            $this->listNonImageFiles();

            // 6. E-mail layout overrides left in a site template: the e-mails read their layouts from the
            //    default administrator template only; the update names the files a site template still holds,
            //    moving nothing.
            $this->listSiteTemplateEmailLayouts();
        }

        // 7. The installed Alfa extensions not known to work with this version: one notification to the administrators
        //    and the maintenance log, never this page.
        $this->reportExtensionCompatibility(type: $type);

        return true;
    }

    /**
     * Name the installed Alfa extensions not known to work with this version
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\ExtensionCompatibility}): those whose manifest declares a
     * range of Alfa Commerce lines that excludes this one ("needs a compatible build") and those that declare none
     * ("compatibility not stated"; nothing is inferred from their own version). One dismissible notification to the
     * administrators, which opens Tools > Extensions, where each one shows its verdict, raised again by an installation
     * that names an extension newly or brings a new line of Alfa Commerce, and one line per extension in the
     * maintenance log (com_alfa_maintenance.php). The installation page says nothing of it. A failure is said,
     * never a failed installation.
     *
     * @param   string  $type  install or update.
     *
     * @return  void
     * @since   2.2.1
     */
    private function reportExtensionCompatibility(string $type): void
    {
        $compatibility = \Alfa\Component\Alfa\Administrator\Service\Setup\ExtensionCompatibility::class;

        try
        {
            $named = $compatibility::notify();
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage('Alfa Commerce could not check which of its extensions are built for this version: '
                . $e->getMessage(), 'warning');

            return;
        }

        foreach ($named as $entry)
        {
            self::maintenanceLog(
                ($type === 'update' ? 'Update to ' : 'Installation of ') . $this->packageVersion . ': ' . $entry['key'] . ' (' . $entry['name'] . ') '
                    . ($entry['verdict'] === $compatibility::NEEDS_BUILD ? 'needs a compatible build' : 'compatibility not stated') . ': ' . $entry['why'] . '.',
                \Joomla\CMS\Log\Log::WARNING,
            );
        }
    }

    /**
     * Whether this is an update from the line before: from {@see self::PREVIOUS_LINE_RELEASE} or an earlier release.
     * The steps a shop takes once on coming to this line ask it ({@see self::postflightSteps()}). It is measured
     * against the last release of the line before, never against this package's own version: a site that holds a build
     * of this line has taken them, whatever that build called itself, and what staff changed since (a thumbnail box
     * made smaller, an address field deleted) stays.
     *
     * @param   string  $type  Install route, as {@see self::postflightType()} gives it.
     *
     * @return  bool
     * @since   3.0.0
     */
    private function comesFromLineBefore(string $type): bool
    {
        return $type === 'update' && $this->versionBefore !== null
            && version_compare($this->versionBefore, self::PREVIOUS_LINE_RELEASE, '<=');
    }

    /**
     * On the update from the line before, a side of the thumbnail box stored below the default, 500, is raised to it
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Media\ThumbnailBoxUpdate::raise()}): a box a site stored while
     * the default was 200 x 200 was kept by every update, so its thumbnails stayed at most 200 pixels. The update
     * writes the two Options only: the thumbnails already made stay as they are, the new ones are made at the new box.
     * A site that stores no box, or 500 or more a side, has nothing raised and no message. A failure is said, never a
     * failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function raiseThumbnailBox(): void
    {
        $app = Factory::getApplication();

        try
        {
            $raised = \Alfa\Component\Alfa\Administrator\Service\Media\ThumbnailBoxUpdate::raise();
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_THUMBNAIL_BOX_FAILED',
                fallback: 'Alfa Commerce %1$s could not check the thumbnail size stored in Options > Media: %2$s If it is below 500 x 500, set it there.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        if ($raised === null)
        {
            return;
        }

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_THUMBNAIL_BOX_RAISED',
            fallback: 'Alfa Commerce %1$s: the thumbnail size stored in Options > Media was %2$d x %3$d, below the default of 500 x 500, and is now %4$d x %5$d. New images get thumbnails of the new size; Tools, Media, Create missing thumbnails makes the smaller thumbnails already made again at it.',
            values:   [$this->packageVersion, $raised['before'][0], $raised['before'][1], $raised['after'][0], $raised['after'][1]],
        ));
    }

    /**
     * On the update from the line before, the checkout's Address, City and Postcode a new shop has are added to a
     * shop that has no field or column of their name ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\AddressFieldsUpdate}):
     * a shop that began on 2.2.0 asked for no delivery address. They are published, so its checkout asks for them from
     * now on; one message names what was added and where staff unpublish it. Nothing added, nothing said. A failure is
     * said, never a failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function addAddressFields(): void
    {
        $app = Factory::getApplication();

        try
        {
            $result = \Alfa\Component\Alfa\Administrator\Service\Setup\AddressFieldsUpdate::addMissing(
                db: Factory::getContainer()->get('DatabaseDriver'),
            );
        }
        catch (\Throwable $e)
        {
            $result = ['added' => [], 'failed' => array_fill_keys(array_keys(\Alfa\Component\Alfa\Administrator\Service\Setup\AddressFieldsUpdate::FIELDS), $e->getMessage())];
        }

        // The fields are named as the shop's administrator reads them: Alfa's words in the language of the installer.
        $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
        $names = static function (array $roles): array
        {
            $english = ['address' => 'Address', 'city' => 'City', 'postcode' => 'Postcode'];
            $named = [];

            foreach ($roles as $role)
            {
                $key = 'COM_ALFA_SYSTEM_FIELD_' . strtoupper($role);
                $text = Text::_($key);
                $named[] = $text === $key ? ($english[$role] ?? $role) : $text;
            }

            return $named;
        };
        $list = function (array $names): string
        {
            $last = array_pop($names);

            return $names === [] ? (string) $last : $this->installerText(
                key:      'COM_ALFA_INSTALL_LIST_AND',
                fallback: '%1$s and %2$s',
                values:   [implode(', ', $names), (string) $last],
            );
        };

        if ($result['added'] !== [])
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_ADDRESS_FIELDS_ADDED',
                fallback: 'Checkout now asks for %2$s: your shop had no field for them, so Alfa Commerce %1$s added them as a new shop has them. If you do not need them, unpublish them in Configuration > Form Fields.',
                values:   [$this->packageVersion, $list($names($result['added']))],
            ));
            self::maintenanceLog(
                line:     sprintf('Update to %s: the checkout fields %s were added as a new shop has them (the shop had no field or column of their name).', self::SCHEMA_VERSION, implode(', ', $result['added'])),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        }

        // One warning a reason, naming the fields it stopped.
        $byReason = [];

        foreach ($result['failed'] as $role => $reason)
        {
            $byReason[$reason][] = $role;
        }

        foreach ($byReason as $reason => $roles)
        {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_ADDRESS_FIELDS_FAILED',
                fallback: 'Alfa Commerce %1$s could not add the checkout fields a new shop has and your shop lacks, %2$s: %3$s If the checkout needs them, add them in Configuration > Form Fields.',
                values:   [$this->packageVersion, $list($names($roles)), (string) $reason],
                type:     'warning',
            );
        }
    }

    /**
     * Seal every webhook secret still kept as it was made (WebhookSecretVault::sealKept()): a webhook signs with its
     * secret only once it is sealed, so one left unsealed sends nothing and says why in Background. Run on every
     * install and update; a secret sealed already stays as it is. A failure (PHP without sodium, a site with no secret
     * of its own) is said, never a failed install.
     *
     * @return  void
     * @since   3.0.0
     */
    private function sealWebhookSecrets(): void
    {
        try
        {
            $db = Factory::getContainer()->get('DatabaseDriver');
            \Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault::sealKept(db: $db);
        }
        catch (\Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretUnavailable)
        {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_WEBHOOK_SECRETS_UNSEALED',
                fallback: 'Alfa Commerce %1$s could not seal the webhooks\' secrets: PHP needs its sodium extension and the site a secret of its own (Global Configuration). Until they are sealed the webhooks send nothing: install the package again once both are there, or make a new secret for each webhook.',
                values:   [$this->packageVersion],
            ), 'warning');
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_WEBHOOK_SECRETS_FAILED',
                fallback: 'Alfa Commerce %1$s could not seal the webhooks\' secrets: %2$s Until they are sealed the webhooks send nothing: install the package again, or make a new secret for each webhook.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * Fill the SKU registry from the catalogue, a range of products at a time (SkuIndex::fill()): each product's own
     * SKU and each combination's, archived included, unless another unit holds the same SKU. Run on every update; a
     * SKU already registered stays as it is. The SKUs held by more than one unit are left out and named, with their
     * products and variants, as the setup checklist names them until each has its own. A failure is said, never a
     * failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function fillSkuRegistry(): void
    {
        $app = Factory::getApplication();

        try
        {
            $filled = \Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex::fill();
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_SKU_REGISTRY_FAILED',
                fallback: 'Alfa Commerce %1$s could not list the SKUs in use: %2$s Run the update again; until then the REST API may not find a product or a variant by its SKU.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        if ($filled['duplicates'] === [])
        {
            return;
        }

        $named = [];

        foreach ($filled['duplicates'] as $sku => $units)
        {
            // Each unit's label is kept as a text's parameter (the product's name in every content language), said
            // here in the language of the one updating.
            $labels = array_map(
                static fn (mixed $unit): string => htmlspecialchars(\Alfa\Component\Alfa\Administrator\Helper\NotificationText::readParameter($unit), ENT_QUOTES, 'UTF-8'),
                $units,
            );
            $named[] = htmlspecialchars((string) $sku, ENT_QUOTES, 'UTF-8') . ' (' . implode(', ', $labels) . ')';
        }

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_SKU_REGISTRY_DUPLICATES',
            fallback: 'Alfa Commerce %1$s: a SKU now names one product or variant. These SKUs are held by more than one, and the REST API cannot find them until each has its own (the setup checklist lists them): %2$s.',
            values:   [$this->packageVersion, $named],
        ), 'warning');
    }

    /**
     * A discount or a tax scoped to a place reaches every place inside it, and when several match, those of
     * the nearer place apply first among the rules scoped to a place (rules with no place keep their order). The price
     * index of the version before was written with the place alone, so every product is marked owed a rebuild and the
     * catalogue job is enqueued (Background). Until it ends, the product list may sort and filter a buyer below a
     * ruled place by the earlier price while the product page and the cart show the new one; the message says so, and
     * names the published rules (not ended, an empty end being open as pricing reads it) scoped to a published place
     * that has a published place inside it: the rules that now reach further, since a place under an unpublished one
     * prices no buyer. A shop whose places are all countries has
     * none; a shop that kept the seeded Larisa under Greece has its Greece-scoped rules named. A failure is said, never
     * a failed update.
     *
     * @return  void
     * @since   2.2.1
     */
    private function owePlaceRulesRebuild(): void
    {
        $app = Factory::getApplication();

        try
        {
            $db = Factory::getContainer()->get('DatabaseDriver');
            // A published rule that has not ended (by the pricing's own reading of its end: an empty end is open),
            // scoped to a published place with a published place inside it.
            $notEnded = (new \Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition())->getNotEndedCondition(endField: 'x.publish_down');
            $reaching = static fn (string $table, string $rule, string $rules): array => array_map('intval', $db->setQuery(
                'SELECT DISTINCT r.' . $db->quoteName($rule) . ' FROM ' . $db->quoteName($table, 'r')
                . ' INNER JOIN ' . $db->quoteName($rules, 'x') . ' ON x.' . $db->quoteName('id') . ' = r.' . $db->quoteName($rule)
                . ' INNER JOIN ' . $db->quoteName('#__alfa_places', 'p') . ' ON p.' . $db->quoteName('id') . ' = r.' . $db->quoteName('place_id')
                . ' INNER JOIN ' . $db->quoteName('#__alfa_places', 'c') . ' ON c.' . $db->quoteName('parent_id') . ' = r.' . $db->quoteName('place_id')
                . ' WHERE r.' . $db->quoteName('place_id') . ' > 0 AND p.' . $db->quoteName('state') . ' = 1 AND c.' . $db->quoteName('state') . ' = 1'
                . ' AND x.' . $db->quoteName('state') . ' = 1 AND ' . $notEnded . ' ORDER BY 1'
            )->loadColumn() ?: []);
            $discounts = $reaching('#__alfa_discount_places', 'discount_id', '#__alfa_discounts');
            $taxes     = $reaching('#__alfa_tax_places', 'tax_id', '#__alfa_taxes');

            \Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager::markAllForRebuild();
            \Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob::enqueue();
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_PLACE_RULES_REBUILD_FAILED',
                fallback: 'Alfa Commerce %1$s could not start the rebuild of the product list\'s prices: %2$s Run Rebuild catalogue projections in Tools, so the product list follows the discounts and taxes that now reach the places inside theirs.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_PLACE_RULES_REBUILD',
            fallback: 'Alfa Commerce %1$s: a discount or a tax scoped to a place now reaches every place inside it, as the shipping taxes already did; the shipping taxes now follow the goods\' order. The product list\'s prices are being rebuilt in the background (Background). Until that ends, for a customer whose place is inside a place with its own discounts or taxes, the product list may sort and filter by the earlier prices, while the product pages and the cart already show the new ones.',
            values:   [$this->packageVersion],
        ));

        if ($discounts !== [] || $taxes !== [])
        {
            $none = $this->installerText(key: 'COM_ALFA_INSTALL_PLACE_RULES_REACH_NONE', fallback: 'none', values: []);

            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_PLACE_RULES_REACH',
                fallback: 'These published rules are scoped to a place that has published places inside it, and now reach those places too: discounts %1$s; taxes %2$s.',
                values:   [
                    $discounts === [] ? $none : '#' . implode(', #', $discounts),
                    $taxes === [] ? $none : '#' . implode(', #', $taxes),
                ],
            ), 'warning');
        }
    }

    /**
     * Apply the countries and regions list the package carries to the shop's places
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport::applyPackage()}): a new shop gets every
     * country, unpublished but for the one a new shop always started with, and no region; a shop that updates has its
     * names moved into the language tables, its places linked to the list by their codes, the names and codes it never
     * changed brought to the list, and the countries the list adds, unpublished. Every content language other than
     * English gets its names in the background, and a new version of the list reaches the regions staff loaded there
     * too.
     * Nothing is deleted, moved, published or hidden, and a name or a code the shop changed stays. One message says
     * what was done; a warning names what was left as the shop has it. The redundant parent key of the places goes
     * first, where the parent and state key is there. The maintenance log keeps the counts and the time taken. A
     * failure is said, never a failed installation: the places are as they were, and the next installation applies the
     * list.
     *
     * @param   \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps  $steps  The installation's steps.
     *
     * @return  void
     * @since   3.0.0
     */
    private function importPlaces(\Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps $steps): void
    {
        $app = Factory::getApplication();
        $db = Factory::getContainer()->get('DatabaseDriver');
        $started = hrtime(true);

        try
        {
            $keys = array_map('strval', array_column($db->setQuery('SHOW KEYS FROM ' . $db->quoteName('#__alfa_places'))->loadAssocList() ?: [], 'Key_name'));

            if (\in_array('idx_parent_id', $keys, true) && \in_array('idx_parent_state', $keys, true))
            {
                $db->setQuery('ALTER TABLE ' . $db->quoteName('#__alfa_places') . ' DROP KEY ' . $db->quoteName('idx_parent_id'))->execute();
            }

            $report = $steps->importPlaces();
        }
        catch (\Throwable $e)
        {
            $this->sayAndLog(
                key:      'COM_ALFA_INSTALL_PLACES_FAILED',
                fallback: 'Alfa Commerce %1$s could not apply the list of countries and regions: %2$s The places are as they were; install Alfa Commerce again.',
                values:   [$this->packageVersion, $e->getMessage()],
                type:     'warning',
            );

            return;
        }

        $milliseconds = (int) round((hrtime(true) - $started) / 1e6);
        $none = $this->installerText(key: 'COM_ALFA_INSTALL_PLACES_NONE', fallback: 'none', values: []);
        $named = static fn (array $names): string => $names === [] ? $none : implode(', ', $names);

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_PLACES_IMPORTED',
            fallback: 'Alfa Commerce %1$s applied the list of countries and regions %2$s: %3$d places linked to the list, %4$d names written, added unpublished: %5$s. %6$d places are the shop\'s own and were not changed. Countries/Regions loads the regions of any country.',
            values:   [$this->packageVersion, $report['version'], $report['linked'], $report['named'], $named(array_values($report['added'])), $report['own']],
        ));

        $left = [];

        if ($report['kept'] !== [])
        {
            $left[] = $this->installerText(
                key:      'COM_ALFA_INSTALL_PLACES_KEPT',
                fallback: 'These places keep the names the shop gave them; the list\'s names were not written over them: %s.',
                values:   [implode(', ', array_map(static fn (int $id, string $name): string => '#' . $id . ' ' . $name, array_keys($report['kept']), $report['kept']))],
            );
        }

        if ($report['retired'] !== [])
        {
            $left[] = $this->installerText(
                key:      'COM_ALFA_INSTALL_PLACES_RETIRED',
                fallback: 'The list no longer has these places; they are kept as they are and marked retired in Countries/Regions: %s.',
                values:   [implode(', ', array_map(static fn (int $id, string $name): string => '#' . $id . ' ' . $name, array_keys($report['retired']), $report['retired']))],
            );
        }

        if ($report['ambiguous'] !== [])
        {
            $left[] = $this->installerText(
                key:      'COM_ALFA_INSTALL_PLACES_AMBIGUOUS',
                fallback: 'More than one place of the shop has the code of these places of the list, so none of them was linked: %s. In Countries/Regions keep one with that code (give the others another code or delete them); the next installation links it.',
                values:   [array_map(static fn (string $key, array $ids): string => $key . ' (#' . implode(', #', $ids) . ')', array_keys($report['ambiguous']), $report['ambiguous'])],
            );
        }

        if ($report['languages'] !== [])
        {
            $left[] = $this->installerText(
                key:      'COM_ALFA_INSTALL_PLACES_LANGUAGES',
                fallback: 'The names of the countries and regions in these languages are downloaded once from cdn.alfacommerce.gr, in the background (Background): %s.',
                values:   [implode(', ', array_map(static fn (string $tag): string => \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::languageTitle(langCode: $tag), $report['languages']))],
            );
        }

        if ($report['regions'] !== [])
        {
            $left[] = $this->installerText(
                key:      'COM_ALFA_INSTALL_PLACES_REGIONS',
                fallback: 'The regions of %s are brought to this version of the list in the background (Background): the regions it adds come unpublished, and the names and codes the shop changed stay.',
                values:   [implode(', ', $report['regions'])],
            );
        }

        if ($left !== [])
        {
            $app->enqueueMessage(implode(' ', $left), 'warning');
        }

        self::maintenanceLog(
            line:     'Installation of ' . $this->packageVersion . ': the list of countries and regions ' . $report['version'] . ' applied: '
                . ($report['converted'] ? 'names moved into the language tables, ' : '') . $report['linked'] . ' places linked, '
                . $report['named'] . ' names written, ' . \count($report['added']) . ' places added, ' . \count($report['kept']) . ' kept as the shop named them, '
                . \count($report['retired']) . ' retired, ' . \count($report['ambiguous']) . ' codes held by more than one place, ' . $report['own']
                . ' places of the shop\'s own (' . $milliseconds . ' ms).',
            priority: \Joomla\CMS\Log\Log::INFO,
        );
    }

    /**
     * Say how many products are hidden from now on because all their categories are unpublished, or inside an
     * unpublished category ({@see \Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy::hiddenByUnpublishedCategories()}):
     * Options > General > Catalog > Products of an unpublished category is Hidden for every shop that did not choose
     * Shown, since an absent Option means Hidden and the update writes none. One line with the count and where the
     * setting is; nothing when there are none, or when the shop chose Shown. A failure is said, never a failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function sayUnpublishedCategoryProducts(): void
    {
        $app = Factory::getApplication();
        $policy = \Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy::class;

        if ((string) (\Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions::stored()[$policy::CATEGORY_RULE_OPTION] ?? '') === $policy::CATEGORY_RULE_SHOWN)
        {
            return;
        }

        try
        {
            $count = $policy::hiddenByUnpublishedCategories(db: Factory::getContainer()->get('DatabaseDriver'));
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_UNPUBLISHED_CATEGORY_PRODUCTS_FAILED',
                fallback: 'Alfa Commerce %1$s could not count the products now hidden because all their categories are unpublished: %2$s Such products are hidden; to show them, Options > General > Catalog > Products of an unpublished category > Shown.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        if ($count === 0)
        {
            return;
        }

        $key = 'COM_ALFA_INSTALL_UNPUBLISHED_CATEGORY_PRODUCTS';
        $line = $app->getLanguage()->hasKey($key)
            ? Text::plural($key, $count, $this->packageVersion)
            : sprintf(
                $count === 1
                    ? 'Alfa Commerce %2$s: %1$d product is now hidden because all its categories are unpublished, or inside an unpublished category. To show it, Options > General > Catalog > Products of an unpublished category > Shown.'
                    : 'Alfa Commerce %2$s: %1$d products are now hidden because all their categories are unpublished, or inside an unpublished category. To show them, Options > General > Catalog > Products of an unpublished category > Shown.',
                $count,
                $this->packageVersion,
            );

        $app->enqueueMessage($line);
    }

    /**
     * Give the products, categories and manufacturers the web addresses (aliases) they are missing
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\MissingAddressesUpdate::fill()}): a record created over
     * the REST API with its names alone had none. Said once, counting the records by kind; nothing is said when every
     * record has its addresses. A failure is said, never a failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function fillMissingAddresses(): void
    {
        $app = Factory::getApplication();

        try
        {
            $filled = \Alfa\Component\Alfa\Administrator\Service\Setup\MissingAddressesUpdate::fill(
                db: Factory::getContainer()->get('DatabaseDriver'),
            );
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_ADDRESSES_FAILED',
                fallback: 'Alfa Commerce %1$s could not give the products, categories and manufacturers that have no web address one made from their name: %2$s Install the package again; until then, saving such a record with its name gives it one.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        // Each kind counted in the shop's words: [the table, the key of its count, its fallback, the singular's].
        $kinds = [
            ['#__alfa_items', 'COM_ALFA_INSTALL_ADDRESSES_PRODUCTS', '%d products', '%d product'],
            ['#__alfa_categories', 'COM_ALFA_INSTALL_ADDRESSES_CATEGORIES', '%d categories', '%d category'],
            ['#__alfa_manufacturers', 'COM_ALFA_INSTALL_ADDRESSES_MANUFACTURERS', '%d manufacturers', '%d manufacturer'],
        ];
        $counted = [];
        $logged = [];

        foreach ($kinds as [$table, $key, $many, $one])
        {
            $count = (int) ($filled[$table] ?? 0);

            if ($count === 0)
            {
                continue;
            }

            $phrase = Text::plural($key, $count);
            $logged[] = sprintf($count === 1 ? $one : $many, $count);
            $counted[] = $phrase === $key ? end($logged) : $phrase;
        }

        if ($counted === [])
        {
            return;
        }

        $last = array_pop($counted);
        $list = $counted === [] ? $last : $this->installerText(
            key:      'COM_ALFA_INSTALL_ADDRESSES_AND',
            fallback: '%1$s and %2$s',
            values:   [implode(', ', $counted), $last],
        );

        self::maintenanceLog(
            line: sprintf('Update to %s: web addresses made from their names for %s.', self::SCHEMA_VERSION, implode(', ', $logged)),
            priority: \Joomla\CMS\Log\Log::INFO,
        );

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_ADDRESSES_FILLED',
            fallback: 'Alfa Commerce %1$s: %2$s had no web address; each now has one made from its name.',
            values:   [$this->packageVersion, $list],
        ));
    }

    /**
     * Say which files a thumbnail copy may have left that are not images
     * ({@see \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::nonImageFiles()}): before the thumbnail rule held,
     * a member of staff or an API client could name any file the site could read as a thumbnail, and a copy of it was
     * published in the save folder. One warning names every file with the media rows that name it, and the media log
     * (com_alfa_media.php) keeps one line per file. Nothing is changed or deleted: staff look at each file and remove
     * it by hand. A failure is said, never a failed update.
     *
     * @return  void
     * @since   2.2.1
     */
    private function listNonImageFiles(): void
    {
        try
        {
            $files = \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::nonImageFiles();
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage('The image folder of Alfa Commerce was not checked for thumbnails that are not images: '
                . $e->getMessage(), 'warning');

            return;
        }

        if ($files === [])
        {
            return;
        }

        $named = [];

        foreach ($files as $file => $rows)
        {
            $named[] = $file . ($rows === [] ? '' : ' (media rows ' . implode(', ', $rows) . ')');
        }

        Factory::getApplication()->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_THUMBNAILS_NOT_IMAGES',
            fallback: 'Alfa Commerce %1$s found files among the product images that are not images: %2$s. Such a file may'
                . ' be a copy of a file of the site that a thumbnail once named, published for anyone to download. Nothing was'
                . ' deleted: look at each file and, if it is not yours to publish, delete it by hand and choose a new'
                . ' thumbnail for the rows named.',
            values:   [$this->packageVersion, $named],
        ), 'warning');

        try
        {
            \Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog::register();

            foreach ($named as $line)
            {
                \Joomla\CMS\Log\Log::add('Update to ' . $this->packageVersion . ': not an image, left for staff to remove: ' . $line,
                    \Joomla\CMS\Log\Log::WARNING, 'com_alfa.media');
            }
        }
        catch (\Throwable)
        {
            // The installation page says it; the log is the second copy.
        }
    }

    /**
     * Name the e-mail layout overrides kept in a site template. Every e-mail reads its layouts
     * from the default administrator template (then the template it inherits from) and the component
     * ({@see \Alfa\Component\Alfa\Administrator\Helper\EmailLayouts}), whatever sends it, so a file under a site
     * template's html/layouts/com_alfa/emails, where an older Manual advised a copy for the e-mails the storefront
     * sends, is not read. One warning names every such file, and the maintenance log (com_alfa_maintenance.php)
     * keeps one line per file. Nothing is moved or deleted: staff copy each file they want to keep into the
     * administrator template. A failure is said, never a failed update.
     *
     * @return  void
     * @since   2.2.1
     */
    private function listSiteTemplateEmailLayouts(): void
    {
        try
        {
            $files = self::siteTemplateEmailLayouts(templates: JPATH_SITE . '/templates');
        }
        catch (\Throwable $e)
        {
            Factory::getApplication()->enqueueMessage('The site templates were not checked for e-mail layout overrides: '
                . $e->getMessage(), 'warning');

            return;
        }

        if ($files === [])
        {
            return;
        }

        Factory::getApplication()->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_EMAIL_LAYOUTS_SITE_TEMPLATE',
            fallback: 'Alfa Commerce %1$s reads the e-mail layout overrides from the default administrator template'
                . ' only. These files in a site template are no longer read: %2$s. Copy each one you want to keep into'
                . ' the same subfolder (order or partials) under %3$s. Nothing was moved or deleted.',
            values:   [$this->packageVersion, array_map(
                static fn (string $file): string => htmlspecialchars($file, ENT_QUOTES, 'UTF-8'),
                $files,
            ), htmlspecialchars(self::administratorEmailLayoutFolder(), ENT_QUOTES, 'UTF-8')],
        ), 'warning');

        foreach ($files as $file)
        {
            self::maintenanceLog('Update to ' . $this->packageVersion . ': an e-mail layout override in a site template,'
                . ' no longer read; move it to the administrator template: ' . $file, \Joomla\CMS\Log\Log::WARNING);
        }
    }

    /**
     * Where an e-mail layout override is read from, relative to the site root: the default administrator
     * template's html/layouts/com_alfa/emails ({@see \Alfa\Component\Alfa\Administrator\Helper\EmailLayouts}),
     * named by that template's own folder. When no default administrator template style can be read, the folder is
     * described in words instead, so the warning still says where to copy.
     *
     * @return  string
     * @since   2.2.1
     */
    private static function administratorEmailLayoutFolder(): string
    {
        try
        {
            $paths = \Alfa\Component\Alfa\Administrator\Helper\EmailLayouts::includePaths();
            $first = (string) ($paths[0] ?? '');

            if (\count($paths) > 1 && str_starts_with($first, JPATH_ADMINISTRATOR . '/templates/'))
            {
                return ltrim(substr($first, \strlen(JPATH_ROOT)), '/') . '/emails';
            }
        }
        catch (\Throwable)
        {
            // Described in words below.
        }

        return 'html/layouts/com_alfa/emails of the default administrator template';
    }

    /**
     * The e-mail layout files under every site template's html/layouts/com_alfa/emails, relative to the site root,
     * sorted. A template without that folder adds nothing.
     *
     * @param   string  $templates  The site templates' folder.
     *
     * @return  string[]
     * @since   2.2.1
     */
    private static function siteTemplateEmailLayouts(string $templates): array
    {
        $files = [];

        foreach (glob($templates . '/*/html/layouts/com_alfa/emails', GLOB_ONLYDIR) ?: [] as $folder)
        {
            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));

            foreach ($walk as $file)
            {
                if ($file->isFile() && strtolower($file->getExtension()) === 'php')
                {
                    $files[] = ltrim(substr($file->getPathname(), \strlen(JPATH_ROOT)), '/');
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The operation postflight performs. An install that never finished, which
     * preflight completed on Joomla's update route, is the install it is: the
     * steps a fresh install takes (the delivery-place mapping) are owed to it.
     * Any other run is what Joomla says it is.
     *
     * @param string $type The installer's operation.
     *
     * @since 2.0.0
     */
    protected function postflightType(string $type): string
    {
        return $this->completingUnfinishedInstall && $type === 'update' ? 'install' : $type;
    }

    // Obsolete-file cleanup (version-keyed, mirrors sql/updates)

    /**
     * Files that earlier versions left inside Alfa Commerce's own folders and that this version
     * does not ship, keyed by the release that first removes them. Joomla copies a release's
     * folders over the old ones but never deletes a file a newer release dropped, so the update
     * removes these ({@see self::removeObsoleteFiles()}). Each path is exact and relative to the
     * site root; each lists the content hashes (PackageHelper::contentHash(), sha256-ws) of the copies
     * a release installed, so a file whose content changed since is kept for the site to check.
     * A release that stops shipping a file adds it under its own version.
     *
     * @var array<string, array<string, string[]>>
     * @since 2.1.1
     */
    public const OBSOLETE_FILES = [
        '3.0.0' => [
            // The Standard methods' product page layouts: core draws every method there (its image, title and
            // description, layout methods.item), and the Standard methods add nothing below it. The copy every
            // earlier release installed (PackageHelper::contentHash()).
            'plugins/alfa-payments/standard/tmpl/default_item_view.php' => ['031d61b4d1714c3dd1a10bed3325a62f31987a41d4dedc422b1e43d1b725d203'],
            'plugins/alfa-shipments/standard/tmpl/default_item_view.php' => ['031d61b4d1714c3dd1a10bed3325a62f31987a41d4dedc422b1e43d1b725d203'],
            // The layout that drew the credit of the Alfa developers on the Dashboard: the Dashboard view adds the
            // credit itself (View/Dashboard/HtmlView.php), so an older template file that still renders the layout
            // draws no second credit. The copy an earlier release installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/layouts/dashboard/credit.php' => ['370f8c35631d91094ada9d700a5b3ca4bdf75f0162fbef32d30a93bdd9445839'],
            // The order builder is one page: its Items tab and its Summary tab's statement became one Items section
            // (default_lines.php), and a line's configuration is the layout cart.line_selection. The copies
            // earlier releases installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/tmpl/cart/default_items.php' => [
                '7a50f5b9ab44059ac470c04d6c75d55e6966cc91e221e6df07161c661de52601',
                '5188c66fcf94f28d0fc5e523246827a31ef6e9531b017fc339fde9fc05a98b2a',
            ],
            'administrator/components/com_alfa/tmpl/cart/default_selection.php' => ['8bfa46369537b53f113a107b10fc4fa52430778d69ce3fc9dff1dcfe1059dc5b'],
            'administrator/components/com_alfa/tmpl/cart/default_statement.php' => [
                'a00c9b565e9326cc40b4ee5dcb58955184cc0d4d835a4a51141fb6dde27d3f98',
                '1973f719187f72909afa7acab951ea8c72a91babe7b03ea50fc44632a52fcb83',
            ],
            // The update files of the releases before the update floor: an update starts from the floor, so Joomla
            // never runs them, and its database check would read their statements. The copy the releases of the
            // floor's line installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/sql/updates/mysql/2.0.0.sql' => ['e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'],
            'administrator/components/com_alfa/sql/updates/mysql/2.0.1.sql' => ['f5142e955d3521c97fe4f56f0fd3abe6a765d23c3ba9b73494f0a54394ff5bad'],
            'administrator/components/com_alfa/sql/updates/mysql/2.1.0.sql' => ['39c90549e75a3ec0821a1e9212cce552594d03a6c00600514519c77d0ac57ead'],
            'administrator/components/com_alfa/sql/updates/mysql/2.1.1.sql' => ['35b8067106bbb07d2486b93cc8468e86a848f74475531838c09b01a73b04dbf1'],
            'administrator/components/com_alfa/sql/updates/mysql/2.1.4.sql' => ['d065d305a6f4968a98bd1bb14a55b6b600547de9529425e0538dbba9a9733981'],
            // Classes of update steps and of an event that nothing uses any more: the update steps belonged to
            // releases before the update floor, and nothing dispatched the event. The copies the releases of the
            // floor's line installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Service/Setup/CollationCheck.php' => [
                'a8bf7e54b56f1785ae85040896f266ae644d11c2eba54d4927c20d2e5d71946c',
                '3f8729df55bdf1a26599156831d163f28c408f27ce8ba87ecd1d47ea425ebb0e',
            ],
            'administrator/components/com_alfa/src/Service/Setup/NotificationKeys.php' => ['b1c5d97a9350e66097103142b5fd9c4db4099f93c191221a86b1d0d3c014c4eb'],
            'administrator/components/com_alfa/src/Service/Setup/ShippingOptionsMigration.php' => [
                '4e22724a1b283b697008d9e4651283248029aaea98b1de5784a5a1749ab56ef2',
                '5aad6436b341706985a002e62492bea5c3a31f248a3112f5c1b03af929961b10',
            ],
            'administrator/components/com_alfa/src/Service/Setup/TemplateLayoutMigration.php' => [
                '663e25cb8844f83f37bb947883656c486e9ad77dbb66859fc8a9724ec3dcc6fc',
                '8f92b4d4af3fa4c4c27eaad09da997037b088e7864ef2855b8610bf60af4bfba',
            ],
            'administrator/components/com_alfa/src/Event/Inventory/InventoryTransferredEvent.php' => ['a34f0233982661d93891628f5dd892ae14f12bfb5d967001c1cd65e596699c94'],
            // Files the package no longer ships, removed from an updated site while they are as an earlier
            // release installed them (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Plugin/TargetedHandlersInterface.php' => ['d38ddb8777a884bdf692b8f56682e495fbd815e1812ec4ecbffdc0522eb91daa'],
            'media/com_alfa/js/libraries/keen-slider.js.gz' => ['7a2685e5e72e1f1f8fa7c6b3019dfb9ff20696e4df520215017752cccb8477d5'],
            // The slider library ships by its minified name, keen-slider.min.js, the name it is registered by. The
            // copy every earlier release installed (PackageHelper::contentHash()).
            'media/com_alfa/js/libraries/keen-slider.js' => ['00038bd5374f1061b08d149290ea5ba547e30835d291c45da772e274b5405cd8'],
            // The jobs and the tasks needing attention that the Tools page listed: the Background screen lists the
            // shop's work, and the Dashboard's tiles say what needs attention. The copies earlier releases installed
            // (PackageHelper::contentHash()).
            'administrator/components/com_alfa/layouts/tasks/attention.php' => [
                '88c024c7ce031991093dfed36bf761d5ea7bfe164ba9f1bcec470f98c65f93f2',
                '07e8f8bd841aff5c6d0c8475911359f79827cee6139bd89779d532d743b4866e',
                'f58c7336ac6a01ba4091f968af66ef657e55dde2f30d360e3ab1a21ddfb3bec3',
            ],
            'administrator/components/com_alfa/layouts/tasks/jobs.php' => [
                'ae9c11b26bc4b91e054e80f6ea15552fc7567668d481e5706ec4f2caab6a92e1',
                '9b17e19c0c1a02e19735fc3bfdb6b0d4d47f8ea66c548825c3725c60879b36a2',
                '662662005784e049be801e505b985c6ae7b623d5543a4f34af478f3e5c2e8c2d',
                'f71e33ac67e3e94bbd742b8b4a73826360c52bfe0b3b4529501476d126b5a33c',
            ],
            // The places a shop was seeded with: the countries and regions come from one list, brought in by the
            // importer (PlaceImport). The copy an earlier release installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Service/Place/PlaceSeed.php' => [
                '2de929fdabdcfd17a5561b12f2d0c4bad52a1a8d96f6861c7d5f9b1f6dc70812',
                '289a367f6ec3a21502b7b314433989516e594145d4e05cd3078ea5e0db2fa63e',
            ],
            // The discount's sale tag: it is one of the product's labels, drawn by the labels' layouts (item.label,
            // item.labels). The copies earlier releases installed (PackageHelper::contentHash()).
            'components/com_alfa/layouts/item/sale_tag.php' => ['19706cb2fc7d65b8dab47cbe735ed56cec6ff01f2b83c3cad0c15963b52b17a2'],
            'components/com_alfa/src/Helper/SaleTag.php' => [
                '440a5a67c30b9d9cb5df0ec1e4fc025569cbf19a08be4025f9c1b6a165e7823e',
                'e6e044a835daab49d95fa0facbcb1f7d571b5cc48f4e8257b801eeed53bee0ae',
                '0d486cc355567c87cf9974cb0d4f7a4e23dc5e00e34ce0e7610bfbce7791b288',
                '2892b2627707874939189683e366bd9046c7842c5908b7b5e68103a4fce8a2c0',
            ],
            // The rule of the category pickers became the one rule of every record picker, RecordPickerPolicy. The
            // copies the releases installed (2.1.1 and 2.1.2, 2.1.4, 2.2.0, 2.2.1), and the copy earlier builds of 2.3.0
            // installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Service/Catalog/CategoryPickerPolicy.php' => [
                '6c79e045be8bb9ae27ef7b03cdbe21ff43a2f2b99b717cd0853f6c2c693c8e1f',
                'c8ef05dfab0667bd30809a852152e5763b1dc16e456da5e1d0abf91a3cd07b43',
                '56a1db79dcce878790b8501bd81856b9aba60fee2c497679b705738684194a1e',
                '2babb01b7407ba44331ca0f43abf861523053e8576dab76d284cf7cf35d1d674',
                '3ea6bed2f4117a370fd5449bdab1a4ed3cfdf26fa07bf07b9a40f0336792a6ca',
            ],
            // Files only earlier builds of 2.3.0 installed, on test sites, that the release does not ship. No published
            // release installed them, so a site updated from one has none of them; where a build left them, the update
            // removes them while they are as that build installed them. The copies those builds installed
            // (PackageHelper::contentHash()).
            //
            // The editor window, its buttons and the shop's cards in a text ({aitem}, {acategory}, {amanufacturer}):
            // Alfa Commerce puts no button on the editors, and an extension that draws the shop's cards in a text
            // loads what a card needs through CardAssets.
            'administrator/components/com_alfa/layouts/editorwindow/bar.php' => ['de75ecef3c7650a303582bc9e7c91667b1ed2cbcc005933f70f3e5b51ab1c769'],
            'administrator/components/com_alfa/layouts/editorwindow/choices.php' => [
                '65c6e24cbce1307c67cc3e1bbc1384213c4ff03857a7a260d8d53a992d9ffd15',
                '96dc2e1db751e2639d0c65960b47e3ba6454c5e83d0224daf4cd89e56137e5a3',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/filters.php' => [
                '1434caf0569008a3d9f27c912c22e467b802612c69d80082f9e8745b7d38d86d',
                '15fe39fc2d70f8298c02a2f95119a90300baff21cfc8565698e95539b2229337',
                '19d05d9d750b43d103de5aba073fd0a4eb9a73549142d186fccfb9ed06aad6b8',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/help.php' => [
                '300edc848db2c4d9aa7a63de1448ce1f29039af12bb0e6799b2df596a6b8a830',
                'e6dcb41f78de3ee25f58b493767625ad47a7574cf84baa1e5cfb2530fdf29333',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/insert.php' => [
                '32b11a44016370b53eee2dbfba8e901c6970048d9ce4557402e2524d9a1ade69',
                '69b6788478b78d44fed3d2de69132af2b4d9f25f13cf49eeaa7cdc24ea1dd653',
                'fc20bcf8f217bf978d281c4f3fc548b4e9ce8aebead6da30f1d45b5dc5f26f8c',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/link.php' => [
                '36fd92b5736fc3cf2ccafbb963c069ca2478c0fd7eb3548a6459884358f09006',
                '5a22e93813f237598cef1e2c7986eb7908cdf148138a3cad5a54bf89fdc8913f',
                'a3eecec2195f14392c560ec5b62042b44b75af043cacc13b0f99d7ef94592ac4',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/segments.php' => [
                '724abc1308b98f922c046a9a5ad1662ccb8264a67b1aa52ac920036a65b2fc8a',
                'f7c90ed469ebbc2178cf41438a77273ffe45bfe19420b58ea8d58e8af72cb302',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/switcher.php' => [
                '7ffee17dbd752bfe267b6c43ba91c80c3f66e7eccaa5b8787c552f107fec2aa3',
                'd6a5690ef9fa03d583940079953e3c8962a59f6115bc75e54fccf8d66c2701b1',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/tabs.php' => [
                '15aec077e6569d63b3d97810185992acac3811fc93936f51b1ab31cf2900b00a',
                '787158f3e2fe40439325650fa6d493f833b2979995e105c7c813f79a8fd65e70',
                '8f2914839e1fae663e7e52a38ace37adb388d1f5378b2b3b9e0843e6fd75a269',
            ],
            'administrator/components/com_alfa/layouts/editorwindow/ticks.php' => [
                '611b60681766e2560a1ebd6bbccb2ae1007832f230ad48a9d473f6be4ed838f5',
                'bc0e10f4fc9f5f48c0eb34b14b3327a2821034c2384ecfa8c6fcbeb031081408',
            ],
            'administrator/components/com_alfa/src/Helper/EditorButtons.php' => [
                '2d0c5852781f2ec4393212d520e197e34604f47bf1d17ec8441b8c8c2c75f8aa',
                '778eb78a959db67c76240652ef1d0d0a0903459fc191ade15a8ce45742333f4d',
                'ae5d96266225a048d313042c0cbede92c3364697c42ba95a225df0df852a4ab9',
                'e9e22c2a78d71af1d514cd4a9be77bf5e07e67bff7cbbda0ba2668bd7d36680d',
            ],
            'administrator/components/com_alfa/src/Helper/EditorModals.php' => [
                '68b16350102f7bd771135ab99a7eeddf1521c024a663a17a25061bb0b561f6de',
                'a486657e95b431b8fed486d1e6393845edd83a151de7dcfb1e34d70896ac182f',
            ],
            'administrator/components/com_alfa/src/Helper/EditorWindow.php' => [
                '22ca74acdac7b0c8350065427d39a350582ee7f95f1ba2caaf06e26ab330ac92',
                'ff7d715e3e2ec2f99194465f69baedea83a0d8df0a09d43e353d9fb7f3cd40bb',
            ],
            'administrator/components/com_alfa/src/Service/Catalog/FilterChoices.php' => [
                '5e3945a934f4ce6b2b2c30de7db833b7edc72c0ac1a3d59aa6c08c835e2b5886',
                '70f30ba9c1630618bb7a15a3fd47620d6c61d4f00fde014cb9f174b983a6186f',
            ],
            'administrator/components/com_alfa/tmpl/itemfields/modal.php' => [
                '1e3a76378d96418df3fb8aecc8ee325d484918027167d8c24cb5f0fd129f385c',
                '24c7d1fdf63662636f8604a3dd185b32dade6a574c627ecfb12c56418af07a63',
                '96985c256ff1a5b77bafe504f3d52f87c0ffeea408ac7141cf83a23a20458fa3',
                'a2c8e2aa02e48ce254b428245cd8828262a4f112f1e9d002ce2cbd4c52aeb003',
                'b022f0eb300adbc7e6cbc5b3c5f17c576b0af2cacd18ff9c8981e25d2351b64d',
                'de09b44b24f4d375384f6aac26c6df7a407d9c35df2049d7e6d3d8738ff041b3',
            ],
            'components/com_alfa/layouts/tokens/acategory.php' => [
                '3143d56a3256f57505bb6a42ae82151a60d7963045dee84e94f8322a59b56d93',
                '7d38a648e6f199defb88ac74f3526c7e1ee928ee80e84da112b83835bf57b0ed',
            ],
            'components/com_alfa/layouts/tokens/acategory_path.php' => ['20e3e31c2cc3c1860de01e93627b67deed5cfd7b7c5d229e0e5d7fd04625420a'],
            'components/com_alfa/layouts/tokens/acategory_products.php' => [
                '3d3bb89a4b7989ce02b1cb8dd3a3daf3785736f30eb92c5316689b6cbb9756ed',
                'd5984fcf79edcfa89a817a81738b08dc1dd90ab16450cac9b256a86673b9b3a3',
            ],
            'components/com_alfa/layouts/tokens/aitem.php' => ['e1f3347782c04844d8b8ddb3da814f988e554a33710f3c59b44b2dfdd5dd88b8'],
            'components/com_alfa/layouts/tokens/aitem_parts.php' => ['0a5721ddd9f2a52532f48bc7a2a4cb2b03f9e00480608f21cfdffeb32eae3b14'],
            'components/com_alfa/layouts/tokens/amanufacturer.php' => ['10fd6b31c0f858fda46f08f26e25d2d8c52be4a172b0e7c17a05d6872fdb626b'],
            'components/com_alfa/layouts/tokens/amanufacturer_products.php' => ['d0bdfd7a7b79487aad743b881cf19cda1b96a79203cdf0856098ea5b2de576ea'],
            'components/com_alfa/src/Service/Catalog/CategoryCards.php' => ['fca378e1a64f204b5f9e58dfb7c5fad193d078336b57a25811a8d7a3069dbb79'],
            'components/com_alfa/src/Service/Catalog/ManufacturerCards.php' => ['13a6bb528248d94bfdd4094080dcfbad10792639c864cc50c1aa9b6dd7f6947b'],
            'components/com_alfa/src/Service/Catalog/ProductCards.php' => [
                '22b2e217432117807ccc452167b0db7a18cf49698373e0ac4be45c782c65a542',
                '776892275349ec5b1b25fd1994a0705129dd2a5866300db5ba001c5aff8f1a8e',
                '80721a95e4b0cac9103f857633db8f34699a3f0f1b0a954a62e12a1d334d994f',
                'a60036a8c6940b00908d476523057b889e607ab9b65860e366b3bd42d5d41cad',
                'e4c608ab9b16d8dca74f750b33ac8094853fb1a75d93bf23f2fd9a67bb2c3dba',
            ],
            'media/com_alfa/css/admin/editor-window.css' => [
                '9d6e674469be8c5a0c6a10098145980f0a19e82bff06a110e28d23cbc2f0ccc3',
                'f6dd1aa8835efcf77a8406339ab811fa7700d7ff4706f070faae8eb34abdaa66',
            ],
            'media/com_alfa/css/admin/editor-window.min.css' => [
                '4151c75d38cd66c0fd1ddd2338ed5c6353b6d152d756150fd3015af250de37b1',
                '819b89efca7fa6b7ff4a594a6992121d5a6a89b3790243c560aec579ca07b331',
            ],
            'media/com_alfa/css/admin/editor-window.min.css.gz' => [
                '8166bd4fd11a484b049a0e2876ea1bbfcc04a45e58fbcd0852e6b21c868c624c',
                'e6d2e6b9cd513ce54894be3378bf285c85fbd94aa6de8c2479a1e8ad866dbcb3',
            ],
            'media/com_alfa/css/site/variables.css' => [
                '1dbc20bbc61d60e7b1b5cb587ea1c468bdb6efdc2088335949e758cc44aced0e',
                'eda4b8a7f6e55486adfa46b354d0ed1adc53ca17fba82232de21665988286356',
                'fc68136b30895b64b94bcf8cc108830de9ef4e7f331eeaa6a580688afd7f1a97',
            ],
            'media/com_alfa/css/site/variables.min.css' => [
                '1412d5b9d0c37de6d0de126673fc4cdc92c3843bf022c6f6c4b96738aa925cec',
                '30bdcccc170feb10745f7fbd5f7364a638723c671ab5f4a8e07a4c7a7e83e93b',
                '75ca10c73b709b1a578064d404e25f714033ff8d867480493ff29e3cd5553285',
            ],
            'media/com_alfa/css/site/variables.min.css.gz' => [
                '78baa4e0951b62862353b78a11412991004f16256c37dcc9bdcaabb21421b8ea',
                'c05fda7e8982ea579fa8095cb03f58aca427620fac5b41fbe165ad3fd0ee7c21',
                'fa04b5e5653dda03f7db6edd1673586cd773a59fc490232e3d19bad71a9f5b30',
            ],
            'media/com_alfa/js/admin/editor-button.js' => ['cf3ab9702243d5d137cf82473cc32689885e91bec7eab56c4d4849a04adb84ea'],
            'media/com_alfa/js/admin/editor-button.min.js' => ['eca9596437aecbd494c4438999de29999a280fe1b63444694600ee6fd60c337e'],
            'media/com_alfa/js/admin/editor-button.min.js.gz' => ['e8f5bea5b8cb21219e7cccd424a975ec60fd00ad76e80fccc47f18b4a656ae43'],
            'media/com_alfa/js/admin/editor-window.js' => [
                '846bca2caf0898ff075a743bd102bf7b56ded7b3b8bae56cad47a1a7d57ddcfd',
                '87cf3d10a018100c968b4a8cf662baa8a5d7566a590be292cdf686ead2a19944',
                '8ca1fde427a6a925290d7066ad721a1d9bcc02f53a6a99e4e73a3ad8915fa8e9',
                'd99961b02776fe69b49de79f8dd39f8a423b69e55f6f0e908e8b60d047703a28',
                'de118a745cde129017c05df509300c4e331fa843fbb0f8e930f310adbebecc0d',
            ],
            'media/com_alfa/js/admin/editor-window.min.js' => [
                '5cd2f8db1d54fa220d64e161a9203949fce422ae683f8fd50f54ae8a353d3f5f',
                '6f1c159b8e93488cfab86698556fecf3ac8688a1d9936b01f3e5e3076ca6652f',
                'a530d8cfe4543373e6d1dc79c84ce943577ca732bc939e5dfd92f702f9052fdf',
                'ba2d76b4674a680bc1b9710ea163bf220821cec1e0f229f935c459e2ae682509',
                'c9a964fe7af77fcac7a234619619b96243413110f2cd7ca6dbe25455a9019b4d',
            ],
            'media/com_alfa/js/admin/editor-window.min.js.gz' => [
                '6134a60a98fa3452cb9b87bf9099217bef7ecb47a53d5b6520c55ca1dfb8d180',
                '624a8d543c5805dc95423388ef972387db414524a05be27143fba5a9be7e7581',
                '7e1f934e7ea7a849713078f72e67c1265e105d38d48638473ab0b22f24f6cf43',
                'a2b544058ec62d64841fdfc1450e99b1065fec49b650ce410ffdf705328a0e8a',
                'e64268d73c77a8fecfbee93b8a231c2019d4b32d3d91daecdb6be6ad40e62693',
            ],
            'media/com_alfa/js/admin/variable-options.js' => ['4c8a32dbb0eb5d55f17a8deca33748f80ca427d096c521f7654e5ce3a5c6d18b'],
            'media/com_alfa/js/admin/variable-options.min.js' => ['8a45d39aa44b4581bb0952d795420dd2a5db47cc5a22ef07eea9166f2eba89ae'],
            'media/com_alfa/js/admin/variable-options.min.js.gz' => ['7e1a62959176ca426941c7e27d61a2dfdb58413c81225f83010bd4d6d6bd6908'],
            // The names of the countries and regions as files, and their note: the names come with the place list
            // through the background sync.
            'administrator/components/com_alfa/files/places/NOTICE.txt' => ['dbd19775dc0fac9f9a9d868904ce3bb5e378c1509e79aeca0772b73d676c97ff'],
            'administrator/components/com_alfa/files/places/names/el.json' => ['f3b15f7aa0bc96ac9310c5740e89eb3f0157c66e4e9b428ab81299eeb931fba6'],
            'administrator/components/com_alfa/files/places/names/en.json' => ['00b3fb0665b86921d135947d03363da83ebf9023b6e6425b0ea5876fa40d4358'],
            'administrator/components/com_alfa/files/places/names/index.html' => ['e1e2d7e16929153c7bc783e348c59ac1b3d6f9b739db026b2ab66e2070ea468e'],
            'administrator/components/com_alfa/layouts/places/note.php' => ['166feb233f5a7469037b48be26e5619a8d45424f5eaaca1809343a82a6e0ebfc'],
            // The predefined labels' form: labels are records, with a screen of their own.
            'administrator/components/com_alfa/forms/label_predefined.xml' => ['671e0e683349a5223eb9aa92c26be19c7fd8d5146162b327ca913fa5cd0839b3'],
            // The Dashboard's price check card: its findings are a tile of the attention card.
            'administrator/components/com_alfa/layouts/card/prices.php' => ['926839f6d621c161bbc4dbae622d36d50ec5e19e62b89c8e363120db844cfafd'],
            // The Background screen's tabs: it is one list, and the outgoing notifications have a screen of their own.
            'administrator/components/com_alfa/tmpl/tasks/default_outbound.php' => ['b39541a61d3192958889377ca7fc5cb850dbceae9e78bebfd5251f39223049e7'],
            'media/com_alfa/js/admin/tasks.js' => ['5a6180ecbff6195d02f099004c04acb533f63256ee28ce96f281979d41bfdd2f'],
            'media/com_alfa/js/admin/tasks.min.js' => ['43b24c432ade0a1aa92b75bc905da3804a9a9b2fb56c170f6a24d591a901f29f'],
            'media/com_alfa/js/admin/tasks.min.js.gz' => ['3690b28c10a07ad99a94fd94683c6c38498f3381c917b324dd55b3b98feb9f9e'],
            // The field that chose the status a customer's cancel moves an order to: that is a role of the status.
            'administrator/components/com_alfa/src/Field/CustomerCancelStatusField.php' => ['58c388a659bba772ce1c373f144dd10f30a4c091ed0b2b64354bc360dbfe434e'],
            // Page sections as types and keys: a section is a text with variables, and the product page's sections
            // come from the records.
            'administrator/components/com_alfa/src/Field/InformationalfieldField.php' => ['c263ec8a7a8d7448fb4af51390c5ee286038d77e524fa17c8384a5c31a3d6da2'],
            'administrator/components/com_alfa/src/Field/SectionkeysField.php' => ['0ccb2718ee4c03ec629e8dc5485ddf424c2d0512bc6868917c46808e3f9b67df'],
            'administrator/components/com_alfa/src/Service/Catalog/PageSectionType.php' => ['d8f1ba91437e275e97ba78ad6ca8347062be5eae88a2e4a3f0060d5640f53faa'],
            'components/com_alfa/layouts/item/section_field.php' => ['3209c1b90ca12e09dba06d5712a0b802cbef4fa5ac4ed2934d274c78b48f4853'],
            // A field's values for the specifications: the shop's variables in texts are drawn by Alfa Commerce
            // ({afield}), and a field's placement is a place of the product page.
            'components/com_alfa/src/Service/Catalog/SpecificationValues.php' => ['03bbadba157a38199e6383b79f2109e7e1cb56e44ab660d342ab11a94879561e'],
            'plugins/alfa-item-fields/choice/tmpl/spec-values.php' => ['ae76ac6ba571cc7b24612ead1814815fb913605a523a03a0e3673fab3860b028'],
            // A list's Batch and Check-in over REST, one class each: one class runs a list's buttons (ApiListActions).
            'administrator/components/com_alfa/src/Service/Api/ApiBatch.php' => ['6a25cea9c6c85ed6cce98112fa402178143b4ce226022a8667475144613a85cb'],
            'administrator/components/com_alfa/src/Service/Api/ApiCheckin.php' => ['aec3d40ec2687baf08b311a8867390bbff6411e3d87a0328799e205c60b89085'],
            // The API routes report as a part of Tools: it is a page of its own.
            'administrator/components/com_alfa/src/View/Tools/_apiroutes.php' => [
                '37d33a1ff456edd29101bd339e264d973987ecc372dfb92589df8ee92ff657cb',
                'beef4d0fa4e6428e35972a4e2cd421fa6ad56782251fb59c249f8e91e4d7e96c',
            ],
            // The webhook deliveries over REST: the API reads the outgoing notifications (v1/alfa/outbound).
            'api/components/com_alfa/src/Model/WebhookdeliveryModel.php' => ['0bfaeb909d083741b3d556b9973b452a2ddcc74d823dc138d431bfea78207c27'],
            'api/components/com_alfa/src/View/Webhookdeliveries/JsonapiView.php' => ['0ababd71d9009598bd828021972645bb9abf08dbdfd8e5ad4964f04c2da2a2a5'],
            // The script of the products list's price window: the price and the stock windows share one, item-window.js.
            'media/com_alfa/js/admin/price-window.js' => ['785a4c67070972da2edb73c7771c1cceee8d41380f1292ab3d8368789e7dd5c3'],
            'media/com_alfa/js/admin/price-window.min.js' => ['e90bf1bf63c21acf13aecfa1cbbd8db883d039eb2b0dce3c20a45ef91b45f4c8'],
            'media/com_alfa/js/admin/price-window.min.js.gz' => ['86abc1936b0f0cb99b7dd889d6bd10c204f1d974f522329410848c53bd657e67'],
            // The style field types and their row: a style setting is Joomla's own field, and Joomla's
            // layoutIncludePath gives it the row with its CSS variables (layouts/cssline).
            'administrator/components/com_alfa/layouts/form/stylefield.php' => ['58171fcc3a9426f923f61486d511385d3b9eff3f1927a704f1e341ff4058793e'],
            'administrator/components/com_alfa/src/Field/StylecolorField.php' => ['c297a094a655c7d71ddd671b089a521b6ad77168873f7b63c8ce375c05b9689d'],
            'administrator/components/com_alfa/src/Field/StylenumberField.php' => ['54728684ce8821a2f3a32f551791270f2a41479c458837edc31cc1081be1bac8'],
            'administrator/components/com_alfa/src/Field/Traits/HasCssVariablesTrait.php' => ['3c6eb49622a535c910f3b1a213768104f56645f1e96998e3efdbd116d1a0715c'],
            // An item field's Values tab: Joomla's subform of the form (itemfield.xml) draws it, so the template of
            // its own, which held the tab's script and posted the list of removed values, goes. The copies the
            // last release and the builds of 2.3.0 installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/tmpl/itemfield/edit_values.php' => [
                '6cf1165779cb1f798584da5e9fe128f13aa6553d36dfa6e4c44aada9577bec88',
                '42226f34150d9a5f15101ea8a565142790e013dc91666dedf7765163a0b170ec',
                '8f25b20d9740602321ca56d76faf8a057c9b5fbcac8ce57d8f4c0dda469a4a42',
            ],
            // Files only earlier builds of 2.3.0 installed. The filters module's group picker of its Per group list:
            // each group's number is in its box on the sections composer's row (decision 7 of 11 Dec).
            'modules/mod_alfa_filters/src/Field/FilterGroupField.php' => ['a86fa16649665a954e16396d80b5c679e0d067c985a411e566282ec608578f81'],
            // The shipping lists' reader and their confirmation layouts: one base serves the shipping and the payment
            // lists (ItemMethods, MethodKind), with the layouts methods/delete_confirm.php and
            // methods/unpublish_confirm.php (decision 1a of 11 Dec). Every copy the history of 2.3.0 holds, oldest
            // first, so a build site is cleaned whichever build it took (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Service/Catalog/ItemShipments.php' => [
                '45ea4a1007c259b99c5ee689b51c52a29b4119a1be79dda6a6598ffb64a6fb77',
                '8077bf85540145ccf5efdb8ac35220997f1146efb8424e348d525fb7e5bcd484',
                'd62df8e48b998d3f76d98fcd6e7ca3fea6b42f5d563a1efc626da086a446147d',
                '03fe967989f4e34b9844633e862090b433fcd9806331f2a2178007ace3bfdec8',
                '1caceddc41f386c31b31b11e56d3dd9fd090e3d7a3e127f0591fbc22ba95de2a',
                '9a32c2e3b76d6480a53f35c76c13db07857d8d9d031bea56cd8677df202630c9',
                '957ad3485c5eabfecac2f09f925345589210f2e8d69433460727bfead92d6b51',
                '907a3e31b479c533c22f6695fa04175534de6a3b6bbcdda9e107de8fd9eef40c',
                '2a4838a870a2e36883567f70603f1ec93270aae5574d6e600650b979332d7edd',
                '6a2c94b7659d3ac44094a9a92fc2da23bdaf8b480570bcb6b495832e381177e0',
                '625f5a33ef85127ae0ff72f4cebc7a064414b12e2a463b750b132ed4b20a8efc',
                'fe9febd3d2fcca80c227be2aac9b9c282873fe003c926caf3cae0c7980d655f3',
                '4a728db88ab170e23f0625b613c678dd958153037261aa63b34954386b3d59cf',
            ],
            'administrator/components/com_alfa/layouts/shipments/delete_confirm.php' => ['9e4de7cf2806bf8f0e8f8d54a399bc3b09b0d2731783cf21f78cc93fe9657925'],
            'administrator/components/com_alfa/layouts/shipments/unpublish_confirm.php' => ['5cecce362c260164b190562590de745555d50970576215f58780d66452eb94ed'],
            // A category's New days and their projection: a product's New until, else the shop's days, decide it now
            // (decision 3 of 11 Dec). Every copy the history of 2.3.0 holds, oldest first
            // (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Service/Catalog/CategoryNewDays.php' => [
                '6060b236f0c7f088ee830cea0ff9c90dc675a837a3fb32b9fc0a0aae072f190d',
                'a475e5f89fde016cf33ece514719e73acfd86b60706b0e5eb1d89798f6402087',
            ],
            'administrator/components/com_alfa/src/Service/Projection/CategoryNewDaysProjection.php' => ['b858a3dcaf51e69aac79fdd9c102ebcd3e68dac961640576c2bbb8888d71617e'],
            // The code field of a page section and of a product's own section: the section's note says its code
            // (RecordnoteField).
            'administrator/components/com_alfa/src/Field/SectioncodeField.php' => [
                'd8a7d176af631166f8d0d1cfa57584abcea6bf03469a6621c30e5e696bd0f25c',
                'a4cefb5286a49a98ba513a68d21376567720a4f95e169150be691d608f4c2965',
                '868db0d4fdc697d727646a6cf19366fb4203c4e69a427be2a8db303036b72c7f',
            ],
            // The related products' table under a version number the release did not keep: 3.0.0.sql makes it.
            // Joomla runs every update file it finds with a newer number, and this one only makes the table when it
            // is missing.
            'administrator/components/com_alfa/sql/updates/mysql/2.2.2.sql' => ['2143dee67a7c8f6ec2f2555ab36fbc9ba94b83feb868fddaaff2cf9586769c9a'],
            // This release's update file under the name 2.3.0, which its test builds had before it was named 3.0.0. Joomla
            // runs 3.0.0.sql on a shop that ran it, and it changes nothing there. The copies of the builds since 4 Dec,
            // oldest first, the last one build 102's.
            'administrator/components/com_alfa/sql/updates/mysql/2.3.0.sql' => [
                'fb33bf68b86ed758c217da90b7d5b9df1dd3a54c24a7a2049a2537dc7ee61bbb',
                'cb4ce431a96215303c3d509a92d8ce03b77fd54fc544e17c98229dd1f9fe28c7',
                '0cd970553760d747e1db88f5c4b610fb05ef4aca8df82c950c2c538b6f3779b0',
                '909c2140bf404dbea809428c7ea6078aef0a16212ed4090ea002113349fbbc64',
                '5b44d76aa8f30883c52baf8787c1cd19dee2a2037ffef5b291b3ed7aafd4d801',
                'cffd890fd91b873f1221296cd58f80221e60ea0a7930cf8093b6e3dd59f1275e',
                'a12f2d776e54e29ee7ead61a8f4adbcdfb2cd8b7d7bdf87d335cedafa5b81197',
                'b8744de650c0b8fe66538c74c5c89553e52a928ff06f4fe9daeeb222f9af3963',
                '7376fa8fb5019e5affc9c42f3f9b2b5afcd5e437bc631c5733353d6a45fb3079',
                'a7fd8a3b6c803cf698619ce76b2fdb0a9062ba65fd1c6a46452c9b788a588dfc',
                '83984c34be76ab4de79998bf239285a7bde49d0f655952a27d4277858cee7f5b',
                'a5b6d1e74c0c94da3417b669756b74057328d12effbacd9f6bd951d4371f42e9',
                'cec754b2169ec2bb2951d915172ecdb382ec96a1ec9c7b46c041c2c5a12a21cc',
            ],
            // The order money field's own layout: the decimal field's layout draws it (form/field/decimal.php), with
            // the step of the order's currency. The one copy every release since 2.0.0 and every build of 2.3.0
            // installed (PackageHelper::contentHash()).
            'administrator/components/com_alfa/layouts/form/field/ordermoney.php' => ['2b06e495e668d091bc787316ffb577539fa719a3852b46023581aa1585da2e2c'],
            // The page section form's own count of the products a section reaches, its field and its layout: the
            // toolbar's Reach lists them. Both copies of each that builds of 2.3.0 installed.
            'administrator/components/com_alfa/layouts/pagesection/reach.php' => [
                '03b0b98ed79710a739d26e4848ae4ac3b4e21cd89c034c5a23035ea24c258b7c',
                '2cadd663caeebee73b384b406ed71135e9e2371f96449648f6e17545d87f5667',
            ],
            'administrator/components/com_alfa/src/Field/SectionreachField.php' => [
                '5e3b56d83a764c5dd6b78768265e1b9671205023dc50bb5ca5a17238b7b1640d',
                '2c0def29801b5d6c789a27f760ee4e5c35785b9e8d3d13e956bfad3b168689a7',
            ],
            // What a save lays back from the record, its dates alone: every value now (StoredValues). Both copies that
            // builds of 3.0.0 installed, oldest first (PackageHelper::contentHash()).
            'administrator/components/com_alfa/src/Helper/StoredDates.php' => [
                '79e11d08fe67fd2211b56ff072bdc272c188f162090ea6542367989ffb6d9623',
                'f7cff2bffd676bdaf2ce1a35053f8a5859eb77a4829d32cae57fbbce3fbf6b58',
            ],
            // The checkout fields list's own popup for a delete: one popup serves every list (DeleteButton). The copy
            // every release since 2.0.0 installed, then the one builds of 3.0.0 did (PackageHelper::contentHash()).
            'administrator/components/com_alfa/tmpl/formfields/default_delete_body.php' => [
                '9fd13075ba231f11950b989fd9b3d71b466d55dfaabac088ebc4098e5953ec43',
                '5c9f0d09cfa1519bcbafc59b3e70d45f813f72651e2749e0f6255094663413ef',
            ],
        ],
    ];

    /**
     * The folders that held only files of {@see self::OBSOLETE_FILES}, deepest first. One is
     * removed only when this update emptied it ({@see self::removeObsoleteFiles()}).
     *
     * @var array<string, string[]>
     * @since 2.1.1
     */
    public const OBSOLETE_FOLDERS = [
        '3.0.0' => [
            // Folders only earlier builds of 2.3.0 made.
            'administrator/components/com_alfa/files/places/names',
            'administrator/components/com_alfa/layouts/editorwindow',
            'api/components/com_alfa/src/View/Webhookdeliveries',
        ],
    ];

    /**
     * The element of a language pack's file extension, up to its language tag: each pack installs
     * its files through one, files_alfacommerce_<tag>, inside the package pkg_alfacommerce_<tag>.
     *
     * @var string
     * @since 2.1.1
     */
    private const LANGUAGE_PACK_FILES = 'files_alfacommerce_';

    /**
     * Language files a release stopped shipping, keyed by that release. Alfa Commerce ships
     * English only, and every other language is a separate language pack. Each exact path,
     * relative to the site root, maps to the sha256 of the file's exact bytes as the last release
     * that shipped it installed it. They are removed on the update from a version below that release,
     * where no language pack can be installed yet, and on uninstall; a path an installed language
     * pack lists and a file whose bytes differ are never removed, and no language folder is
     * ({@see self::removeObsoleteFiles()}).
     *
     * @var array<string, array<string, string>>
     * @since 2.1.1
     */
    public const OBSOLETE_LANGUAGE_FILES = [];

    /**
     * Remove the files of {@see self::OBSOLETE_FILES} that are on this site, then the folders of
     * {@see self::OBSOLETE_FOLDERS} that this leaves empty.
     *
     * A path is used only when it is exact ({@see self::obsoletePathAllowed()}) and this package
     * does not install it. A file is removed only when it is a regular file, not a link, and its
     * content is one a release installed; a file with other content is kept and named. A folder is
     * removed only when this run removed something inside it and it is now empty, and never when
     * it is a link. Nothing else is touched.
     *
     * Language files follow the same steps with their own rules: they are the entries of
     * {@see self::OBSOLETE_LANGUAGE_FILES} and no others (each caller takes them from it,
     * {@see self::obsoleteSince()}), a path an installed language pack lists is never touched, and a
     * file is removed only when its exact bytes are the ones listed. Their folders are Joomla's and
     * stay.
     *
     * @param string $root The site root, no trailing slash.
     * @param string[] $shipped The site-relative paths this package installs.
     * @param array<string, array<string, string[]>> $files The obsolete files, as {@see self::OBSOLETE_FILES}.
     * @param array<string, string[]> $folders The obsolete folders, as {@see self::OBSOLETE_FOLDERS}.
     * @param array<string, string> $languageFiles The obsolete language files of this run, taken from {@see self::OBSOLETE_LANGUAGE_FILES}: path => sha256 of the exact bytes.
     * @param string[] $owned The paths installed language packs list (a folder with a trailing slash), never touched.
     *
     * @return array{removed: string[], folders: string[], kept: string[], failed: string[], shipped: string[], languageKept: string[], languageFailed: string[], owned: string[]}
     *
     * @since 2.1.1
     */
    protected function removeObsoleteFiles(
        string $root,
        array $shipped,
        array $files = self::OBSOLETE_FILES,
        array $folders = self::OBSOLETE_FOLDERS,
        array $languageFiles = [],
        array $owned = [],
    ): array {
        $shipped = array_flip($shipped);
        $result = ['removed' => [], 'folders' => [], 'kept' => [], 'failed' => [], 'shipped' => [], 'languageKept' => [], 'languageFailed' => [], 'owned' => []];
        $emptied = [];

        foreach ($files as $release) {
            foreach ($release as $rel => $hashes) {
                $rel = (string) $rel;
                $abs = $root . '/' . $rel;

                if (!self::obsoletePathAllowed(rel: $rel) || is_link($abs) || !is_file($abs)) {
                    continue;
                }

                if (isset($shipped[$rel])) {
                    $result['shipped'][] = $rel;

                    continue;
                }

                $hash = \Alfa\Component\Alfa\Administrator\Helper\PackageHelper::contentHash(path: $abs);

                if ($hash === false || !\in_array($hash, (array) $hashes, true)) {
                    $result['kept'][] = $rel;

                    continue;
                }

                if (@unlink($abs)) {
                    $result['removed'][] = $rel;
                    $emptied[\dirname($rel)] = true;
                } else {
                    $result['failed'][] = $rel;
                }
            }
        }

        foreach ($languageFiles as $rel => $sha256) {
            $rel = (string) $rel;
            $abs = $root . '/' . $rel;

            if (is_link($abs) || !is_file($abs)) {
                continue;
            }

            if (self::listedByLanguagePack(rel: $rel, owned: $owned)) {
                $result['owned'][] = $rel;

                continue;
            }

            $hash = @hash_file('sha256', $abs);

            if ($hash === false || !hash_equals((string) $sha256, $hash)) {
                $result['languageKept'][] = $rel;

                continue;
            }

            if (@unlink($abs)) {
                $result['removed'][] = $rel;
            } else {
                $result['languageFailed'][] = $rel;
            }
        }

        foreach ($folders as $release) {
            foreach ($release as $rel) {
                $rel = (string) $rel;
                $abs = $root . '/' . $rel;

                if (
                    !isset($emptied[$rel])
                    || !self::obsoletePathAllowed(rel: $rel)
                    || is_link($abs)
                    || !is_dir($abs)
                    || array_diff((array) scandir($abs), ['.', '..']) !== []
                ) {
                    continue;
                }

                if (@rmdir($abs)) {
                    $result['folders'][] = $rel;
                    $emptied[\dirname($rel)] = true;
                } else {
                    $result['failed'][] = $rel . '/';
                }
            }
        }

        return $result;
    }

    /**
     * Whether an obsolete-file entry may be used: an exact path relative to the site root (no
     * wildcard, no "." or ".." segment), inside an extension folder, and not a language pack's
     * file or folder (language/<tag>/ for a tag other than en-GB), which belongs to the site.
     *
     * @param string $rel The entry.
     *
     * @since 2.1.1
     */
    private static function obsoletePathAllowed(string $rel): bool
    {
        return strpbrk($rel, '*?[]{}\\') === false
            && preg_match('#(^|/)\.{1,2}(/|$)#', $rel) !== 1
            && preg_match('#(^|/)language/(?!en-GB(/|$))[^/]+(/|$)#', $rel) !== 1
            && preg_match('#^(?:(?:administrator/|api/)?components/[^/]+|media/[^/]+|modules/[^/]+|plugins/[^/]+/[^/]+)/.+#', $rel) === 1;
    }

    /**
     * The entries of the releases newer than a version, merged: on an update, what the releases
     * after the version it starts from dropped; on uninstall, every release's.
     *
     * @param array<string, array> $byRelease Entries keyed by release, as {@see self::OBSOLETE_LANGUAGE_FILES}.
     * @param string|null $from The version installed before, or null for every release.
     *
     * @since 2.1.1
     */
    private static function obsoleteSince(array $byRelease, ?string $from): array
    {
        $entries = [];

        foreach ($byRelease as $release => $listed) {
            if ($from === null || \Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion::of(version: (string) $release)->isNewerThan(other: $from)) {
                $entries = [...$entries, ...$listed];
            }
        }

        return $entries;
    }

    /**
     * Whether an installed language pack lists a path: the path itself, or a folder holding it.
     *
     * @param string $rel A site-relative path.
     * @param string[] $owned The paths installed language packs list, as {@see self::languagePackFiles()}.
     *
     * @since 2.1.1
     */
    private static function listedByLanguagePack(string $rel, array $owned): bool
    {
        foreach ($owned as $listed) {
            if ($listed === $rel || (str_ends_with($listed, '/') && str_starts_with($rel, $listed))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The site-relative paths the installed language packs list ({@see self::LANGUAGE_PACK_FILES}):
     * each file as it is, each folder with a trailing slash. Null when one of their manifests
     * cannot be read: the cleanup then removes no language file.
     *
     * @return string[]|null
     *
     * @since 2.1.1
     */
    private function languagePackFiles(): ?array
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $elements = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('element'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('file'))
                    ->where($db->quoteName('element') . ' LIKE ' . $db->quote($db->escape(self::LANGUAGE_PACK_FILES, true) . '%')),
            )->loadColumn();
        } catch (\Throwable) {
            return null;
        }

        $owned = [];

        foreach ($elements as $element) {
            $listed = self::manifestFiles(path: JPATH_MANIFESTS . '/files/' . $element . '.xml');

            if ($listed === null) {
                return null;
            }

            $owned = [...$owned, ...$listed];
        }

        return $owned;
    }

    /**
     * The site-relative paths a file extension's manifest lists, as Joomla installs them: each
     * filename and each folder of its fileset under the target of its files element.
     *
     * @param string $path The manifest.
     *
     * @return string[]|null Null when the manifest cannot be read.
     *
     * @since 2.1.1
     */
    private static function manifestFiles(string $path): ?array
    {
        $xml = is_file($path) ? @simplexml_load_file($path) : false;

        if ($xml === false) {
            return null;
        }

        $listed = [];

        foreach ($xml->fileset->files ?? [] as $files) {
            $target = trim((string) $files['target'], '/');
            $prefix = $target === '' ? '' : $target . '/';

            foreach ($files->filename ?? [] as $name) {
                $listed[] = $prefix . trim((string) $name, '/');
            }

            foreach ($files->folder ?? [] as $name) {
                $listed[] = $prefix . trim((string) $name, '/') . '/';
            }
        }

        return $listed;
    }

    /**
     * On update: remove what earlier versions left in Alfa Commerce's folders
     * ({@see self::removeObsoleteFiles()}) and name every removal on the installation page and
     * in the maintenance log (com_alfa_maintenance.php). When the package's own file list cannot
     * be read, nothing is removed. The language files of {@see self::OBSOLETE_LANGUAGE_FILES} go
     * only on the update from below the release that dropped them, where no language pack can be
     * installed yet, and only when the files installed language packs list could be read.
     *
     * @param object $parent The installer adapter.
     *
     * @since 2.1.1
     */
    private function removeObsoleteFilesOnUpdate($parent): void
    {
        try {
            $shipped = array_keys(\Alfa\Component\Alfa\Administrator\Helper\PackageHelper::enumerateFromPackage(
                packageRoot: $parent->getParent()->getPath('source'),
            ));
        } catch (\Throwable $e) {
            $this->reportObsoleteFiles(result: null, problem: $e->getMessage());

            return;
        }

        $owned = $this->versionBefore === null ? [] : $this->languagePackFiles();
        $language = $this->versionBefore !== null && $owned !== null;

        $this->reportObsoleteFiles(
            result: $this->removeObsoleteFiles(
                root:            JPATH_ROOT,
                shipped:         $shipped,
                languageFiles:   $language ? self::obsoleteSince(byRelease: self::OBSOLETE_LANGUAGE_FILES, from: $this->versionBefore) : [],
                owned:           $owned ?? [],
            ),
            languageProblem: $owned === null ? 'the files installed language packs list could not be read' : '',
        );
    }

    /**
     * On uninstall: remove the language files earlier versions installed and later ones stopped
     * shipping ({@see self::OBSOLETE_LANGUAGE_FILES}), so none stays behind as an orphan of Alfa
     * Commerce. A path an installed language pack lists and a file whose bytes changed are never
     * removed; every outcome is named, as on update.
     *
     * @since 2.1.1
     */
    private function removeObsoleteLanguageFilesOnUninstall(): void
    {
        $this->packageVersion = $this->ownVersion();
        $owned = $this->languagePackFiles();

        $this->reportObsoleteFiles(
            result: $this->removeObsoleteFiles(
                root:            JPATH_ROOT,
                shipped:         [],
                files:           [],
                folders:         [],
                languageFiles:   $owned === null ? [] : self::obsoleteSince(byRelease: self::OBSOLETE_LANGUAGE_FILES, from: null),
                owned:           $owned ?? [],
            ),
            route: 'uninstall',
            languageProblem: $owned === null ? 'the files installed language packs list could not be read' : '',
        );
    }

    /**
     * Write one line to the maintenance log (com_alfa_maintenance.php). The installation page says the
     * same; the log is the second copy, so a failure to write it is not said.
     *
     * @param string $line The line.
     * @param int $priority Its Log priority.
     *
     * @since 2.1.4
     */
    private static function maintenanceLog(string $line, int $priority): void
    {
        try {
            \Joomla\CMS\Log\Log::addLogger(['text_file' => 'com_alfa_maintenance.php'], \Joomla\CMS\Log\Log::ALL, ['com_alfa.maintenance']);
            \Joomla\CMS\Log\Log::add($line, $priority, 'com_alfa.maintenance');
        } catch (\Throwable) {
            // The installation page says it; the log is the second copy.
        }
    }

    /**
     * Say what {@see self::removeObsoleteFiles()} did: one message per outcome, naming every path,
     * and one maintenance log line per path.
     *
     * @param array|null $result Its result, or null when nothing was attempted.
     * @param string $problem Why nothing was attempted.
     * @param string $route The installer route the removal ran on: install, update or uninstall.
     * @param string $languageProblem Why no language file was attempted, or ''.
     *
     * @since 2.1.1
     */
    protected function reportObsoleteFiles(?array $result, string $problem = '', string $route = 'update', string $languageProblem = ''): void
    {
        $app = Factory::getApplication();
        $log = static fn (string $line, int $priority) => self::maintenanceLog(line: $line, priority: $priority);
        $version = $this->packageVersion;
        $prefix = sprintf(['uninstall' => 'Uninstall of %s', 'install' => 'Install of %s'][$route] ?? 'Update to %s', $version);

        if ($result === null) {
            $app->enqueueMessage(
                $this->installerText(
                    key:      'COM_ALFA_INSTALL_OBSOLETE_UNREAD',
                    fallback: 'Alfa Commerce %1$s removed none of the files earlier versions left in its folders: it could not read'
                        . ' which files this package installs (%2$s). Tools > Security lists any that remain.',
                    values:   [$version, $problem],
                ),
                'warning',
            );
            $log(sprintf('Update to %s: no obsolete file was removed: %s', $version, $problem), \Joomla\CMS\Log\Log::WARNING);

            return;
        }

        $outcomes = [
            'removed' => ['COM_ALFA_INSTALL_OBSOLETE_REMOVED', 'Alfa Commerce %1$s removed these files, which an earlier version'
                . ' left in its folders and this version no longer ships: %2$s.', 'message', 'removed %s: left by an earlier version,'
                . ' not shipped by this one', \Joomla\CMS\Log\Log::INFO],
            'folders' => ['COM_ALFA_INSTALL_OBSOLETE_FOLDERS', 'Alfa Commerce %1$s also removed the folders those files leave'
                . ' empty: %2$s.', 'message', 'removed the empty folder %s', \Joomla\CMS\Log\Log::INFO],
            'kept' => ['COM_ALFA_INSTALL_OBSOLETE_KEPT', 'Alfa Commerce %1$s kept these files, which an earlier version left in'
                . ' its folders and this version no longer ships: their content is not what a release installed, so they stay'
                . ' for you to check in Tools > Security: %2$s.', 'warning', 'kept %s: its content is not one a release installed',
                \Joomla\CMS\Log\Log::WARNING],
            'failed' => ['COM_ALFA_INSTALL_OBSOLETE_FAILED', 'Alfa Commerce %1$s could not remove these files, which an earlier'
                . ' version left in its folders and this version no longer ships: %2$s. Remove them by hand; Tools > Security'
                . ' lists them until they are gone.', 'warning', 'could not remove %s', \Joomla\CMS\Log\Log::WARNING],
            // Language files: Tools > Security never lists them (a language pack's files are allowed there).
            'languageKept' => ['COM_ALFA_INSTALL_OBSOLETE_LANGUAGE_KEPT', 'Alfa Commerce %1$s kept these language files, which an'
                . ' earlier version installed and this version no longer ships: their content is not what that version installed,'
                . ' so they may be yours. Remove them by hand if you do not need them: %2$s.', 'warning',
                'kept %s: its bytes are not the ones the release that shipped it installed', \Joomla\CMS\Log\Log::WARNING],
            'languageFailed' => ['COM_ALFA_INSTALL_OBSOLETE_LANGUAGE_FAILED', 'Alfa Commerce %1$s could not remove these language'
                . ' files, which an earlier version installed and this version no longer ships: %2$s. Remove them by hand.',
                'warning', 'could not remove %s', \Joomla\CMS\Log\Log::WARNING],
        ];

        foreach ($outcomes as $outcome => [$key, $fallback, $type, $line, $priority]) {
            $paths = $result[$outcome] ?? [];

            if ($paths === []) {
                continue;
            }

            $app->enqueueMessage(
                $this->installerText(key: $key, fallback: $fallback, values: [$version, implode(separator: ', ', array: $paths)]),
                $type,
            );

            foreach ($paths as $rel) {
                $log($prefix . ': ' . sprintf($line, $rel) . '.', $priority);
            }
        }

        foreach ($result['shipped'] ?? [] as $rel) {
            $log(sprintf('%s: %s is listed as obsolete, but this package installs it: left in place.', $prefix, $rel), \Joomla\CMS\Log\Log::WARNING);
        }

        foreach ($result['owned'] ?? [] as $rel) {
            $log(sprintf('%s: %s is a file of an installed language pack: left in place.', $prefix, $rel), \Joomla\CMS\Log\Log::INFO);
        }

        if ($languageProblem !== '') {
            $log(sprintf('%s: no obsolete language file was removed: %s.', $prefix, $languageProblem), \Joomla\CMS\Log\Log::WARNING);
        }
    }

    /**
     * Clean each of {@see self::UPDATE_CACHE_GROUPS} once, through Joomla's cache API, so whatever storage the site
     * configured is cleaned. A group that cannot be cleaned is written to the maintenance log and the update goes on:
     * its entries expire on their own.
     *
     * @return  void
     * @since   2.2.0
     */
    private function cleanCachesOnUpdate(): void
    {
        foreach (self::UPDATE_CACHE_GROUPS as $group) {
            try {
                $cleaned = Factory::getContainer()
                    ->get(\Joomla\CMS\Cache\CacheControllerFactoryInterface::class)
                    ->createCacheController('callback', ['defaultgroup' => $group])
                    ->cache
                    ->clean($group);
            } catch (\Throwable $e) {
                $cleaned = false;
                self::maintenanceLog(line: sprintf('Update to %s: the cache group %s could not be cleaned: %s', self::SCHEMA_VERSION, $group, $e->getMessage()), priority: \Joomla\CMS\Log\Log::WARNING);

                continue;
            }

            if ($cleaned === false) {
                self::maintenanceLog(line: sprintf('Update to %s: the cache group %s could not be cleaned.', self::SCHEMA_VERSION, $group), priority: \Joomla\CMS\Log\Log::WARNING);
            }
        }
    }

    /**
     * Drop each setting of {@see self::RETIRED_SETTINGS} from every row of its place where the release being installed
     * no longer declares it: the component's Options against config.xml, the product and product list menu items
     * against their view's default.xml, each module of the package against its manifest. A key still declared stays,
     * so a setting is dropped in the release that takes its field away and never before; the other settings of a row
     * are not touched, and a row of no such key, or of settings that cannot be read, is not written. The filters and the
     * search modules declared Joomla's cache setting until 3.0.0 (Use Global by default), and with the site's cache on
     * Joomla kept one copy of each and showed it on every page; a module saved before keeps "cache" and "cache_time",
     * and the search module "cachemode", until this step drops them. The files are read from the package being
     * installed (on a site already installed, from where Joomla laid them). The maintenance log names the place and how
     * many rows, never a value; a failure is written there and the update goes on.
     *
     * @param   mixed  $parent  The installer adapter providing the package manifest.
     *
     * @return  void
     * @since   3.0.0
     */
    private function retireSettings($parent): void
    {
        try
        {
            $source  = rtrim((string) $parent->getParent()->getPath('source'), '/');
            $db      = Factory::getContainer()->get('DatabaseDriver');
            // A file of the package as the package lays it, else as Joomla laid it on a site.
            $file    = static function (array $paths) use ($source): ?\SimpleXMLElement {
                foreach ($paths as $path)
                {
                    $xml = is_file($source . '/' . $path) ? @simplexml_load_file($source . '/' . $path) : false;

                    if ($xml !== false)
                    {
                        return $xml;
                    }
                }

                return null;
            };
            $declared = static fn (\SimpleXMLElement $xml, string $path): array => array_map(
                static fn (\SimpleXMLElement $field): string => (string) $field['name'],
                $xml->xpath($path) ?: [],
            );

            // The component's Options.
            $config = $file(['administrator/config.xml', 'administrator/components/com_alfa/config.xml']);

            if ($config !== null)
            {
                $this->retireFrom(
                    db:    $db,
                    table: '#__extensions',
                    where: $db->quoteName('type') . ' = ' . $db->quote('component') . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('com_alfa'),
                    stale: array_values(array_diff(self::RETIRED_SETTINGS['options'], $declared($config, '//field[@name]'))),
                    place: 'the Options of com_alfa',
                );
            }

            // The product and the product list menu items.
            foreach (self::RETIRED_SETTINGS_VIEWS as $view)
            {
                $layout = $file(['site/tmpl/' . $view . '/default.xml', 'components/com_alfa/tmpl/' . $view . '/default.xml']);

                if ($layout === null)
                {
                    continue;
                }

                $link = 'index.php?option=com_alfa&view=' . $view;
                $this->retireFrom(
                    db:    $db,
                    table: '#__menu',
                    where: '(' . $db->quoteName('link') . ' = ' . $db->quote($link) . ' OR ' . $db->quoteName('link') . ' LIKE ' . $db->quote($link . '&%') . ')',
                    stale: array_values(array_diff(self::RETIRED_SETTINGS['menus'], $declared($layout, '//field[@name]'))),
                    place: 'the ' . $view . ' menu items of com_alfa',
                );
            }

            // The modules of the package.
            $modules = method_exists($parent, 'getManifest')
                ? $parent->getManifest()->modules
                : $parent->get('manifest')->modules;

            foreach ($modules === null ? [] : $modules->children() as $module)
            {
                $element  = (string) $module['module'];
                $manifest = $file(['modules/' . $element . '/' . $element . '.xml']);

                if ($manifest === null)
                {
                    continue;
                }

                $this->retireFrom(
                    db:    $db,
                    table: '#__modules',
                    where: $db->quoteName('module') . ' = ' . $db->quote($element),
                    stale: array_values(array_diff(self::RETIRED_SETTINGS['modules'], $declared($manifest, 'config/fields//fieldset/field[@name]'))),
                    place: 'the modules ' . $element,
                );
            }
        }
        catch (\Throwable $e)
        {
            self::maintenanceLog(
                line:     sprintf('Update to %s: the settings the release no longer declares could not be dropped: %s', self::SCHEMA_VERSION, $e->getMessage()),
                priority: \Joomla\CMS\Log\Log::WARNING,
            );
        }
    }

    /**
     * Drop the keys given from the settings (the params column) of every row of a table the condition names; a row of
     * none of them, or of settings that cannot be read, is not written. The maintenance log names the place and how
     * many rows, never a value.
     *
     * @param   \Joomla\Database\DatabaseInterface  $db     The site's database.
     * @param   string                                 $table  The table, '#__' first.
     * @param   string                                 $where  The rows, as SQL.
     * @param   string[]                               $stale  The keys to drop.
     * @param   string                                 $place  The place, as the log names it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function retireFrom(\Joomla\Database\DatabaseInterface $db, string $table, string $where, array $stale, string $place): void
    {
        if ($stale === [])
        {
            return;
        }

        $key     = $table === '#__extensions' ? 'extension_id' : 'id';
        $rows    = $db->setQuery(
            $db->getQuery(true)
                ->select([$db->quoteName($key, 'id'), $db->quoteName('params')])
                ->from($db->quoteName($table))
                ->where($where)
        )->loadObjectList() ?: [];
        $dropped = 0;

        foreach ($rows as $row)
        {
            $params = json_decode((string) $row->params, true);

            if (!\is_array($params) || array_intersect_key($params, array_flip($stale)) === [])
            {
                continue;
            }

            $db->setQuery(
                $db->getQuery(true)
                    ->update($db->quoteName($table))
                    ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode(array_diff_key($params, array_flip($stale)))))
                    ->where($db->quoteName($key) . ' = ' . (int) $row->id)
            )->execute();
            $dropped++;
        }

        if ($dropped > 0)
        {
            self::maintenanceLog(
                line:     sprintf('Update to %s: the settings %s no longer declare were dropped from %d of them.', self::SCHEMA_VERSION, $place, $dropped),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        }
    }

    /**
     * Store, in every module of {@see self::SWITCHES_NOW_CHOICES}, a Yes or No its switch holds (true or false as
     * Joomla's boolean filter wrote it, or 1 or 0) as the module's own Show ('1') or Hide ('0'): read as the new
     * choice, an empty value would be Use Global, so a stored No would follow the Options instead. A module that holds
     * the setting as a choice already, or does not hold it, is not written; its other settings are not touched. The
     * maintenance log names the module and how many, never a value; a failure is written there and the update goes on.
     *
     * @return  void
     * @since   3.0.0
     */
    private function switchesToChoices(): void
    {
        try
        {
            $db = Factory::getContainer()->get('DatabaseDriver');

            foreach (self::SWITCHES_NOW_CHOICES as $element => $settings)
            {
                $rows    = $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName(['id', 'params']))
                        ->from($db->quoteName('#__modules'))
                        ->where($db->quoteName('module') . ' = ' . $db->quote($element))
                )->loadObjectList() ?: [];
                $written = 0;

                foreach ($rows as $row)
                {
                    $params = json_decode((string) $row->params, true);

                    if (!\is_array($params))
                    {
                        continue;
                    }

                    $changed = false;

                    foreach ($settings as $setting)
                    {
                        $held = $params[$setting] ?? null;

                        if (\is_bool($held) || \is_int($held))
                        {
                            $params[$setting] = $held ? '1' : '0';
                            $changed          = true;
                        }
                    }

                    if (!$changed)
                    {
                        continue;
                    }

                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName('#__modules'))
                            ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                            ->where($db->quoteName('id') . ' = ' . (int) $row->id)
                    )->execute();
                    $written++;
                }

                if ($written > 0)
                {
                    self::maintenanceLog(
                        line:     sprintf('Update to %s: the switches of %s that are now a choice were kept as their own in %d of its modules.', self::SCHEMA_VERSION, $element, $written),
                        priority: \Joomla\CMS\Log\Log::INFO,
                    );
                }
            }
        }
        catch (\Throwable $e)
        {
            self::maintenanceLog(
                line:     sprintf('Update to %s: the switches of the modules that are now a choice could not be kept: %s', self::SCHEMA_VERSION, $e->getMessage()),
                priority: \Joomla\CMS\Log\Log::WARNING,
            );
        }
    }

    /**
     * Move each filters module's options per group (group_lengths, the Per group list of the 2.3.0 builds: rows of a
     * group's section key and its number) onto the group's row of its sections composer (filter_sections, its lengths
     * beside the order and the hidden sections), where the number now sits (decision 7 of 11 Dec). The composer's
     * arrangement is kept, and so is a number it already holds for a group; a row without a group or without a number
     * of 0 or more is not moved. retireSettings() then drops group_lengths, which the manifest no longer declares. The
     * maintenance log names how many modules, never a value; a failure is written there and the update goes on.
     *
     * @return  void
     * @since   3.0.0
     */
    private function moveGroupLengths(): void
    {
        try
        {
            $db    = Factory::getContainer()->get('DatabaseDriver');
            $rows  = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'params']))
                    ->from($db->quoteName('#__modules'))
                    ->where($db->quoteName('module') . ' = ' . $db->quote('mod_alfa_filters'))
            )->loadObjectList() ?: [];
            $moved = 0;

            foreach ($rows as $row)
            {
                $params = json_decode((string) $row->params, true);

                if (!\is_array($params) || !\is_array($params['group_lengths'] ?? null))
                {
                    continue;
                }

                $composer = $params['filter_sections'] ?? '';
                $composer = \is_string($composer) ? ($composer === '' ? [] : json_decode($composer, true)) : $composer;
                $composer = \is_array($composer) ? $composer : [];
                $lengths  = \is_array($composer['lengths'] ?? null) ? $composer['lengths'] : [];
                $before   = $lengths;

                foreach ($params['group_lengths'] as $group)
                {
                    $key    = trim((string) (\is_array($group) ? ($group['group'] ?? '') : ''));
                    $length = \is_array($group) ? ($group['length'] ?? null) : null;

                    if ($key !== '' && is_numeric($length) && (int) $length >= 0 && !\array_key_exists($key, $before))
                    {
                        $lengths[$key] = (int) $length;
                    }
                }

                if ($lengths === $before)
                {
                    continue;
                }

                $composer['lengths']       = $lengths;
                $params['filter_sections'] = (string) json_encode($composer);

                $db->setQuery(
                    $db->getQuery(true)
                        ->update($db->quoteName('#__modules'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                        ->where($db->quoteName('id') . ' = ' . (int) $row->id)
                )->execute();
                $moved++;
            }

            if ($moved > 0)
            {
                self::maintenanceLog(
                    line:     sprintf('Update to %s: the options per group of %d filters modules were moved onto their sections composer.', self::SCHEMA_VERSION, $moved),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            }
        }
        catch (\Throwable $e)
        {
            self::maintenanceLog(
                line:     sprintf('Update to %s: the options per group of the filters modules could not be moved: %s', self::SCHEMA_VERSION, $e->getMessage()),
                priority: \Joomla\CMS\Log\Log::WARNING,
            );
        }
    }

    /**
     * Empty, in every module of {@see self::OLD_DEFAULTS}, a setting that still holds its old fixed default (compared
     * without regard to case or the spaces around it), so it takes the storefront's colour for its role. A failure is
     * written to the maintenance log and the update goes on.
     *
     * @return  void
     * @since   3.0.0
     */
    private function dropOldDefaults(): void
    {
        try
        {
            $db   = Factory::getContainer()->get('DatabaseDriver');
            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'module', 'params']))
                    ->from($db->quoteName('#__modules'))
                    ->whereIn($db->quoteName('module'), array_keys(self::OLD_DEFAULTS), \Joomla\Database\ParameterType::STRING)
            )->loadObjectList() ?: [];

            foreach ($rows as $row)
            {
                $params  = json_decode((string) $row->params, true);
                $changed = false;

                if (!\is_array($params))
                {
                    continue;
                }

                foreach (self::OLD_DEFAULTS[$row->module] ?? [] as $setting => $old)
                {
                    if (\is_string($params[$setting] ?? null) && strcasecmp(trim($params[$setting]), $old) === 0)
                    {
                        $params[$setting] = '';
                        $changed          = true;
                    }
                }

                if ($changed)
                {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName('#__modules'))
                            ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                            ->where($db->quoteName('id') . ' = ' . (int) $row->id)
                    )->execute();
                }
            }
        }
        catch (\Throwable $e)
        {
            self::maintenanceLog(
                line:     sprintf('Update to %s: the old defaults of the bundled modules could not be emptied: %s', self::SCHEMA_VERSION, $e->getMessage()),
                priority: \Joomla\CMS\Log\Log::WARNING,
            );
        }
    }

    /**
     * Delete the notifications of {@see self::RETIRED_NOTICES}, read or not. A failure is logged and never fails the
     * update: the notice stays until staff dismiss it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function clearRetiredNotices(): void
    {
        foreach (self::RETIRED_NOTICES as $key) {
            try {
                \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::clear(dedupKey: $key, hard: true);
            } catch (\Throwable $e) {
                self::maintenanceLog(line: sprintf('Update to %s: the notification %s could not be removed: %s', self::SCHEMA_VERSION, $key, $e->getMessage()), priority: \Joomla\CMS\Log\Log::WARNING);
            }
        }
    }

    /**
     * Pause the job runner while the package is installed or updated: `runner.paused_until` in #__alfa_meta,
     * now + 10 minutes by the database clock. Every tick returns at once while it lies ahead; postflight deletes it, and
     * an update that dies half-way lets it expire. Nothing to pause when the Alfa tables are not there yet (a first
     * install). A failure is logged and never refuses the install.
     *
     * @return  void
     * @since   2.2.0
     */
    private function pauseRunner(): void
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');

            if (!\in_array($db->getPrefix() . 'alfa_meta', $db->getTableList(), true)) {
                return;
            }

            $db->setQuery(
                'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ')'
                . " VALUES ('runner.paused_until', DATE_FORMAT(UTC_TIMESTAMP() + INTERVAL 10 MINUTE, '%Y-%m-%d %H:%i:%s'))"
                . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('value') . " = DATE_FORMAT(UTC_TIMESTAMP() + INTERVAL 10 MINUTE, '%Y-%m-%d %H:%i:%s')",
            )->execute();
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add('Alfa Commerce: the job runner could not be paused for the update: ' . $e->getMessage(), \Joomla\CMS\Log\Log::WARNING, 'jerror');
        }
    }

    /**
     * End the pause of {@see self::pauseRunner()}. A failure is logged; the pause then expires on its own.
     *
     * @return  void
     * @since   2.2.0
     */
    private function resumeRunner(): void
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');

            if (\in_array($db->getPrefix() . 'alfa_meta', $db->getTableList(), true)) {
                $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_meta') . " WHERE " . $db->quoteName('name') . " = 'runner.paused_until'")->execute();
            }
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add('Alfa Commerce: the pause of the job runner could not be ended; it expires within ten minutes: ' . $e->getMessage(), \Joomla\CMS\Log\Log::WARNING, 'jerror');
        }
    }

    /**
     * The facts beside the data hold the price check's stored findings: #__alfa_meta.value becomes MEDIUMTEXT on every
     * install and update where it is still TEXT (the database's shape decides, never the version recorded). A failure
     * is said, never a failed install.
     *
     * @return  void
     * @since   3.0.0
     */
    private function wideMetaValues(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_meta');

        try {
            $type = (string) $db->setQuery(
                'SELECT ' . $db->quoteName('DATA_TYPE') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE() AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table)
                . ' AND ' . $db->quoteName('COLUMN_NAME') . ' = ' . $db->quote('value'),
            )->loadResult();

            if ($type === '' || strtolower($type) === 'mediumtext' || strtolower($type) === 'longtext') {
                return;
            }

            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($table) . ' MODIFY ' . $db->quoteName('value')
                . " mediumtext NOT NULL COMMENT 'Its value, e.g. 2.0.0, the download store path, the store protection result or the price check''s stored findings as JSON'",
            )->execute();
            self::maintenanceLog(
                line: sprintf('Update to %s: %s holds its values as MEDIUMTEXT.', self::SCHEMA_VERSION, $table),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_META_VALUES_FAILED',
                fallback: 'Alfa Commerce %1$s could not widen the facts table for the price check\'s stored findings: %2$s Install the package again.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * Every order line with whole-line money holds the exact figures of its piece (#__alfa_order_items
     * exact_base_unit_tax_incl, exact_reference_unit_tax_incl and exact_final_unit_tax_incl), on every install and
     * update. A line written before them, or by a writer that does not know them, has only its money: each column it
     * lacks is filled from it, base_total_tax_incl, reference_total_tax_incl and total_price_tax_incl over the line's
     * quantity, held at the eighth place and rounded once half away from zero, as the order line reads a line that
     * lacks them (OrderLineMoney): 46.50 over 3 pieces is 15.50, 0.38 over 3 is 0.12666667. A value a line holds is
     * never changed, and a line with no whole-line money or no quantity is left without them. A failure is said, never
     * a failed install: such a line is read from its money until the next installation fills it.
     *
     * @return  void
     * @since   3.0.0
     */
    private function fillExactLineUnits(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_order_items');

        // Each column from its money over the quantity: divided at thirty places, so the one rounding at the eighth is
        // the rounding of the exact quotient (a quantity has too few digits for thirty places to fall on a half).
        $piece = static fn (string $exact, string $total): string => $db->quoteName($exact) . ' = COALESCE(' . $db->quoteName($exact)
            . ', ROUND(CAST(' . $db->quoteName($total) . ' AS DECIMAL(65,30)) / ' . $db->quoteName('quantity') . ', 8))';

        try {
            $db->setQuery(
                'UPDATE ' . $db->quoteName($table) . ' SET '
                . implode(', ', [
                    $piece('exact_base_unit_tax_incl', 'base_total_tax_incl'),
                    $piece('exact_reference_unit_tax_incl', 'reference_total_tax_incl'),
                    $piece('exact_final_unit_tax_incl', 'total_price_tax_incl'),
                ])
                . ' WHERE ' . $db->quoteName('base_total_tax_excl') . ' IS NOT NULL AND ' . $db->quoteName('base_total_tax_incl') . ' IS NOT NULL'
                . ' AND ' . $db->quoteName('reference_total_tax_incl') . ' IS NOT NULL AND ' . $db->quoteName('quantity') . ' > 0'
                . ' AND (' . $db->quoteName('exact_base_unit_tax_incl') . ' IS NULL OR ' . $db->quoteName('exact_reference_unit_tax_incl') . ' IS NULL'
                . ' OR ' . $db->quoteName('exact_final_unit_tax_incl') . ' IS NULL)',
            )->execute();
            $filled = (int) $db->getAffectedRows();

            if ($filled > 0) {
                self::maintenanceLog(
                    line: sprintf('Update to %s: %d order lines of %s hold the exact figures of a piece, from their money.', self::SCHEMA_VERSION, $filled, $table),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            }
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_EXACT_UNITS_FAILED',
                fallback: 'Alfa Commerce %1$s could not fill the exact figures of the order lines: %2$s Their saving percent is read from their money until the package is installed again.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * The price rows hold their figures as exact decimals: #__alfa_items_prices.value and
     * override_value become DECIMAL(24,8) on every install and update where they are still binary
     * floats (the database's shape decides, never the version recorded). A stored float is read back at its eighth
     * place, so 175.004 kept as 175.00399999999999 is 175.00400000. A failure is said, never a failed install.
     *
     * @return  void
     * @since   3.0.0
     */
    private function exactPriceValues(): void
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $table = $db->replacePrefix('#__alfa_items_prices');

        try {
            // Each column's type by its name, read row by row: the installer leans on no class of the component it installs.
            $types = [];

            foreach ($db->setQuery(
                'SELECT ' . $db->quoteName('COLUMN_NAME') . ', ' . $db->quoteName('DATA_TYPE') . ' FROM ' . $db->quoteName('information_schema.COLUMNS')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE() AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table)
                . ' AND ' . $db->quoteName('COLUMN_NAME') . ' IN (' . $db->quote('value') . ', ' . $db->quote('override_value') . ')',
            )->loadAssocList() ?: [] as $row) {
                $types[(string) $row['COLUMN_NAME']] = (string) $row['DATA_TYPE'];
            }
            $clauses = [];

            if (strtolower((string) ($types['value'] ?? 'decimal')) !== 'decimal') {
                $clauses[] = 'MODIFY ' . $db->quoteName('value') . " decimal(24,8) DEFAULT 0.00000000 COMMENT 'The price, or for an adjust row its amount or percent, exact to 8 decimals'";
            }

            if (strtolower((string) ($types['override_value'] ?? 'decimal')) !== 'decimal') {
                $clauses[] = 'MODIFY ' . $db->quoteName('override_value') . " decimal(24,8) DEFAULT NULL COMMENT 'The sale price; NULL = none'";
            }

            if ($clauses === []) {
                return;
            }

            $db->setQuery('ALTER TABLE ' . $db->quoteName($table) . ' ' . implode(', ', $clauses))->execute();
            self::maintenanceLog(
                line: sprintf('Update to %s: %s holds value and override_value as exact decimals.', self::SCHEMA_VERSION, $table),
                priority: \Joomla\CMS\Log\Log::INFO,
            );
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_PRICE_VALUES_FAILED',
                fallback: 'Alfa Commerce %1$s could not store the product prices as exact decimals: %2$s Install the package again.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * The shop's search index (WordIndex), on every install and update: its state made for the shop's settings when it
     * has none (the first build), or a new build when the settings it was built for changed with this package, and its
     * job queued, which writes the words of every product the build owes in the background. After an update that finds
     * products and an index not built yet, staff are told how many products it writes and how the storefront searches
     * meanwhile. A failure is said, never a failed install: the job's own hourly span begins it.
     *
     * @param   string  $type  install or update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function beginWordIndex(string $type): void
    {
        try {
            $index = \Alfa\Component\Alfa\Administrator\Service\Search\WordIndex::class;
            $state = $index::advance();
            \Alfa\Component\Alfa\Administrator\Service\Task\Job\WordIndexJob::enqueue();

            if ($type !== 'update' || $state['built_at'] !== null) {
                return;
            }

            $owed = $index::progress()['owed'];

            if ($owed > 0) {
                Factory::getApplication()->enqueueMessage($this->installerText(
                    key:      'COM_ALFA_INSTALL_SEARCH_WORDS_BUILD',
                    fallback: 'Alfa Commerce %1$s builds the shop\'s search index in the background: the search words of %2$d products (Tools > The shop\'s search index shows how far it is). Until it is complete, a storefront search reads the products not indexed yet directly, up to %3$d of them, and says so when more are waiting.',
                    values:   [$this->packageVersion, $owed, $index::LIVE_ITEMS],
                ));
            }
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_SEARCH_WORDS_FAILED',
                fallback: 'Alfa Commerce %1$s could not begin the shop\'s search index: %2$s Its background job begins it within the hour; Tools > The shop\'s search index begins it now.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * The price index, on every install and update, by the
     * shape of the database, never by the version recorded (a site already recorded at this version runs no update file
     * again):
     * - The previous index (the table with a place_id column) is renamed #__alfa_items_price_index_prev and stays
     *   readable, with its readers, while the new index is built: the flag prices.index_build is written first (before
     *   the rename), the new tables are made from this package's install SQL, every item is marked owed a rebuild and
     *   the catalogue job is enqueued, so the storefront keeps the previous prices until the new ones are complete, then
     *   switches (the job, PriceIndexSyncService::finishBuild(), which records the switch). Staff are told, with
     *   Tools > Rebuild catalogue projections for the progress.
     * - While the flag and the previous index are there, every run marks and enqueues again (both idempotent), so a run
     *   that stopped after the rename or before the marks resumes the build.
     * - The previous index and the sets' prepared_at are not dropped by the update that keeps them: until the build
     *   switches, after this installation and in the background, the storefront's product list reads them
     *   (ItemsModel::applyPreviousPriceIndexJoin(), the previous index; PriceIndexSyncService::readableSetKey() and
     *   slotSetJoin(), the sets it prepared). Nor at the switch: a request holds whether the build is running for its
     *   whole length (PriceIndexSyncService::isBuilding()), so one that began before the switch still reads them after
     *   it. Once the switch is recorded, the next update drops both; never on the flag's absence alone. The sets'
     *   other columns of the previous index, read by nothing, go with this update ({@see self::LEFTOVER_COLUMNS}).
     * A failure is said, never a failed install: the step runs again with the next installation.
     *
     * @param   string  $type  install or update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function migratePriceIndex(string $type): void
    {
        $app = Factory::getApplication();
        $db = Factory::getContainer()->get('DatabaseDriver');
        $index = $db->replacePrefix('#__alfa_items_price_index');
        $previous = $db->replacePrefix('#__alfa_items_price_index_prev');

        try {
            $tables = array_map('strval', $db->setQuery(
                'SELECT ' . $db->quoteName('TABLE_NAME') . ' FROM ' . $db->quoteName('information_schema.TABLES')
                . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE() AND ' . $db->quoteName('TABLE_NAME') . ' IN (' . $db->quote($index) . ', ' . $db->quote($previous) . ')',
            )->loadColumn() ?: []);
            $oldShape = \in_array($index, $tables, true) && (bool) $db->setQuery(
                'SELECT 1 FROM ' . $db->quoteName('information_schema.COLUMNS') . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($index) . ' AND ' . $db->quoteName('COLUMN_NAME') . ' = ' . $db->quote('place_id'),
            )->loadResult();
            $service = \Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService::class;

            if ($oldShape) {
                // The flag before the rename: a run that stops after it resumes the build at the next installation.
                $service::writeBuildFlag();

                if (\in_array($previous, $tables, true)) {
                    // The previous index is kept already: this one of the old shape is a leftover of a run that stopped.
                    $db->setQuery('DROP TABLE ' . $db->quoteName($index))->execute();
                } else {
                    $db->setQuery('RENAME TABLE ' . $db->quoteName($index) . ' TO ' . $db->quoteName($previous))->execute();
                }

                $tables[] = $previous;
            }

            // The new tables, from this package's install SQL: one definition for a new shop and an updated one. The
            // index's discount rules come after the index, whose rows their key names.
            $sql = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
            $discounts = $db->replacePrefix('#__alfa_items_price_index_discounts');
            $hadDiscounts = (bool) $db->setQuery(
                'SELECT 1 FROM ' . $db->quoteName('information_schema.TABLES') . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($discounts),
            )->loadResult();

            foreach (['#__alfa_price_contexts', '#__alfa_items_price_index', '#__alfa_items_price_index_discounts'] as $table) {
                if (preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \(.*?\) ENGINE=[^;]*;/s', $sql, $match) !== 1) {
                    throw new \RuntimeException('the install SQL holds no definition of ' . $table);
                }

                $db->setQuery($match[0])->execute();
            }

            // An index already written without its discount rules: every item is written again in the background, so
            // the storefront's discount filter finds the products each rule prices (until then it finds those
            // written since). A build of the index writes them anyway.
            if (!$hadDiscounts && !$oldShape && $service::buildStartedAt() === null
                && (bool) $db->setQuery('SELECT 1 FROM ' . $db->quoteName($index), 0, 1)->loadResult()) {
                $marked = \Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager::markAllForRebuild();
                \Alfa\Component\Alfa\Administrator\Service\Task\Job\CatalogueRebuildJob::enqueue();
                $app->enqueueMessage($this->installerText(
                    key:      'COM_ALFA_INSTALL_PRICE_INDEX_DISCOUNTS',
                    fallback: 'Alfa Commerce %1$s records which discount rules give each price of the product list: %2$d items are written again in the background (Tools > Rebuild catalogue projections shows how far it is). Until then, a list narrowed to a discount rule shows the products written so far.',
                    values:   [$this->packageVersion, $marked],
                ));
                self::maintenanceLog(
                    line: sprintf('Update to %s: %s was created; %d items were marked for a rebuild of the price index.', self::SCHEMA_VERSION, $discounts, $marked),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            }

            $this->priceIndexShape(db: $db);
            $hasPrevious = \in_array($previous, $tables, true);
            // A switch that recorded nothing left rows in the new index and no flag.
            $switched = $service::switchedAt() !== null || ($service::buildStartedAt() === null
                && (bool) $db->setQuery('SELECT 1 FROM ' . $db->quoteName($index), 0, 1)->loadResult());

            // The build begun, or resumed: every run while the previous index is there and no switch is recorded marks
            // every item and enqueues the catalogue job again.
            if ($hasPrevious && !$switched) {
                $marked = $service::startBuild();
                $app->enqueueMessage($this->installerText(
                    key:      'COM_ALFA_INSTALL_PRICE_INDEX_BUILD',
                    fallback: 'Alfa Commerce %1$s builds the product list\'s price index again, for every combination of each product and every period: %2$d items, in the background (Tools > Rebuild catalogue projections shows how far it is). Until it is complete, the product list filters and sorts by the prices of the version before; it then switches by itself.',
                    values:   [$this->packageVersion, $marked],
                ));

                return;
            }

            // After the switch, the next update drops the previous index and the sets' prepared_at its readers read.
            if ($type === 'update' && $hasPrevious && $switched && $service::buildStartedAt() === null) {
                $db->setQuery('DROP TABLE ' . $db->quoteName($previous))->execute();
                $sets = $db->replacePrefix('#__alfa_price_group_sets');
                $hasPrepared = (bool) $db->setQuery(
                    'SELECT 1 FROM ' . $db->quoteName('information_schema.COLUMNS') . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                    . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($sets) . ' AND ' . $db->quoteName('COLUMN_NAME') . ' = ' . $db->quote('prepared_at'),
                )->loadResult();

                if ($hasPrepared) {
                    $db->setQuery('ALTER TABLE ' . $db->quoteName($sets) . ' DROP COLUMN ' . $db->quoteName('prepared_at'))->execute();
                }

                self::maintenanceLog(
                    line: sprintf('Update to %s: the previous price index %s was dropped; the storefront reads the new one since its build ended.', self::SCHEMA_VERSION, $previous),
                    priority: \Joomla\CMS\Log\Log::INFO,
                );
            }
        } catch (\Throwable $e) {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_PRICE_INDEX_BUILD_FAILED',
                fallback: 'Alfa Commerce %1$s could not prepare the product list\'s price index: %2$s Install the package again.',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');
        }
    }

    /**
     * The price index tables brought to this package's shape, by the database's
     * shape: the contexts' generation columns and keys, every prepared context its live generation; the index's foreign
     * key to the contexts, its rows of a context no longer there removed first. Nothing when the shape is this one.
     *
     * @param   \Joomla\Database\DatabaseInterface  $db  The connection.
     *
     * @return  void
     * @since   3.0.0
     */
    private function priceIndexShape(\Joomla\Database\DatabaseInterface $db): void
    {
        $contexts = $db->replacePrefix('#__alfa_price_contexts');
        $index = $db->replacePrefix('#__alfa_items_price_index');
        $columns = static fn (string $table): array => array_map('strval', $db->setQuery(
            'SELECT ' . $db->quoteName('COLUMN_NAME') . ' FROM ' . $db->quoteName('information_schema.COLUMNS') . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
            . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table),
        )->loadColumn() ?: []);
        $present = $columns($contexts);

        if ($present !== [] && !\in_array('generation', $present, true)) {
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($contexts)
                . " ADD COLUMN `generation` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'The generation of the context''s rows: a context-wide change writes the next one beside the live one and switches them whole' AFTER `user_id`,"
                . " ADD COLUMN `is_live` tinyint(1) DEFAULT NULL COMMENT '1 = the generation readers read; NULL = being prepared, complete and waiting for its switch, or retired and being removed. At most one live per context' AFTER `generation`,"
                . " ADD COLUMN `retired_at` datetime DEFAULT NULL COMMENT 'When a newer generation went live; its rows are removed in the background, then the row' AFTER `prepared_through`",
            )->execute();
            $db->setQuery('UPDATE ' . $db->quoteName($contexts) . ' SET ' . $db->quoteName('is_live') . ' = 1 WHERE ' . $db->quoteName('prepared_at') . ' IS NOT NULL')->execute();
            $hasKey = (bool) $db->setQuery(
                'SELECT 1 FROM ' . $db->quoteName('information_schema.STATISTICS') . ' WHERE ' . $db->quoteName('TABLE_SCHEMA') . ' = DATABASE()'
                . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($contexts) . ' AND ' . $db->quoteName('INDEX_NAME') . ' = ' . $db->quote('idx_context'),
            )->loadResult();
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($contexts) . ($hasKey ? ' DROP KEY `idx_context`,' : '')
                . ' ADD UNIQUE KEY `idx_generation` (`currency_id`,`rule_place_id`,`price_place_id`,`group_set_id`,`user_id`,`generation`),'
                . ' ADD UNIQUE KEY `idx_live` (`currency_id`,`rule_place_id`,`price_place_id`,`group_set_id`,`user_id`,`is_live`)',
            )->execute();
        }

        $hasForeignKey = (bool) $db->setQuery(
            'SELECT 1 FROM ' . $db->quoteName('information_schema.TABLE_CONSTRAINTS') . ' WHERE ' . $db->quoteName('CONSTRAINT_SCHEMA') . ' = DATABASE()'
            . ' AND ' . $db->quoteName('TABLE_NAME') . ' = ' . $db->quote($index) . ' AND ' . $db->quoteName('CONSTRAINT_NAME') . ' = ' . $db->quote('fk_price_index_context'),
        )->loadResult();

        if (!$hasForeignKey && \in_array('context_id', $columns($index), true)) {
            $db->setQuery(
                'DELETE i FROM ' . $db->quoteName($index) . ' AS i LEFT JOIN ' . $db->quoteName($contexts) . ' AS c ON c.id = i.context_id WHERE c.id IS NULL',
            )->execute();
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($index) . ' ADD CONSTRAINT `fk_price_index_context` FOREIGN KEY (`context_id`) REFERENCES ' . $db->quoteName($contexts) . ' (`id`) ON DELETE CASCADE',
            )->execute();
        }
    }

    /**
     * Write the cursor of the announced price periods where it is missing (InstallSteps::seedPriceWindowsCursor()):
     * an update from a release without the cursor announces no period that began before it. A failure is said, never a
     * failed install: the periods are then not announced, and the Clear everything checks name the missing row.
     *
     * @return  void
     * @since   3.0.0
     */
    private function seedPriceWindowsCursor(): void
    {
        try {
            (new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: Factory::getContainer()->get('DatabaseDriver')))
                ->seedPriceWindowsCursor();
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(
                'Alfa Commerce could not record from when price periods are announced to extensions: ' . $e->getMessage()
                . ' Install the package again.',
                'warning'
            );
        }
    }

    /**
     * Record {@see self::SCHEMA_VERSION} as the schema the Alfa tables are at,
     * once an install or update has brought them there (InstallSteps, which
     * never lowers a recorded version).
     *
     * A failure is said, never a reason to fail the install: the shop works,
     * and only a later reinstall over the kept data would be refused.
     *
     * @return  void
     * @since   2.0.0
     */
    private function recordSchemaVersion(): void
    {
        try {
            (new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: Factory::getContainer()->get('DatabaseDriver')))
                ->recordSchemaVersion(version: self::SCHEMA_VERSION);
        } catch (\Throwable $e) {
            Factory::getApplication()->enqueueMessage(
                'The database schema version of Alfa Commerce was not recorded: ' . $e->getMessage()
                . ' A reinstall over the kept data will be refused until it is.',
                'error'
            );
        }
    }

    // Default-params helper

    /**
     * Add every installed Option the stored Options lack
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions::defaults()}):
     * existing values win and nothing is ever overwritten, on an install and on an update alike.
     *
     * @param   string  $type  The installer's operation.
     *
     * @return  void
     * @since  1.0.0
     */
    private function applyDefaultParams(string $type): void
    {
        (new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: Factory::getContainer()->get('DatabaseDriver')))
            ->applyDefaultOptions(replace: false);
    }

    /**
     * Map the shop's delivery destination to the country field the install
     * SQL seeded, on a fresh install only: on an update the mapping is
     * whatever the merchant has
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps::seedDeliveryPlaceMapping()}
     * says why, and why never by a hardcoded id).
     *
     * @param   string  $type  The installer's operation: only 'install' seeds.
     *
     * @return  void
     * @since  2.0.0
     */
    private function seedDeliveryPlaceMapping(string $type): void
    {
        if ($type !== 'install')
        {
            return;
        }

        (new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: Factory::getContainer()->get('DatabaseDriver')))
            ->seedDeliveryPlaceMapping();
    }

    /**
     * A status the Options still name as the one a customer's cancel moves an order to (customer_cancel_status) takes
     * the customer cancel role of the order status, and the Options value is removed
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\CustomerCancelRoleUpdate::fromOptions()}). Said once: the
     * status that took the role (an information), or that the status named cannot take it, so customers cannot cancel
     * until a cancellation status has the role (a warning). A site whose Options name none has nothing changed and no
     * message. A failure is said, never a failed update.
     *
     * @return  void
     * @since   3.0.0
     */
    private function moveCustomerCancelStatusToRole(): void
    {
        $app = Factory::getApplication();

        try
        {
            $result = \Alfa\Component\Alfa\Administrator\Service\Setup\CustomerCancelRoleUpdate::fromOptions(
                db: Factory::getContainer()->get('DatabaseDriver'),
            );
        }
        catch (\Throwable $e)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_CUSTOMER_CANCEL_ROLE_FAILED',
                fallback: 'Alfa Commerce %1$s could not move the status a customer\'s cancel moves an order to from Options to the order statuses: %2$s Install the package again, or give the Customer cancel status role to a cancellation status yourself (Order statuses, open the status, Roles tab).',
                values:   [$this->packageVersion, $e->getMessage()],
            ), 'warning');

            return;
        }

        if ($result === null || $result['named'] === 0)
        {
            return;
        }

        self::maintenanceLog(
            line: sprintf(
                'Update to %s: the Options named status #%d for the customer cancel; the role is held by %s, and the Options value was removed.',
                self::SCHEMA_VERSION,
                $result['named'],
                $result['holder'] > 0 ? 'status #' . $result['holder'] : 'no status',
            ),
            priority: \Joomla\CMS\Log\Log::INFO,
        );

        if ($result['holder'] === $result['named'])
        {
            try
            {
                $name = \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getTranslatedValue(
                    id:                $result['named'],
                    tableName:         '#__alfa_orders_statuses',
                    primaryColumnName: 'id_orderstatus',
                    field:             'name',
                );
            }
            catch (\Throwable)
            {
                // The role is set: the message names the status by its number alone.
                $name = '';
            }

            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_CUSTOMER_CANCEL_ROLE_SET',
                fallback: 'Alfa Commerce %1$s: the status a customer\'s cancel moves an order to is no longer chosen in Options: it is the Customer cancel status role of an order status (Order statuses, open the status, Roles tab). %2$s, the status your Options named, has the role.',
                values:   [$this->packageVersion, trim('#' . $result['named'] . ' ' . $name)],
            ));

            return;
        }

        // A status that held the role already keeps it: the log line above says which.
        if ($result['holder'] === 0)
        {
            $app->enqueueMessage($this->installerText(
                key:      'COM_ALFA_INSTALL_CUSTOMER_CANCEL_ROLE_NOT_SET',
                fallback: 'Alfa Commerce %1$s: the status a customer\'s cancel moves an order to is no longer chosen in Options: it is the Customer cancel status role of an order status. The status your Options named, %2$s, no longer exists or is not a cancellation status, so no status has the role and your customers cannot cancel their orders: give the role to a cancellation status (Order statuses, open the status, Roles tab).',
                values:   [$this->packageVersion, '#' . $result['named']],
            ), 'warning');
        }
    }

    /**
     * Settle the download store and show its path in the Options
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps::provisionDownloadStore()}),
     * then probe its direct-download protection.
     *
     * A failure is said, never a reason to fail the install: the shop works,
     * and only its downloadable files wait for the store.
     *
     * @return  void
     * @since   2.0.0
     */
    private function provisionDownloadStore(): void
    {
        $steps = new \Alfa\Component\Alfa\Administrator\Service\Setup\InstallSteps(db: Factory::getContainer()->get('DatabaseDriver'));

        try
        {
            $root = $steps->provisionDownloadStore();
        }
        catch (\Throwable $e)
        {
            // The reason's own words go to the log; the page says which step failed.
            \Joomla\CMS\Log\Log::add('Download store setup failed: ' . $e->getMessage(), \Joomla\CMS\Log\Log::ERROR, 'com_alfa.downloads');
            Factory::getApplication()->enqueueMessage(
                'The download store of Alfa Commerce was not set up: its folder or its recorded path could not be made'
                . ' (the reason is in the downloads log, com_alfa_downloads.php in the Joomla log folder). Downloadable items cannot be uploaded or downloaded until it'
                . ' is: set the path under Options > Downloads, or install again.',
                'error'
            );

            return;
        }

        // Install and update are two of the occasions the store's direct-download protection
        // is probed. A result that is not verified, or that could not be saved, is said here and
        // on every Alfa administrator page until a check verifies it.
        try
        {
            $warning = $steps->checkDownloadStore(root: $root);

            if ($warning !== null)
            {
                Factory::getApplication()->enqueueMessage($warning['message'], $warning['type']);
            }
        }
        catch (\Throwable $e)
        {
            \Joomla\CMS\Log\Log::add('Download store protection check failed at install: ' . $e->getMessage(), \Joomla\CMS\Log\Log::ERROR, 'com_alfa.downloads');
            Factory::getApplication()->enqueueMessage(
                'The download store of Alfa Commerce is set up, but its protection against direct downloads could not be'
                . ' checked (the reason is in the downloads log, com_alfa_downloads.php in the Joomla log folder): treat purchased files as downloadable without buying'
                . ' them until Check again succeeds (Options > Downloads).',
                'error'
            );
        }
    }

    // Library helpers

    /**
     * Install or update all libraries declared in the component manifest.
     *
     * Expected manifest shape:
     *   <libraries>
     *       <library folder="lib_libphonenumber" libraryname="libphonenumber"/>
     *       <library folder="lib_giggsey_locale" libraryname="giggsey/locale"/>
     *   </libraries>
     *
     * After at least one successful install/update, the Joomla PSR-4 namespace
     * cache (cache/autoload_psr4.php) is deleted so any <namespace> tag from
     * the freshly installed library is picked up on the next request. Joomla
     * core's InstallModel does NOT clear this cache, so without this flush the
     * library's classes would not be autoloadable until the admin manually
     * clears caches, leading to a "class not found" on first use.
     *
     * @param   object  $parent
     *
     * @return  void
     * @since  1.0.0
     */
    private function installLibraries($parent): void
    {
        $installationFolder = $parent->getParent()->getPath('source');
        $app                = Factory::getApplication();

        $libraries = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->libraries
            : $parent->get('manifest')->libraries;

        if (empty($libraries) || !count($libraries->children()))
        {
            return;
        }

        $didAnything = false;

        foreach ($libraries->children() as $library)
        {
            $folder      = (string) $library['folder'];
            $libraryName = (string) $library['libraryname'];
            $path        = $installationFolder . '/libraries/' . $folder;

            if (!is_dir($path))
            {
                $app->enqueueMessage(
                    sprintf('Library source missing at %s; skipped.', $path),
                    'warning'
                );
                continue;
            }

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));

            $result = $this->isAlreadyInstalled('library', $libraryName)
                ? $installer->update($path)
                : $installer->install($path);

            $app->enqueueMessage(
                $result
                    ? sprintf('Library %s installed successfully.', $libraryName)
                    : sprintf('There was an issue installing library %s.', $libraryName),
                $result ? 'message' : 'error'
            );

            $didAnything = $didAnything || $result;
        }

        if ($didAnything)
        {
            $this->flushNamespaceCache();
        }
    }

    /**
     * Uninstall every library declared in the component manifest.
     *
     * Looks up each by `libraryname` in #__extensions (the value Joomla stores
     * in the `element` column for libraries) and dispatches a standard
     * Installer::uninstall('library', $id) call.
     *
     * @param   object  $parent
     *
     * @return  void
     * @since  1.0.0
     */
    private function uninstallLibraries($parent): void
    {
        $app = Factory::getApplication();

        $libraries = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->libraries
            : $parent->get('manifest')->libraries;

        if (empty($libraries) || !count($libraries->children()))
        {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true);

        foreach ($libraries->children() as $library)
        {
            $libraryName = (string) $library['libraryname'];

            $query
                ->clear()
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where([
                    'type LIKE '    . $db->quote('library'),
                    'element LIKE ' . $db->quote($libraryName),
                ]);

            $db->setQuery($query);
            $extensionId = $db->loadResult();

            if (empty($extensionId))
            {
                continue;
            }

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));
            $result = $installer->uninstall('library', $extensionId);

            $app->enqueueMessage(
                $result
                    ? sprintf('Library %s uninstalled successfully.', $libraryName)
                    : sprintf('There was an issue uninstalling library %s.', $libraryName),
                $result ? 'message' : 'error'
            );
        }

        $this->flushNamespaceCache();
    }

    /**
     * Delete Joomla's cached PSR-4 namespace map so it is regenerated on the
     * next request. Joomla's own Extension - Namespace Updater plugin
     * (plg_extension_namespacemap, protected and locked) rebuilds this map after
     * every install, update and uninstall made through its installer; deleting
     * it here after the bundled libraries are installed, updated or uninstalled
     * is a second guard, should that plugin not have run.
     *
     * @return  void
     * @since  1.0.0
     */
    private function flushNamespaceCache(): void
    {
        $cacheFile = JPATH_CACHE . '/autoload_psr4.php';

        if (is_file($cacheFile))
        {
            @unlink($cacheFile);
        }
    }

    // Plugin helpers

    /**
     * Install or update every plugin the package manifest lists, through Joomla's installer. A plugin the site did not
     * have before this run is enabled once its install succeeded; a plugin the site already had keeps the state it had,
     * so one staff disabled stays disabled.
     * A plugin whose installer failed is never enabled. On an update, the bundled plugins kept disabled are named once
     * on the installation page and in the maintenance log.
     *
     * @param   object  $parent  The installer adapter providing the package manifest
     * @param   string  $route   'install' or 'update'
     *
     * @return  void
     * @since  1.0.0
     */
    private function installPlugins($parent, string $route): void
    {
        $installationFolder = $parent->getParent()->getPath('source');
        $app                = Factory::getApplication();

        $plugins = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->plugins
            : $parent->get('manifest')->plugins;

        if (empty($plugins) || !count($plugins->children()))
        {
            return;
        }

        $db   = Factory::getContainer()->get('DatabaseDriver');
        $kept = [];

        foreach ($plugins->children() as $plugin)
        {
            $pluginName  = (string) $plugin['plugin'];
            $pluginGroup = (string) $plugin['group'];
            $path        = $installationFolder . '/plugins/' . $pluginGroup . '/' . $pluginName;

            // Whether the site had the plugin before this run, and its state then: null when it had none.
            $stored = $this->storedPluginState($pluginGroup, $pluginName);

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));

            $result = $this->isAlreadyInstalled('plugin', $pluginName, $pluginGroup)
                ? $installer->update($path)
                : $installer->install($path);

            $app->enqueueMessage(
                $result
                    ? sprintf('Plugin %s/%s installed successfully.', $pluginGroup, $pluginName)
                    : sprintf('There was an issue installing plugin %s/%s.', $pluginGroup, $pluginName),
                $result ? 'message' : 'error'
            );

            if (!$result)
            {
                continue;
            }

            if ($stored === null)
            {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('element') . ' = :element')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->bind(':element', $pluginName)
                    ->bind(':folder', $pluginGroup);

                $db->setQuery($query)->execute();
            }
            elseif ($stored === 0)
            {
                $kept[] = $pluginGroup . '/' . $pluginName;
            }
        }

        if ($route !== 'update' || $kept === [])
        {
            return;
        }

        $app->enqueueMessage($this->installerText(
            key:      'COM_ALFA_INSTALL_PLUGINS_KEPT_DISABLED',
            fallback: 'Alfa Commerce %1$s kept these plugins of its package disabled, as they were before the update: %2$s.'
                . ' Enable one in System > Manage > Plugins if the shop needs it.',
            values:   [$this->packageVersion, implode(', ', $kept)],
        ), 'notice');
        self::maintenanceLog(
            line:     sprintf('Update to %s: plugins of the package kept disabled, as they were: %s.', $this->packageVersion, implode(', ', $kept)),
            priority: \Joomla\CMS\Log\Log::INFO,
        );
    }

    /**
     * The state the site holds for a plugin before the installer runs: 1 enabled, 0 disabled, null when the site has
     * no such plugin.
     *
     * @param   string  $group    The plugin group.
     * @param   string  $element  The plugin element.
     *
     * @return  int|null
     * @since  2.2.1
     */
    private function storedPluginState(string $group, string $element): ?int
    {
        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('enabled'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('element') . ' = :element')
            ->where($db->quoteName('folder') . ' = :folder')
            ->bind(':element', $element)
            ->bind(':folder', $group);

        $state = $db->setQuery($query)->loadResult();

        return $state === null ? null : (int) $state;
    }

    /**
     * Uninstall every plugin declared in the package manifest by looking up its
     * extension id and running the Joomla installer for each.
     *
     * @param   mixed  $parent  The installer adapter providing the package manifest
     *
     * @return  void
     * @since  1.0.0
     */
    private function uninstallPlugins($parent): void
    {
        $app = Factory::getApplication();

        $plugins = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->plugins
            : $parent->get('manifest')->plugins;

        if (empty($plugins) || !count($plugins->children()))
        {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true);

        foreach ($plugins->children() as $plugin)
        {
            $pluginName  = (string) $plugin['plugin'];
            $pluginGroup = (string) $plugin['group'];

            $query
                ->clear()
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where([
                    'type LIKE '    . $db->quote('plugin'),
                    'element LIKE ' . $db->quote($pluginName),
                    'folder LIKE '  . $db->quote($pluginGroup),
                ]);

            $db->setQuery($query);
            $extensionId = $db->loadResult();

            if (empty($extensionId))
            {
                continue;
            }

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));
            $result = $installer->uninstall('plugin', $extensionId);

            $app->enqueueMessage(
                $result
                    ? sprintf('Plugin %s uninstalled successfully.', $pluginName)
                    : sprintf('There was an issue uninstalling plugin %s.', $pluginName),
                $result ? 'message' : 'error'
            );
        }
    }

    // Module helpers

    private function installModules($parent): void
    {
        $installationFolder = $parent->getParent()->getPath('source');
        $app                = Factory::getApplication();

        $modules = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->modules
            : $parent->get('manifest')->modules;

        if (empty($modules) || !count($modules->children()))
        {
            return;
        }

        foreach ($modules->children() as $module)
        {
            $moduleName = (string) $module['module'];
            $path       = $installationFolder . '/modules/' . $moduleName;

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));

            $result = $this->isAlreadyInstalled('module', $moduleName)
                ? $installer->update($path)
                : $installer->install($path);

            $app->enqueueMessage(
                $result
                    ? sprintf('Module %s installed successfully.', $moduleName)
                    : sprintf('There was an issue installing module %s.', $moduleName),
                $result ? 'message' : 'error'
            );
        }
    }

    /**
     * Uninstall every module declared in the package manifest by looking up its
     * extension id and running the Joomla installer for each.
     *
     * @param   mixed  $parent  The installer adapter providing the package manifest
     *
     * @return  void
     * @since  1.0.0
     */
    private function uninstallModules($parent): void
    {
        $app = Factory::getApplication();

        $modules = method_exists($parent, 'getManifest')
            ? $parent->getManifest()->modules
            : $parent->get('manifest')->modules;

        if (empty($modules) || !count($modules->children()))
        {
            return;
        }

        $db    = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true);

        foreach ($modules->children() as $module)
        {
            $moduleName = (string) $module['module'];

            $query
                ->clear()
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where([
                    'type LIKE '    . $db->quote('module'),
                    'element LIKE ' . $db->quote($moduleName),
                ]);

            $db->setQuery($query);
            $extensionId = $db->loadResult();

            if (empty($extensionId))
            {
                continue;
            }

            $installer = new Installer();
            $installer->setDatabase(Factory::getContainer()->get('DatabaseDriver'));
            $result = $installer->uninstall('module', $extensionId);

            $app->enqueueMessage(
                $result
                    ? sprintf('Module %s uninstalled successfully.', $moduleName)
                    : sprintf('There was an issue uninstalling module %s.', $moduleName),
                $result ? 'message' : 'error'
            );
        }
    }

    // Utility

    /**
     * Cheap filesystem check for "is this extension already installed?".
     *
     * For libraries, $name is the full `libraryname` (may contain a slash,
     * e.g. "giggsey/locale") - mirrors the path produced by LibraryAdapter.
     *
     * @param   string       $type    One of: plugin, module, template, library
     * @param   string       $name    Extension element name (plugin/module/template name, or libraryname)
     * @param   string|null  $folder  Plugin group (only used for plugins)
     *
     * @return  bool
     * @since  1.0.0
     */
    private function isAlreadyInstalled(string $type, string $name, ?string $folder = null): bool
    {
        return match ($type)
        {
            'plugin'   => file_exists(JPATH_PLUGINS   . '/' . $folder . '/' . $name),
            'module'   => file_exists(JPATH_SITE      . '/modules/'   . $name),
            'template' => file_exists(JPATH_SITE      . '/templates/' . $name),
            'library'  => file_exists(JPATH_LIBRARIES . '/' . $name),
            default    => false,
        };
    }
}
