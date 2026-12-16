<?php

/**
 * A PRODUCT SHOWS THE LABELS IT TICKS, EACH IN ITS CORNER, THE LIST FILTERS BY THEM AND PAYS ONE QUERY FOR THEM.
 *
 * Four kinds of label wear one badge: a discount's sale tag, the automatic New label (the shop's days, Options >
 * General > Products, or always, or never, as the product chose in its new_label column), the shop's labels (the Labels
 * screen) a product ticks, each in a corner and at a place of the product page of the product's own when it chose them,
 * and a product's own labels, each between its dates. Labels decides what a product shows and puts the labels on its
 * surface slots, one stack per slot and corner; ItemLabels keeps a product's ticks (#__alfa_item_labels) and its own
 * labels with the New label's corner (label_settings).
 *
 * Every database arm runs on disposable fixtures of this run's own: labels through the real label model, products
 * through the real product model, in this process's own copies of every table those saves write (harness ProcessSeam);
 * the shop's days are set on the component's params in this process and put back. The work is sealed: a statement that
 * would write or lock a table of the shop's is refused before it runs, so no shop table is written, not even for a
 * moment. The labels' language tables are made before the copies, which are made from the shop's tables as they are.
 *
 *   [LB1] a corner is one of four; an empty or unknown value is the top left.
 *   [LB2] a label from its settings: its name in the default language, its slots validated per context, shown only
 *         with a name and a slot in the context (empty: not shown); a product's choice puts it in another corner, or
 *         at another place of the card or of the page, each context keeping its own.
 *   [LB3] the ticks a save writes, from the form's map, a REST list of ids with the corners and the card's and the
 *         page's places apart, and a map of corners, a place no label takes read as the label's own; the New choice as the column keeps it
 *         (NULL as the shop, 1 always, 0 never); the settings column from the New label's corner and the own labels,
 *         in their order; each own label ending before it starts is refused by its name.
 *   [LB4] ★ the shop's labels: saved with their names, read in their order, the unpublished one offered to tick but
 *         never shown, only the filterable ones offered as filters; the New label's look whatever the days.
 *   [LB5] ★ disposable products ticking a label in a corner of their own and at places of the card and of the page of
 *         their own (one the shop does not show on pages, shown on this one's), own labels inside and outside their
 *         dates, several own labels on one product, and the New label as the shop, always and never, at thirty days
 *         and at none: the labels the card and the page would show.
 *   [LB6] ★ the card's image slot holds one stack per corner; the title slot its own row; a label the product moved
 *         stands at its places on the card and on the page.
 *   [LB7] ★ the ticks of three products are read in one query; the admin form's values follow the rows and the
 *         settings, a label the product turns off where its categories would show it among them; the REST item states
 *         the ticks as ids with the corners and the places chosen and the labels turned off as ids of their own
 *         (hidden_labels), the New choice, its corner and the own labels, a write in that shape keeps them, and a
 *         write of null sets the New label as the shop, its corner as the label and no own label.
 *   [LB8] ★ the catalogue list filtered by a label holds the product that ticks it and not the one that does not; the
 *         labels facet counts the result's products per label; the new-arrivals filter keeps the product made today,
 *         and counts a product as its New choice says: always new kept though made sixty days ago, never new dropped
 *         though made today, and with no days the product always new alone.
 *   [LB9] ★ the Products list's batch gives labels at a chosen place, also to a product that already shows one, and a
 *         later batch that chooses a corner and a card place keeps the page place.
 *   [LB10] ★ the Products list's chips: each product's labels in one query for the page, the shop's in their order then
 *         its own, the unpublished one and an own label outside its dates marked not shown now.
 *   [LB11] ★ a product saved by code (ItemWriteService::change()) on a site whose time zone is not UTC keeps the dates
 *         it had stored: its publishing dates and its own labels' periods are laid back as UTC and not turned again.
 *   [LB12] ★ a REST write's dates are read the way the REST API reads every publish date (Joomla's Date parsing, not
 *         the operator's date order): an own label's period with Z or an offset is that moment, one without is read
 *         in the API user's time zone, as the product's own publish_up is; run as the API application, no row
 *         written.
 *   [LB13] ★ a label Not shown automatically, through the storefront models: on the product page (the site's item model)
 *         Bestseller, which the shop does not show on pages, is in $item->labels with its name and says it is not drawn
 *         by itself, and stands on no slot of the page; on a card of the listing (the site's items model, its slots
 *         drawn), the own label off the cards likewise, the labels shown there on their slots.
 *   [LB14] ★ a label's look is written once (decision 5 of 11 Dec: it stays in the Options for every product): the
 *         three forms as Joomla builds them, the Options' New label (config.xml read as com_config reads it), a shop's
 *         label (the label model's form) and a product's own labels (the product form's rows), hold label_look.xml's
 *         seven fields first, in its order, of its types and labels; each form's own fields after them, every one a
 *         person sees drawn by the label's screen once, and the name's attributes of each form's own on the look's
 *         name. Nothing is saved.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed, and
 *         the work reached no table this process holds no copy of (ProcessSeam::untouched()).
 *
 * Fixtures: labels and products of this run's own, the products in a published category of the run's own (harness
 * OwnCatalogue), all in this process's copies.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/item-labels-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', dirname(__DIR__, 5));
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Site\Service\Catalog\Label;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelCorner;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "A product shows the labels it ticks, each in its corner, and the list filters by them\n", str_repeat('=', 70), "\n";

// The labels' language tables, before this process's copies of them are made: made here when the installation has not
// made them yet, so no label save below runs DDL, which the seal refuses.
MultilingualHelper::ensureLangSchema(tableName: '#__alfa_labels', primaryColumnName: 'id_label', fields: ['name']);

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$defaultKey = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());
$otherKey = $defaultKey === 'en_gb' ? 'el_gr' : 'en_gb';

echo "\nthe corners\n";
$check('[LB1] the four corners read as themselves', array_map(static fn (LabelCorner $c): string => LabelCorner::of($c->value)->value, LabelCorner::cases()), ['top-left', 'top-right', 'bottom-left', 'bottom-right']);
$check('[LB1] an empty, a null and an unknown value are the top left', [LabelCorner::of('')->value, LabelCorner::of(null)->value, LabelCorner::of('middle')->value], ['top-left', 'top-left', 'top-left']);

echo "\na label from its settings\n";
$settings = ['name' => [$defaultKey => 'Black Friday', $otherKey => 'Μαύρη Παρασκευή'], 'bg' => ' #000 ', 'color' => '#fff', 'class' => 'bf', 'list_slot' => 'short-description', 'item_slot' => 'title', 'corner' => 'bottom-right'];
$label = Label::fromSettings(key: '7', kind: Label::KIND_PREDEFINED, settings: $settings);
$check('[LB2] the name is the default language\'s, the colours trimmed, the corner read', [$label->name, $label->bg, $label->color, $label->corner->value], ['Black Friday', '#000', '#fff', 'bottom-right']);
$check('[LB2] a slot the card has not lands in the image; the page keeps its own', [$label->slotFor(true)->value, $label->slotFor(false)->value], ['image', 'title']);
$offPage = Label::fromSettings(key: '8', kind: Label::KIND_PREDEFINED, settings: ['item_slot' => ''] + $settings);
$check('[LB2] shown where it has a slot: an empty slot is not shown there, a slot left out is the image', [$label->shownOn(true), $label->shownOn(false), $offPage->shownOn(true), $offPage->shownOn(false), Label::fromSettings('n', Label::KIND_NEW, ['name' => 'New'])->listSlot], [true, true, true, false, 'image']);
$check('[LB2] a label without a name shows nowhere', Label::fromSettings('x', Label::KIND_PREDEFINED, ['name' => ['' => '']])->shownOn(true), false);
$check('[LB2] the product\'s choice puts it in another corner and changes nothing else', [$label->inCorner(LabelCorner::TopRight)->corner->value, $label->inCorner(LabelCorner::TopRight)->name, $label->corner->value], ['top-right', 'Black Friday', 'bottom-right']);
$moved = $label->atItemSlot('near-add-to-cart');
$check('[LB2] the product\'s place moves it on the page only: the card keeps the label\'s', [$moved->slotFor(false)->value, $moved->slotFor(true)->value, $label->slotFor(false)->value], ['near-add-to-cart', 'image', 'title']);
$movedCard = $offPage->atListSlot('title');
$check('[LB2] the product\'s card place moves it on the card only, and a page place shows a label the page does not show', [$movedCard->slotFor(true)->value, $movedCard->shownOn(false), $offPage->atItemSlot('title')->shownOn(false)], ['title', false, true]);
$check('[LB2] a label sits in the image where it shows there, on a card or on the page, never where it is not shown',
    [$label->inImage(), Label::fromSettings('x', Label::KIND_CUSTOM, ['name' => 'x', 'list_slot' => 'title', 'item_slot' => ''])->inImage(), Label::fromSettings('x', Label::KIND_CUSTOM, ['name' => 'x', 'list_slot' => '', 'item_slot' => 'image'])->inImage()],
    [true, false, true]);
$check('[LB2] the REST shape is key, name and corner', $label->toArray(), ['key' => '7', 'name' => 'Black Friday', 'corner' => 'bottom-right']);

echo "\nthe ticks and the settings a save writes\n";
$choice = static fn (?string $corner = null, ?string $slot = null, ?string $card = null): array => ['corner' => $corner, 'list_slot' => $card, 'item_slot' => $slot];
$check('[LB3] the form\'s map: a ticked label keeps its corner and its places, one without them sits as the label, an unticked one and a bad id have no row',
    ItemLabels::posted(labels: [3 => ['on' => '1', 'corner' => 'top-right', 'list_slot' => 'buy-form', 'item_slot' => 'title'], 5 => ['on' => '1', 'corner' => '', 'list_slot' => '', 'item_slot' => ''], 8 => ['corner' => 'top-left'], 'x' => ['on' => '1'], 0 => ['on' => '1']]),
    [3 => $choice('top-right', 'title', 'buy-form'), 5 => $choice()]);
$check('[LB3] a place the card or the page has not for a label is the label\'s own', ItemLabels::posted(labels: [3 => ['on' => '1', 'item_slot' => 'payment-methods', 'list_slot' => 'near-add-to-cart'], 5 => ['on' => '1', 'item_slot' => 'nowhere']]), [3 => $choice(), 5 => $choice()]);
$check('[LB3] a REST list of ids, with the corners and the places sent apart', ItemLabels::posted(labels: [3, '5', 0], corners: ['5' => 'bottom-left', 3 => 'middle'], listSlots: ['5' => 'specifications'], itemSlots: ['3' => 'near-add-to-cart']), [3 => $choice(null, 'near-add-to-cart'), 5 => $choice('bottom-left', null, 'specifications')]);
$check('[LB3] a map of id to corner', ItemLabels::posted(labels: ['3' => 'top-right', '5' => '']), [3 => $choice('top-right'), 5 => $choice()]);
$check('[LB3] the form\'s value from the rows reads back as the same rows', ItemLabels::posted(labels: ItemLabels::formValue([3 => $choice('top-right', 'title', 'title'), 5 => $choice()])), [3 => $choice('top-right', 'title', 'title'), 5 => $choice()]);
$check('[LB3] the New label in its own corner and no own label is no settings column', ItemLabels::settingsPosted(newCorner: '', own: [['name' => [$defaultKey => '']]]), null);
$check('[LB3] the New choice as the column keeps it: empty as the shop, 1 always, 0 never, anything else as the shop',
    [ItemLabels::newChoice(''), ItemLabels::newChoice(null), ItemLabels::newChoice('1'), ItemLabels::newChoice(0), ItemLabels::newChoice('2'), ItemLabels::newChoice('always')],
    [null, null, ItemLabels::NEW_ALWAYS, ItemLabels::NEW_NEVER, null, null]);
$posted = ItemLabels::settingsPosted(newCorner: 'bottom-right', own: [
    'own_labels0' => ['name' => [$defaultKey => ' Only here '], 'bg' => '#333', 'list_slot' => 'title', 'item_slot' => 'near-add-to-cart', 'corner' => 'bottom-left', 'publish_up' => '2026-12-01 00:00:00', 'publish_down' => '2026-12-31 23:59:59'],
    'own_labels1' => ['name' => [$defaultKey => '']],
    'own_labels2' => ['name' => [$defaultKey => 'Second'], 'list_slot' => 'near-add-to-cart', 'item_slot' => 'title', 'corner' => 'middle'],
]);
$decoded = ItemLabels::settingsOf($posted);
$check('[LB3] the New label moved, and the own labels in their order with their settings and periods, the nameless row left out',
    [$decoded['new'], array_column($decoded['own'], 'name'), $decoded['own'][0]['corner'], $decoded['own'][0]['item_slot'], $decoded['own'][0]['publish_down'], $decoded['own'][0]['bg']],
    [['corner' => 'bottom-right'], [[$defaultKey => 'Only here'], [$defaultKey => 'Second']], 'bottom-left', 'near-add-to-cart', '2026-12-31 23:59:59', '#333']);
$check('[LB3] a card place the card has not reads as not shown; an unknown corner as the top left', [$decoded['own'][1]['list_slot'], $decoded['own'][1]['item_slot'], $decoded['own'][1]['corner']], ['', 'title', 'top-left']);
$check('[LB3] a column of nothing reads as the shop shows: the New label in its own corner, no own label', ItemLabels::settingsOf(null), ['new' => ['corner' => ''], 'own' => []]);
$check('[LB3] each own label whose period ends before it starts is refused by its name, one in order is not',
    [ItemLabels::refusals(ItemLabels::settingsPosted('', [['name' => [$defaultKey => 'Late'], 'publish_up' => '2026-12-31 00:00:00', 'publish_down' => '2026-12-01 00:00:00'], ['name' => [$defaultKey => 'Fine']]])), ItemLabels::refusals($posted)],
    [[Text::sprintf('COM_ALFA_ITEM_LABEL_PERIOD_END_BEFORE_START', 'Late')], []]);

// The category the fixtures live in: the run's own, made in the copies once they are held (below).
$category = 0;

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$named = static function (string $base, string $alias) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $key = MultilingualHelper::normaliseTag(tag: (string) $tag);
        $data['name_' . $key] = $base;
        $data['alias_' . $key] = $alias . '-' . $key;
    }

    return $data;
};
$labelNamed = static function (string $base) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $data['name_' . MultilingualHelper::normaliseTag(tag: (string) $tag)] = $base;
    }

    return $data;
};

$itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($itemController, 'preSaveHook');
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = ActiveDateCondition::now();
$shift = static fn (int $seconds): string => gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') + $seconds);

$saveItem = static function (array $data) use ($app, $itemModel, $itemController, $hook): int {
    $app->getInput()->post->set('jform', $data);
    $form = $itemModel->getForm($data, false);
    $valid = $form ? $itemModel->validate($form, $data) : false;

    if ($valid === false) {
        throw new \RuntimeException('item validate refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())));
    }

    $valid = $hook->invoke($itemController, $itemModel, $valid);

    if (!$itemModel->save($valid)) {
        throw new \RuntimeException('item save refused: ' . $itemModel->getError());
    }

    return (int) $itemModel->getState('item.id');
};

$saveLabel = static function (array $data) use ($app, $factory, $labelNamed, $run): int {
    $data += ['id' => 0, 'state' => 1, 'bg' => '', 'color' => '', 'class' => '', 'list_slot' => 'image', 'item_slot' => 'image', 'corner' => 'top-left', 'filterable' => 1]
        + $labelNamed('LB disposable ' . ($data['tag'] ?? '') . ' ' . $run);
    unset($data['tag']);
    $app->getInput()->post->set('jform', $data);
    $model = $factory->createModel('Label', 'Administrator', ['ignore_request' => true]);

    if (!$model->save($data)) {
        throw new \RuntimeException('label save refused: ' . $model->getError());
    }

    return (int) $model->getState('label.id');
};

/** A product's data as the item screen posts it: this run's own SKU and names, its labels and its label settings. */
$productData = static function (string $tag, array $labels = [], array $settings = []) use ($named, $run, &$category): array {
    return [
        'id' => 0, 'state' => 1, 'sku' => 'LB-' . strtoupper($run) . '-' . $tag,
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'labels' => $labels,
        'new_label' => $settings['new'] ?? '', 'new_label_corner' => $settings['new_corner'] ?? '',
        'own_labels' => $settings['own'] ?? [],
        'prices' => [[
            'id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ]],
    ] + $named('LB disposable ' . $tag . ' ' . $run, 'lb-disposable-' . $tag . '-' . $run);
};
$product = static fn (string $tag, array $labels = [], array $settings = []): int => $saveItem($productData($tag, $labels, $settings));

/** A card or page item as the storefront models hand it to Labels: the row's columns and an empty surface map. */
$asItem = static function (int $id) use ($db, $p): object {
    $row = $db->setQuery("SELECT id, created, publish_up, new_label, label_settings FROM `{$p}alfa_items` WHERE id = {$id}")->loadObject();
    $row->surfaces = new SurfaceMap([]);
    $row->price = null;

    return $row;
};
$keys = static fn (array $labels): array => array_map(static fn (Label $label): string => $label->key . '@' . $label->corner->value, $labels);
$places = static fn (array $labels, bool $isListing): array => array_map(static fn (Label $label): string => $label->key . '@' . $label->slotFor($isListing)->value, $labels);
$ownRow = static fn (string $name, string $from = '', string $to = '', array $more = []): array => $more + ['name' => [$defaultKey => $name], 'bg' => '#333', 'color' => '#fff', 'class' => '', 'list_slot' => 'image', 'item_slot' => 'image', 'corner' => 'bottom-right', 'publish_up' => $from, 'publish_down' => $to];

// Every table the labels' and the products' saves write, this process's copies from here (HeldCatalogue), the work
// sealed. First: the copies give the component its settings anew from the copy of the extensions (ProcessSeam), so
// the Options the run sets in memory are set on that record, after it (build 88: set before, they were lost, and the
// New label went from LB5 to LB8).
HeldCatalogue::engage($db);
ProcessSeam::seal();

$params = ComponentHelper::getParams('com_alfa');
$kept = ['days' => $params->get(NewProducts::PARAM_DAYS), 'from' => $params->get(NewProducts::PARAM_FROM), 'new' => $params->get(Labels::PARAM_NEW_LABEL)];
$restore = static function () use ($params, $kept): void {
    $params->set(NewProducts::PARAM_DAYS, $kept['days']);
    $params->set(NewProducts::PARAM_FROM, $kept['from']);
    $params->set(Labels::PARAM_NEW_LABEL, $kept['new']);
    Labels::forget();
};
$params->set(Labels::PARAM_NEW_LABEL, (object) ['name' => (object) [$defaultKey => 'Fresh'], 'bg' => '#1d4ed8', 'color' => '', 'class' => '', 'list_slot' => 'image', 'item_slot' => 'title', 'corner' => 'top-right']);
$params->set(NewProducts::PARAM_DAYS, 0);
$params->set(NewProducts::PARAM_FROM, NewProducts::FROM_CREATED);
Labels::forget();

echo "\nthe New label\n";
$check('[LB4] the New label\'s look while the shop counts no product as new, for a product that always shows it', [Labels::newLabel()->name, Labels::newLabel()->itemSlot], ['Fresh', 'title']);
$params->set(NewProducts::PARAM_DAYS, 30);
Labels::forget();
$check('[LB4] the New label as the Options set it', [Labels::newLabel()->name, Labels::newLabel()->bg, Labels::newLabel()->corner->value, Labels::newLabel()->itemSlot], ['Fresh', '#1d4ed8', 'top-right', 'title']);
$params->set(Labels::PARAM_NEW_LABEL, null);
Labels::forget();
$check('[LB4] until the Options are saved once, the New label is the Options form\'s default', Labels::newLabel()->name, ComponentOptions::defaults()[Labels::PARAM_NEW_LABEL]['name']);
$params->set(Labels::PARAM_NEW_LABEL, (object) ['name' => (object) [$defaultKey => 'Fresh'], 'bg' => '#1d4ed8', 'color' => '', 'class' => '', 'list_slot' => 'image', 'item_slot' => 'title', 'corner' => 'top-right']);
Labels::forget();

$result = ['error' => 'not run'];
$offsetKept = $app->get('offset');

$runSuperUser = OwnShop::superUser($db, 'item-labels');
$category = OwnCatalogue::category($db, name: 'LB category ' . $run);

try {
    // The shop's labels of this run: Black Friday, filterable; Bestseller, cards only, in the bottom left, not a filter;
    // Soon, unpublished.
    $lBf = $saveLabel(['tag' => 'bf']);
    $lHot = $saveLabel(['tag' => 'hot', 'corner' => 'bottom-left', 'item_slot' => '', 'filterable' => 0]);
    $lSoon = $saveLabel(['tag' => 'soon', 'state' => 0]);
    Labels::forget();

    $mine = [$lBf, $lHot, $lSoon];
    $shopLabels = [
        'published' => array_values(array_intersect(array_keys(Labels::predefined()), $mine)),
        'offered' => array_values(array_intersect(array_keys(Labels::all()), $mine)),
        'filterable' => array_values(array_intersect(array_keys(Labels::filterable()), $mine)),
        'names' => [Labels::predefined()[$lBf]->name ?? null, Labels::all()[$lSoon]->state ?? null],
        'hot' => isset(Labels::predefined()[$lHot]) ? [Labels::predefined()[$lHot]->corner->value, Labels::predefined()[$lHot]->shownOn(false)] : null,
    ];

    // A new product ticking Black Friday in the top right and Soon, with its own label inside its dates. The dates post
    // as the operator's local time and are stored as UTC, so each margin is a day, wider than any zone.
    $pTicked = $product('ticked', [$lBf => ['on' => '1', 'corner' => 'top-right'], $lSoon => ['on' => '1', 'corner' => '']], ['own' => [$ownRow('Only here', $shift(-86400), $shift(86400))]]);
    // Its own label's period over; the New label never.
    $pOver = $product('over', [], ['new' => '0', 'own' => [$ownRow('Only here', '', $shift(-86400))]]);
    // Its own label not yet begun; nothing ticked; made sixty days ago.
    $pLater = $product('later', [], ['own' => [$ownRow('Only here', $shift(86400))]]);
    ProcessSeam::update('alfa_items', ['created' => $shift(-60 * 86400)], ['id' => $pLater]);
    // Bestseller ticked, in its own corner (bottom left), shown on cards only.
    $pHot = $product('hot', [$lHot => ['on' => '1', 'corner' => '']]);
    // The New label always, on a product made sixty days ago; never, on a product made today.
    $pAlways = $product('always', [], ['new' => '1']);
    ProcessSeam::update('alfa_items', ['created' => $shift(-60 * 86400)], ['id' => $pAlways]);
    $pNever = $product('never', [], ['new' => '0']);
    // Three own labels: one always, one over, one begun that shows on the page only, beside the add-to-cart.
    $pMany = $product('many', [], ['new' => '0', 'own' => [
        $ownRow('Always'),
        $ownRow('Over', '', $shift(-86400)),
        $ownRow('Begun', $shift(-86400), '', ['list_slot' => '', 'item_slot' => 'buy-form']),
    ]]);
    // Black Friday moved on this product's card beside the title and on its page near the add-to-cart, in the label's
    // own corner.
    $pPlaced = $product('placed', [$lBf => ['on' => '1', 'corner' => '', 'list_slot' => 'title', 'item_slot' => 'near-add-to-cart']], ['new' => '0']);
    // A write in the REST item's shape: ids, with the corners and the places apart; Bestseller, not shown on product
    // pages, shown on this one's.
    $pRest = $product('rest', ItemLabels::formValue(rows: ItemLabels::posted(
        labels: [$lBf, $lHot],
        corners: [$lHot => 'top-right'],
        listSlots: [$lHot => 'buy-form'],
        itemSlots: [$lBf => 'title', $lHot => 'title'],
    )), ['new' => '0']);
    // The batch: one product already showing Black Friday as the label, one showing nothing.
    $pBatchA = $product('batch-a', [$lBf => ['on' => '1']], ['new' => '0']);
    $pBatchB = $product('batch-b', [], ['new' => '0']);
    // A product that turns Bestseller off where its categories would show it, and ticks none.
    $pHides = $product('hides', [$lHot => ['hidden' => '1']], ['new' => '0']);

    $products = [$pTicked, $pOver, $pLater, $pHot, $pAlways, $pNever, $pMany, $pPlaced, $pRest, $pBatchA, $pBatchB, $pHides];
    echo 'fixture ids: labels=' . implode(',', $mine) . ' items=' . implode(',', $products) . " (in this process's copies)\n";

    $rows = ItemLabels::forItems(db: $db, itemIds: [$pTicked, $pOver, $pLater, $pHot]);
    $stored = [];

    foreach ([$pTicked, $pOver, $pLater, $pHot] as $id) {
        $stored[] = $rows[$id] ?? [];
        $stored[] = $db->setQuery("SELECT label_settings FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult();
    }

    // The New choice in its column: as the shop, never, always.
    $newColumn = [];

    foreach ([$pTicked, $pOver, $pAlways] as $id) {
        $newColumn[] = $db->setQuery("SELECT new_label FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult();
    }

    // The admin form's values from the rows and the settings, and the REST item's shape of them. The REST view by the
    // name its file has, which the autoloader finds it by (the class is declared JsonApiView).
    $itemsApiView = 'Alfa\\Component\\Alfa\\Api\\View\\Items\\JsonapiView';
    $restOf = static function (array $labels) use ($itemsApiView): array {
        $view = new $itemsApiView(['contentType' => 'items', 'base_path' => JPATH_API . '/components/com_alfa']);
        $prepared = (new \ReflectionMethod($view, 'prepareItem'))->invoke($view, (object) ['labels' => $labels]);

        return [$prepared->labels, (array) $prepared->label_corners, (array) $prepared->label_list_slots, (array) $prepared->label_item_slots, $prepared->hidden_labels];
    };
    $restSettingsOf = static function (object $form) use ($itemsApiView): array {
        $view = new $itemsApiView(['contentType' => 'items', 'base_path' => JPATH_API . '/components/com_alfa']);
        $prepared = (new \ReflectionMethod($view, 'prepareItem'))->invoke($view, (object) [
            'new_label' => $form->new_label, 'new_label_corner' => $form->new_label_corner, 'own_labels' => $form->own_labels,
        ]);

        return [$prepared->new_label, $prepared->new_label_corner, array_map(static fn (array $own): array => [
            (array) $own['name'], $own['corner'], $own['list_slot'],
            $own['publish_up'] === null ? null : \strlen($own['publish_up']), $own['publish_down'] === null ? null : \strlen($own['publish_down']),
        ], $prepared->own_labels)];
    };
    $form = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getItem($pTicked);
    $restForm = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getItem($pRest);
    $hidesForm = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getItem($pHides);
    $formValues = [
        'labels' => $form->labels,
        'rest' => $restOf($form->labels),
        'hides' => [$hidesForm->labels, $restOf($hidesForm->labels)],
        'new' => [$form->new_label, $form->new_label_corner],
        'own' => [\count($form->own_labels), $form->own_labels[0]['name'] ?? null, $form->own_labels[0]['corner'] ?? null, \strlen((string) ($form->own_labels[0]['publish_up'] ?? ''))],
        'restWrite' => [ItemLabels::forItems(db: $db, itemIds: [$pRest])[$pRest] ?? [], $restOf($restForm->labels)],
        'restSettings' => [$restSettingsOf($form), $restSettingsOf($factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getItem($pAlways))],
    ];

    // A REST write that sends null for the New label's choice, its corner and the own labels: as the shop, as the
    // label, none, where the form alone would keep the stored ones.
    $pReset = $product('reset', [], ['new' => '1', 'new_corner' => 'bottom-left', 'own' => [$ownRow('Gone')]]);
    $resetBefore = $db->setQuery("SELECT new_label, label_settings FROM `{$p}alfa_items` WHERE id = {$pReset}")->loadRow();
    $wire = ['new_label' => null, 'new_label_corner' => null, 'own_labels' => null];
    $saveItem(['id' => $pReset] + ItemLabels::fromWire(data: $wire + $productData('reset'), body: $wire));
    $restReset = [$resetBefore, $db->setQuery("SELECT new_label, label_settings FROM `{$p}alfa_items` WHERE id = {$pReset}")->loadRow()];

    // What the card and the page show, at thirty days.
    Labels::forget();
    $params->set(NewProducts::PARAM_DAYS, 30);
    $shown = [];

    foreach (['ticked' => $pTicked, 'over' => $pOver, 'later' => $pLater, 'hot' => $pHot, 'always' => $pAlways, 'never' => $pNever] as $name => $id) {
        $shown[$name] = ['card' => $keys(Labels::of($asItem($id), true, $now)), 'page' => $keys(Labels::of($asItem($id), false, $now))];
    }

    $many = ['card' => $places(Labels::of($asItem($pMany), true, $now), true), 'page' => $places(Labels::of($asItem($pMany), false, $now), false)];
    $placed = ['card' => $places(Labels::of($asItem($pPlaced), true, $now), true), 'page' => $places(Labels::of($asItem($pPlaced), false, $now), false)];
    $restShown = ['card' => $places(Labels::of($asItem($pRest), true, $now), true), 'page' => $places(Labels::of($asItem($pRest), false, $now), false)];

    // The same products once the shop counts no product as new, and at a moment past the own label.
    Labels::forget();
    $params->set(NewProducts::PARAM_DAYS, 0);
    $noDays = $keys(Labels::of($asItem($pTicked), true, $now));
    $noDaysChoices = [$keys(Labels::of($asItem($pAlways), true, $now)), $keys(Labels::of($asItem($pNever), true, $now))];
    $params->set(NewProducts::PARAM_DAYS, 30);
    Labels::forget();
    $later = $keys(Labels::of($asItem($pTicked), true, $now));
    $later = [$later, $keys(Labels::of($asItem($pTicked), true, $shift(3 * 86400)))];

    // The card's slots, and the page's of the product that moved Black Friday.
    Labels::forget();
    $card = $asItem($pTicked);
    Labels::contribute(item: $card, isListing: true);
    $image = array_map(static fn (array $d): array => [$d['layout'], $d['layoutData']['corner'], $keys($d['layoutData']['labels'])], $card->surfaces['image']);
    $slotsOf = static fn (object $item): array => array_map(static fn (array $list): array => array_map(static fn (array $d): array => [$d['layoutData']['corner'], $keys($d['layoutData']['labels'])], $list), $item->surfaces->toArray());
    $page = $asItem($pTicked);
    Labels::contribute(item: $page, isListing: false);
    $pageSlots = $slotsOf($page);
    $placedPage = $asItem($pPlaced);
    Labels::contribute(item: $placedPage, isListing: false);
    $placedCard = $asItem($pPlaced);
    Labels::contribute(item: $placedCard, isListing: true);
    $placedSlots = ['page' => $slotsOf($placedPage), 'card' => $slotsOf($placedCard)];

    // One query for three products.
    Labels::forget();
    Labels::predefined();
    $monitor = new DebugMonitor();
    $three = ProcessSeam::monitored($db, $monitor, static function () use ($pTicked, $pOver, $pHot, $asItem, $now): array {
        Labels::warm([$pTicked, $pOver, $pHot]);

        return [\count(Labels::of($asItem($pTicked), true, $now)), \count(Labels::of($asItem($pOver), true, $now)), \count(Labels::of($asItem($pHot), true, $now))];
    });
    $labelQueries = \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'alfa_item_labels')));

    // The Products list's batch: Black Friday and Bestseller beside the title on both products, then Black Friday in
    // the bottom right on the first, its place kept.
    $batchModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $batched = [$batchModel->batch(['label_add' => [$lBf, $lHot], 'label_place' => ['list_slot' => '', 'item_slot' => 'title', 'corner' => '']], [$pBatchA, $pBatchB], [])];
    $batched[] = ItemLabels::forItems(db: $db, itemIds: [$pBatchA, $pBatchB]);
    $batched[] = $batchModel->batch(['label_add' => [$lBf], 'label_place' => ['list_slot' => 'buy-form', 'item_slot' => '', 'corner' => 'bottom-right']], [$pBatchA], []);
    $batched[] = ItemLabels::forItems(db: $db, itemIds: [$pBatchA])[$pBatchA] ?? [];

    // A product saved by code (ItemWriteService), on a site whose time zone is not UTC: its stored dates (UTC) are
    // laid back and must not be turned again by the form's user_utc filter. The dates are written straight into the
    // row, as stored.
    $pDated = $product('dated', [], ['new' => '0']);
    $datedOwn = ItemLabels::settingsPosted(newCorner: '', own: [$ownRow('Dated', '2026-12-02 09:00:00', '2026-12-24 18:00:00')]);
    ProcessSeam::update('alfa_items', ['publish_up' => '2026-12-01 10:00:00', 'publish_down' => '2027-01-31 22:00:00', 'label_settings' => $datedOwn], ['id' => $pDated]);
    $app->set('offset', 'Europe/Athens');
    $datedSaved = ItemWriteService::change($pDated)->set('sku', 'LB-' . strtoupper($run) . '-DATED-2')->save();
    $app->set('offset', $offsetKept);
    $datedRow = $db->setQuery("SELECT sku, publish_up, publish_down, label_settings FROM `{$p}alfa_items` WHERE id = {$pDated}")->loadAssoc();
    $datedOwnAfter = ItemLabels::settingsOf($datedRow['label_settings'] ?? null)['own'][0] ?? [];
    $dated = [
        $datedSaved->saved ? 'saved' : implode(' ', array_map('strval', $datedSaved->refusals)),
        $datedRow['sku'] ?? null,
        $datedRow['publish_up'] ?? null,
        $datedRow['publish_down'] ?? null,
        [$datedOwnAfter['publish_up'] ?? null, $datedOwnAfter['publish_down'] ?? null],
    ];

    // The Products list's chips of two products, read in one query.
    $chipSettings = [];

    foreach ([$pTicked, $pMany] as $id) {
        $chipSettings[$id] = $db->setQuery("SELECT label_settings FROM `{$p}alfa_items` WHERE id = {$id}")->loadResult();
    }

    $monitor = new DebugMonitor();
    $chips = ProcessSeam::monitored($db, $monitor, static fn (): array => ItemLabels::chips(db: $db, settings: $chipSettings, now: $now));
    $chipQueries = \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'alfa_item_labels')));
    $chips = array_map(static fn (array $list): array => array_map(static fn (array $chip): array => [$chip['name'], $chip['now']], $list), $chips);

    // The catalogue list filtered by a label, and the labels facet: the storefront listing model over this run's
    // first four products alone (filter.id), nothing drawn, no media, no prices.
    $listed = static function (array $state) use ($factory, $pTicked, $pOver, $pLater, $pHot): object {
        $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
        $model->setState('filter.id', [$pTicked, $pOver, $pLater, $pHot]);
        $model->setState('plugin.layouts', false);
        $model->setState('list.media', false);
        $model->setState('list.price', false);
        $model->setState('list.limit', 0);
        $model->setState('list.start', 0);

        foreach ($state as $key => $value) {
            $model->setState($key, $value);
        }

        return $model;
    };
    $ids = static fn (array $items): array => array_values(array_map(static fn (object $item): int => (int) $item->id, $items));
    $filtered = ['error' => null];

    try {
        Labels::forget();
        $byBf = $listed(['filter.label' => [$lBf]]);
        $filtered['bf'] = $ids($byBf->getItems() ?: []);
        $filtered['hot'] = $ids($listed(['filter.label' => [$lHot]])->getItems() ?: []);
        $filtered['either'] = $ids($listed(['filter.label' => [$lBf, $lHot]])->getItems() ?: []);
        $facet = $listed([])->getAvailableLabels(withCounts: true);
        $filtered['facet'] = array_map(static fn (array $row): array => [$row['name'], $row['count'] ?? null], array_intersect_key($facet, array_flip($mine)));
        $filtered['new'] = $ids($listed(['filter.new' => 1])->getItems() ?: []);
        // The New choices: the product as the shop made today, always new, and never new (two of them), at thirty days
        // and at none.
        $chose = ['filter.new' => 1, 'filter.id' => [$pTicked, $pAlways, $pNever, $pOver]];
        $filtered['chose'] = $ids($listed($chose)->getItems() ?: []);
        $params->set(NewProducts::PARAM_DAYS, 0);
        $filtered['choseNoDays'] = $ids($listed($chose)->getItems() ?: []);
        $params->set(NewProducts::PARAM_DAYS, 30);
    } catch (\Throwable $e) {
        // A failure to build or run the storefront model is a failure of the arm, read below as one.
        $filtered['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    // [LB13] A label Not shown automatically, through the storefront models: the product page of the product with
    // Bestseller ticked, which the label does not show on pages, and the card of the product whose own label Begun is
    // off the cards, with its slots drawn as the listing draws them.
    $notShown = ['error' => null];

    try {
        Labels::forget();
        $carriedOf = static fn (object $item, bool $isListing): array => array_map(
            static fn (Label $label): array => [$label->key, $label->name, $label->shownOn($isListing)],
            array_values(array_filter((array) ($item->labels ?? []), static fn (mixed $label): bool => $label instanceof Label)),
        );
        $onSlots = static function (object $item): array {
            $onSlot = [];

            foreach ($item->surfaces ?? [] as $descriptors) {
                foreach ((array) $descriptors as $descriptor) {
                    foreach ((array) ($descriptor['layoutData']['labels'] ?? []) as $label) {
                        // A discount of the shop's own may wear its sale tag on the page: not this run's.
                        if ($label instanceof Label && $label->kind !== Label::KIND_SALE) {
                            $onSlot[] = $label->key;
                        }
                    }
                }
            }

            sort($onSlot);

            return $onSlot;
        };
        $page = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($pHot);
        $card = ($listed(['filter.id' => [$pMany], 'plugin.layouts' => true])->getItems() ?: [null])[0];
        $notShown['page'] = \is_object($page) ? ['labels' => $carriedOf($page, false), 'slots' => $onSlots($page)] : null;
        $notShown['card'] = \is_object($card) ? ['labels' => $carriedOf($card, true), 'slots' => $onSlots($card)] : null;
    } catch (\Throwable $e) {
        $notShown['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $result = ['notShown' => $notShown, 'shop' => $shopLabels, 'stored' => $stored, 'newColumn' => $newColumn, 'form' => $formValues, 'shown' => $shown, 'many' => $many, 'placed' => $placed, 'restShown' => $restShown, 'restReset' => $restReset, 'dated' => $dated, 'noDays' => $noDays,
        'noDaysChoices' => $noDaysChoices, 'later' => $later, 'image' => $image, 'page' => $pageSlots, 'placedSlots' => $placedSlots, 'three' => $three,
        'queries' => $labelQueries, 'batched' => $batched, 'chips' => $chips, 'chipQueries' => $chipQueries, 'filtered' => $filtered,
        'ids' => ['bf' => $lBf, 'hot' => $lHot, 'soon' => $lSoon, 'ticked' => $pTicked, 'over' => $pOver, 'later' => $pLater, 'phot' => $pHot,
            'many' => $pMany, 'batchA' => $pBatchA, 'batchB' => $pBatchB, 'always' => $pAlways]];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $restore();
    $app->set('offset', $offsetKept);
}

if (isset($result['error'])) {
    $check('the fixtures and the readings', $result, 'readings');
} else {
    ['bf' => $lBf, 'hot' => $lHot, 'soon' => $lSoon, 'ticked' => $pTicked, 'over' => $pOver, 'later' => $pLater, 'phot' => $pHot,
        'many' => $pMany, 'batchA' => $pBatchA, 'batchB' => $pBatchB] = $result['ids'];
    $bf = (string) $lBf;
    $hot = (string) $lHot;
    $asLabel = ['corner' => null, 'list_slot' => null, 'item_slot' => null];

    echo "\nthe shop's labels\n";
    $check('[LB4] ★ the published labels in their order, the unpublished one offered to tick but not shown, only Black Friday offered as a filter',
        [$result['shop']['published'], $result['shop']['offered'], $result['shop']['filterable']], [[$lBf, $lHot], [$lBf, $lHot, $lSoon], [$lBf]]);
    $check('[LB4] a label reads its name, its state and its settings', [$result['shop']['names'], $result['shop']['hot']], [['LB disposable bf ' . $run, 0], ['bottom-left', false]]);

    echo "\nthe rows a product keeps\n";
    $check('[LB5] ★ the ticked product keeps Black Friday in the top right and Soon as the label, and its own label in the column',
        [$result['stored'][0], ItemLabels::settingsOf($result['stored'][1])['own'][0]['name'] ?? null, ItemLabels::settingsOf($result['stored'][1])['new']],
        [[$lBf => ['corner' => 'top-right', 'list_slot' => null, 'item_slot' => null], $lSoon => $asLabel], [$defaultKey => 'Only here'], ['corner' => '']]);
    $check('[LB5] the product that never shows the New label has no tick', $result['stored'][2], []);
    $check('[LB5] ★ the New choice in its column: NULL as the shop, 0 never, 1 always',
        array_map(static fn (mixed $value): ?int => $value === null ? null : (int) $value, $result['newColumn']), [null, 0, 1]);
    $check('[LB5] the product ticking nothing keeps only its own label; Bestseller ticked as the label keeps no choice',
        [$result['stored'][4], ItemLabels::settingsOf($result['stored'][5])['own'][0]['corner'] ?? null, $result['stored'][6], $result['stored'][7]], [[], 'bottom-right', [$lHot => $asLabel], null]);
    $check('[LB7] ★ the admin form reads the ticks with their choices, the New choice and the own labels; the REST item states ids, the corners and the places chosen',
        [$result['form']['labels'], $result['form']['rest'], $result['form']['new'], $result['form']['own']],
        [[$lBf => ['on' => 1, 'hidden' => 0, 'corner' => 'top-right', 'list_slot' => '', 'item_slot' => ''], $lSoon => ['on' => 1, 'hidden' => 0, 'corner' => '', 'list_slot' => '', 'item_slot' => '']], [[$lBf, $lSoon], [$lBf => 'top-right'], [], [], []], [null, ''], [1, [$defaultKey => 'Only here'], 'bottom-right', 19]]);
    $check('[LB7] ★ a label the product turns off: hidden and not ticked in the admin form, in the REST item among hidden_labels and not among labels',
        $result['form']['hides'], [[$lHot => ['on' => 0, 'hidden' => 1, 'corner' => '', 'list_slot' => '', 'item_slot' => '']], [[], [], [], [], [$lHot]]]);
    $check('[LB7] ★ the REST item states the New choice (null as the shop, 1 always), the New corner (null as the label) and the own labels with their places and periods (null for no limit)',
        $result['form']['restSettings'], [[null, null, [[[$defaultKey => 'Only here'], 'bottom-right', 'image', 19, 19]]], [1, null, []]]);
    $newOf = static fn (mixed $value): ?int => $value === null ? null : (int) $value;
    $check('[LB7] ★ a REST write of null sets the New label as the shop, its corner as the label and no own label, where the stored ones were set',
        [[$newOf($result['restReset'][0][0]), $result['restReset'][0][1] !== null], [$newOf($result['restReset'][1][0]), $result['restReset'][1][1]]], [[1, true], [null, null]]);
    $check('[LB7] ★ a write in the REST item\'s shape keeps the corner and the places it sent, and the REST item states them back',
        $result['form']['restWrite'], [
            [$lBf => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title'], $lHot => ['corner' => 'top-right', 'list_slot' => 'buy-form', 'item_slot' => 'title']],
            [[$lBf, $lHot], [$lHot => 'top-right'], [$lHot => 'buy-form'], [$lBf => 'title', $lHot => 'title'], []],
        ]);

    echo "\nwhat a product shows\n";
    $check('[LB5] ★ the new product shows the New label, Black Friday in the product\'s corner and its own label, never the unpublished label, on the card and on the page',
        $result['shown']['ticked'], ['card' => ['new@top-right', $bf . '@top-right', 'custom-1@bottom-right'], 'page' => ['new@top-right', $bf . '@top-right', 'custom-1@bottom-right']]);
    $check('[LB5] ★ the product whose own label is over and never shows the New label shows nothing', $result['shown']['over'], ['card' => [], 'page' => []]);
    $check('[LB5] ★ the product made sixty days ago is not new, and its own label has not begun', $result['shown']['later'], ['card' => [], 'page' => []]);
    $check('[LB5] Bestseller shows on the card in its own corner and not on the page', $result['shown']['hot'], ['card' => ['new@top-right', $hot . '@bottom-left'], 'page' => ['new@top-right']]);
    $check('[LB5] ★ the New label always: shown on the product made sixty days ago; never: not shown on the product made today',
        [$result['shown']['always'], $result['shown']['never']], [['card' => ['new@top-right'], 'page' => ['new@top-right']], ['card' => [], 'page' => []]]);
    $check('[LB5] ★ with no days the New label goes from the product as the shop, stays on the one that always shows it, and the one that never shows it shows none',
        [$result['noDays'], $result['noDaysChoices']], [[$bf . '@top-right', 'custom-1@bottom-right'], [['new@top-right'], []]]);
    $check('[LB5] ★ three days on, the own label is over', $result['later'], [['new@top-right', $bf . '@top-right', 'custom-1@bottom-right'], ['new@top-right', $bf . '@top-right']]);
    $check('[LB5] ★ several own labels: each by its order, the one over left out, the one off the cards on the page only, at its place',
        $result['many'], ['card' => ['custom-1@image'], 'page' => ['custom-1@image', 'custom-3@buy-form']]);
    $check('[LB5] ★ a label the product moved stands at the product\'s places on the card and on the page',
        $result['placed'], ['card' => [$bf . '@title'], 'page' => [$bf . '@near-add-to-cart']]);
    $check('[LB5] ★ a label the shop does not show on product pages shows on the page of a product that places it there',
        $result['restShown'], ['card' => [$bf . '@image', $hot . '@buy-form'], 'page' => [$bf . '@title', $hot . '@title']]);

    echo "\nthe slots\n";
    $check('[LB6] ★ the card\'s image slot holds one stack per corner: the New label and Black Friday together in the top right, the own label in the bottom right',
        $result['image'], [['item.labels', 'top-right', ['new@top-right', $bf . '@top-right']], ['item.labels', 'bottom-right', ['custom-1@bottom-right']]]);
    $check('[LB6] ★ on the page the New label stands in the title slot, in a row without a corner, and the others in the image slot',
        $result['page'], ['title' => [['', ['new@top-right']]], 'image' => [['top-right', [$bf . '@top-right']], ['bottom-right', ['custom-1@bottom-right']]]]);
    $check('[LB6] ★ the moved label: in the near-add-to-cart slot of the page and in the title slot of the card, each without a corner',
        $result['placedSlots'], ['page' => ['near-add-to-cart' => [['', [$bf . '@top-left']]]], 'card' => ['title' => [['', [$bf . '@top-left']]]]]);

    echo "\nwhat the list pays\n";
    $check('[LB7] ★ the ticks of three products are read in one query, and each product then answers without one', [$result['queries'], $result['three']], [1, [3, 0, 2]]);

    echo "\nthe batch\n";
    $check('[LB9] ★ the batch gives Black Friday and Bestseller beside the title on both products, the one that already showed Black Friday too',
        [$result['batched'][0], $result['batched'][1]], [true, [
            $pBatchA => [$lBf => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title'], $lHot => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title']],
            $pBatchB => [$lBf => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title'], $lHot => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title']],
        ]]);
    $check('[LB9] ★ a later batch that chooses a corner and a card place keeps the page place, and leaves the other label as it was',
        [$result['batched'][2], $result['batched'][3]], [true, [$lBf => ['corner' => 'bottom-right', 'list_slot' => 'buy-form', 'item_slot' => 'title'], $lHot => ['corner' => null, 'list_slot' => null, 'item_slot' => 'title']]]);

    echo "\na product saved by code\n";
    $check('[LB11] ★ a product saved by code on a site in Europe/Athens keeps its stored dates: publishing and its own label\'s period, only the SKU it was given changes',
        $result['dated'], ['saved', 'LB-' . strtoupper($run) . '-DATED-2', '2026-12-01 10:00:00', '2027-01-31 22:00:00', ['2026-12-02 09:00:00', '2026-12-24 18:00:00']]);

    echo "\nthe Products list's chips\n";
    $check('[LB10] ★ the chips of two products are read in one query: the shop\'s labels in their order then the own, the unpublished one and an own label over not shown now',
        [$result['chipQueries'], $result['chips']], [1, [
            $pTicked => [['LB disposable bf ' . $run, true], ['LB disposable soon ' . $run, false], ['Only here', true]],
            $pMany => [['Always', true], ['Over', false], ['Begun', true]],
        ]]);

    echo "\nthe filter\n";

    if ($result['filtered']['error'] !== null) {
        $check('[LB8] ★ the storefront listing model runs in this process', $result['filtered']['error'], null);
    } else {
        $check('[LB8] ★ filtered by Black Friday the list holds the product that ticks it and not the others', $result['filtered']['bf'], [$pTicked]);
        $either = $result['filtered']['either'];
        sort($either);
        $check('[LB8] ★ filtered by Bestseller, the product that ticks it; by either, both', [$result['filtered']['hot'], $either], [[$pHot], [$pTicked, $pHot]]);
        $check('[LB8] ★ the labels facet offers Black Friday with one product and not the label that filters nothing', $result['filtered']['facet'], [$lBf => ['LB disposable bf ' . $run, 1]]);
        $check('[LB8] ★ the new-arrivals filter keeps the products made today and drops the one made sixty days ago', [\in_array($pTicked, $result['filtered']['new'], true), \in_array($pHot, $result['filtered']['new'], true), \in_array($pLater, $result['filtered']['new'], true)], [true, true, false]);
        $chose = $result['filtered']['chose'];
        sort($chose);
        $keptNew = [$pTicked, $result['ids']['always']];
        sort($keptNew);
        $check('[LB8] ★ it counts a product as its New choice says: the one always new is kept though made sixty days ago, the two never new are dropped though made today', $chose, $keptNew);
        $check('[LB8] ★ with no days it keeps the product always new alone', $result['filtered']['choseNoDays'], [$result['ids']['always']]);
    }
}

echo "\na label not shown automatically\n";

if (isset($result['notShown'])) {
    if ($result['notShown']['error'] !== null) {
        $check('[LB13] ★ the storefront models run in this process', $result['notShown']['error'], null);
    } else {
        $check('[LB13] ★ the product page: Bestseller, Not shown automatically on pages, is in $item->labels and says it is not drawn by itself; only the New label stands on a slot',
            $result['notShown']['page'], ['labels' => [['new', 'Fresh', true], [(string) $result['ids']['hot'], 'LB disposable hot ' . $run, false]], 'slots' => ['new']]);
        $check('[LB13] ★ a card: the own label Begun, off the cards, is in $item->labels and says it is not drawn by itself; only Always stands on a slot',
            $result['notShown']['card'], ['labels' => [['custom-1', 'Always', true], ['custom-3', 'Begun', false]], 'slots' => ['custom-1']]);
    }
}

// [LB12] The item form as the REST API builds and filters it, as the API application, with a Super User of the run's own:
// the product's publish_up and its own labels' periods in the shapes a REST client sends them. Nothing is saved.
echo "\na REST write's dates\n";
$apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);
$restDates = ['error' => null];
$ownForm = null;

try {
    $superId = $runSuperUser;
    Factory::$application = $apiApp;
    $apiApp->loadLanguage($english);
    $apiApp->loadIdentity(new User($superId));
    $zone = (string) $apiApp->getIdentity()->getParam('timezone', $apiApp->get('offset'));
    $payload = [
        'publish_up' => '2026-12-05T08:30:00Z',
        'own_labels' => [
            ['name' => [$defaultKey => 'Rest dated'], 'publish_up' => '2026-12-01T10:00:00Z', 'publish_down' => '2026-12-24T18:00:00+02:00'],
            ['name' => [$defaultKey => 'Rest local'], 'publish_up' => '2026-12-02 09:00:00', 'publish_down' => '2026-12-03'],
        ],
    ];
    $restModel = $apiApp->bootComponent('com_alfa')->getMVCFactory()->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $restForm = $restModel->getForm($payload, false);
    $ownForm = $restForm->getField('own_labels')->loadSubForm();
    $filtered = $restForm->filter($payload);
    $own = ItemLabels::settingsOf(ItemLabels::settingsPosted(newCorner: '', own: $filtered['own_labels'] ?? []))['own'];
    $restDates['got'] = [
        $filtered['publish_up'] ?? null,
        array_map(static fn (array $row): array => [$row['publish_up'] ?? null, $row['publish_down'] ?? null], $own),
    ];
    $restDates['want'] = [
        '2026-12-05 08:30:00',
        [
            ['2026-12-01 10:00:00', '2026-12-24 16:00:00'],
            [Factory::getDate('2026-12-02 09:00:00', $zone)->toSql(), Factory::getDate('2026-12-03', $zone)->toSql()],
        ],
    ];
    $restDates['zone'] = $zone;
} catch (\Throwable $e) {
    $restDates['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
} finally {
    Factory::$application = $app;

    // The own labels' form is one per process: the operator's date order back for whatever runs after.
    foreach (['publish_up', 'publish_down'] as $name) {
        $ownForm?->setFieldAttribute($name, 'translateformat', 'true');
    }
}

if ($restDates['error'] !== null) {
    $check('[LB12] ★ the REST API reads a write\'s dates', $restDates['error'], null);
} else {
    echo "  note the API user's time zone: {$restDates['zone']}\n";
    $check('[LB12] ★ a REST write\'s own label periods are read as its publish_up is: with Z or an offset that moment, without one in the API user\'s time zone, a day alone its start',
        $restDates['got'], $restDates['want']);
}

// [LB14] A label's look, written once in label_look.xml, as the screens build their forms: the Options' New label (the
// component's config.xml read as com_config reads it), a shop's label (the label model's form) and a product's own
// labels (the product form's rows). Nothing is saved.
echo "\nthe look written once\n";
$look = ['error' => null];

try {
    /**
     * A form's fields in its XML as built, in order: each one's name, type and label.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    $fieldsOf = static fn (\SimpleXMLElement $xml, string $path = '//field'): array => array_values(array_map(
        static fn (\SimpleXMLElement $field): array => [(string) $field['name'], (string) $field['type'], (string) $field['label']],
        $xml->xpath($path) ?: [],
    ));
    $lookFile = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/label_look.xml');
    $options = new Form('com_config.component', ['control' => 'jform']);
    $options->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/config.xml', false, '/config');
    $newLabel = $options->getField('new_label');
    $labelForm = $factory->createModel('Label', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $ownRows = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getForm([], false)?->getField('own_labels');
    $look = [
        'error' => null,
        'written' => $lookFile instanceof \SimpleXMLElement ? $fieldsOf($lookFile, '/form/field') : [],
        'built' => [
            'options' => $newLabel instanceof SubformField ? $fieldsOf($newLabel->loadSubForm()->getXml()) : [],
            'label' => $labelForm instanceof Form ? $fieldsOf($labelForm->getXml()) : [],
            'own' => $ownRows instanceof SubformField ? $fieldsOf($ownRows->loadSubForm()->getXml()) : [],
        ],
        // What the label's screen draws, in its order.
        'drawn' => preg_match_all("/renderField\('(\w+)'\)/", (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/label/edit.php'), $drawn) > 0 ? $drawn[1] : [],
        'names' => [
            'label' => $labelForm instanceof Form ? [(string) $labelForm->getFieldAttribute('name', 'multilingual_table'), (string) $labelForm->getFieldAttribute('name', 'required'), (string) $labelForm->getFieldAttribute('name', 'filter')] : [],
            'own' => $ownRows instanceof SubformField ? [(string) $ownRows->loadSubForm()->getFieldAttribute('name', 'content_text'), (string) $ownRows->loadSubForm()->getFieldAttribute('name', 'filter')] : [],
        ],
    ];
} catch (\Throwable $e) {
    $look['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
}

if ($look['error'] !== null) {
    $check('[LB14] ★ the three forms are built', $look['error'], null);
} else {
    $check('[LB14] ★ label_look.xml writes the seven fields of a label\'s look', array_column($look['written'], 0), ['name', 'bg', 'color', 'class', 'list_slot', 'item_slot', 'corner']);
    $check('[LB14] ★ the Options\' New label, a shop\'s label and a product\'s own labels hold them first, in its order, of its types and labels',
        array_map(static fn (array $fields): array => \array_slice($fields, 0, 7), $look['built']), ['options' => $look['written'], 'label' => $look['written'], 'own' => $look['written']]);
    // The name's field per content language is the name's own, drawn in its place.
    $ofLabel = array_values(array_filter(
        \array_slice($look['built']['label'], 7),
        static fn (array $field): bool => preg_match('/^name_[a-z]{2,3}_[a-z]{2,4}$/', $field[0]) !== 1,
    ));
    $check('[LB14] ★ each form\'s own fields after them: none in the Options, a label\'s id, note, categories, filter switch, publishing and record, an own label\'s period', [
        array_column(\array_slice($look['built']['options'], 7), 0),
        array_column($ofLabel, 0),
        array_column(\array_slice($look['built']['own'], 7), 0),
    ], [[], [
        'id', 'record_note', 'categories', 'with_subcategories', 'excluded_categories', 'filterable', 'state', 'publish_up', 'publish_down',
        'created_by', 'modified_by', 'modified', 'checked_out', 'checked_out_time',
    ], ['publish_up', 'publish_down']]);
    $seen = array_column(array_filter([...$look['written'], ...$ofLabel], static fn (array $field): bool => $field[1] !== 'hidden'), 0);
    $check('[LB14] ★ the label\'s screen draws every field of its form a person sees, each once',
        [array_values(array_diff($seen, $look['drawn'])), array_values(array_diff($look['drawn'], $seen)), \count($look['drawn'])], [[], [], \count($seen)]);
    $check('[LB14] each form\'s own on the look\'s name: a label\'s in the language tables, required, as safe HTML; an own label\'s shows the shop\'s text faintly',
        $look['names'], ['label' => ['#__alfa_labels', 'true', 'safehtml'], 'own' => ['true', 'string']]);
}

echo "\nthe tables as they were\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed and no table of the shop\'s was reached: the labels and the products were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nitem labels: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
