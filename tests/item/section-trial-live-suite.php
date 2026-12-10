<?php

/**
 * A SECTION'S TRY ON A PRODUCT, ITS CHECKS AND THE TEMPLATE NOTICE, ON A SHOP'S OWN DATABASE.
 *
 * The section form's task pagesection.trial reads the posted section through the section form's filter, as a save
 * does, and answers with SectionTrial::run() for a visitor of SectionTrialVisitor::of(); its variables task answers the
 * checks with SectionchecksField::checksData(); a write of the sections leaves SectionTemplateCheck::notify() waiting
 * for its commit. This suite runs those same calls on records of its own.
 *
 *   [TL1] ★ a section of {ashipping} alone, tried on a product: shown, titled with the storefront's heading of the
 *         shipping methods (Shipping methods in en-GB, read from the storefront's language file, never the key); its
 *         body draws the block, and by name lists the published methods the product can use, an unpublished one left
 *         out and told why.
 *   [TL2] ★ a section of one category, except in another: shown on a product of the category; not shown on a product
 *         outside it, nor on one also in the excepted category, each with its reason naming the category; shown, the
 *         answer holds the section as it stands and the popup draws its card; not shown, nothing under the reasons
 *         (no title, body, method or note, no card).
 *   [TL3] ★ a shipping method of one user group: tried as Not logged in and as that group, the methods the answer
 *         shows are those the storefront's product model offers that visitor, and differ; the guest is told the
 *         method is for that group.
 *   [TL4] ★ the checks: a text naming an unpublished method is warned of it; a placement the template's product page
 *         leaves out is named with that page, the sections under the product are not.
 *   [TL5] ★ the template notice: a save leaves its follow waiting for the commit; followed, a published section at a
 *         place the template's page leaves out raises it once, a second follow with nothing changed raises nothing,
 *         and the section moved under the product withdraws it.
 *   [TL6] ★ a product only for some: the answer names whose list turns the visitor away and whom it holds, the
 *         product's own user groups (Super Users), its main category's by the category's name, its own customers by
 *         name; a Super Users visitor opens the first; for every product and visitor the lists' answer is the
 *         catalogue's own (CatalogAccessPolicy::itemAudience() admits him exactly when canSeeItem() does).
 *   [TL7] ★ the language tried (a shop of two languages or more): a section with a text in the default language only,
 *         tried in another, is left out with "no text in" that language and why the default's does not stand in when
 *         the Options leave a missing translation empty, its bare title not drawn (section 164), shown with the default's text when they show it, shown in the
 *         default language; a text of variables that show nothing is the only one blamed on its variables; the answer
 *         names the language; the storefront's reading is put back after; the editor tab's language posted is
 *         tried, one the site has not, or none, is the shop's default.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the run's template folder is gone; the sealed work
 *         ended clean: no row of the shop's changed and nothing was written outside this process's copies
 *         (InventoryFixtures::end())
 *
 * Fixtures: three published categories, three published products that do not track stock, three shipping methods of
 * this run (one open to everyone, one for the Users options' new user group, one unpublished) and the sections this run
 * saves, all written with the notices it raised in this process's copies, the work sealed (InventoryFixtures,
 * ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named; [TL5] runs inside a
 * transaction of its own over the copies, rolled back, since the follow it proves waits for a commit. The site template
 * the checks read is a folder of this run under templates/, holding one product page override, removed at the end; the
 * shop's template is never read or written. Nothing survives the run, no stock is read or moved, no mail is sent.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/section-trial-live-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Field\SectionchecksField;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrialVisitor;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// The administrator's words only, as the form's task starts: the trial loads the storefront's itself ([TL1]).
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The layouts ask the application for its template; from the site docroot an installed one is pinned, as other suites do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

// The identity of the section screen: a Super User of the run's own.
$runSuperUser = OwnShop::superUser($db, 'section-trial-live');
$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($runSuperUser));

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}

echo "A section's Try on a product, its checks and the template notice\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'TL' . $run, superUserId: $runSuperUser);
$tags = MultilingualHelper::getLanguageTags();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();

// The site template the checks read: a folder of this run, never the shop's, pinned as the default site template.
$template = 'alfa_tl_' . $run;
$pageFolder = 'templates/' . $template . '/html/com_alfa/item';
$pageFile = $pageFolder . '/default.php';
$pin = new \ReflectionProperty(PluginLayoutHelper::class, 'siteTemplates');

// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    $pin->setValue(null, [$template]);

    // The place the run's product page leaves out: one no published section of the shop stands at, so the notice
    // answers for the run's section alone.
    $used = array_map(static fn (array $section): string => PageSectionPlacement::of((string) ($section['placement'] ?? ''))->value, PageSectionRecords::published(db: $db));
    $places = [PageSectionPlacement::NearAddToCart, PageSectionPlacement::Specifications, PageSectionPlacement::Title, PageSectionPlacement::Price, PageSectionPlacement::ShortDescription];
    $gap = array_values(array_filter($places, static fn (PageSectionPlacement $place): bool => !\in_array($place->value, $used, true)))[0] ?? null;
    check('fixture: a place no published section of the shop stands at', $gap !== null, true);
    $gap ??= PageSectionPlacement::NearAddToCart;

    // The run's product page prints the sections under the product and every other place but that one.
    $printed = ["<?php echo LayoutHelper::render('item.sections', \$displayData); ?>"];

    foreach ($places as $place) {
        if ($place !== $gap) {
            $printed[] = '<?php echo Surface::render($this->item, ItemSurface::' . $place->surface()->name . '); ?>';
        }
    }

    @mkdir(JPATH_SITE . '/' . $pageFolder, 0755, true);
    check('fixture: the run\'s template has its product page', file_put_contents(JPATH_SITE . '/' . $pageFile, implode("\n", $printed) . "\n") !== false, true);

    // The catalogue: categories A, B (outside the section) and E (Except in); a product in A, one in B, one in A and E.
    [$catA, $catB, $catE] = [$fx->category(state: 1), $fx->category(state: 1), $fx->category(state: 1)];
    $product = static function (int $category) use ($fx): int {
        $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

        return $itemId;
    };
    [$inA, $inB, $inAE] = [$product($catA), $product($catB), $product($catA)];
    $alsoInE = (object) ['item_id' => $inAE, 'category_id' => $catE];
    $db->insertObject('#__alfa_items_categories', $alsoInE);

    // Three shipping methods of the run, named in every language; each scope admits everyone (row 0) but the group's.
    $group = OwnShop::registeredGroup();
    $groupTitle = (string) $db->setQuery('SELECT title FROM ' . $db->quoteName('#__usergroups') . ' WHERE id = ' . $group)->loadResult();
    $carrier = static function (string $label, int $state, int $usergroup) use ($db, $p, $run): array {
        $row = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => $state];
        $db->insertObject('#__alfa_shipments', $row, 'id');
        $id = (int) $row->id;
        $name = 'ALFA TL carrier ' . $label . ' ' . $run;

        foreach (['alfa_shipment_categories' => 'category_id', 'alfa_shipment_manufacturers' => 'manufacturer_id', 'alfa_shipment_users' => 'user_id',
            'alfa_shipment_places' => 'place_id', 'alfa_shipment_usergroups' => 'usergroup_id'] as $table => $column) {
            $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, " . ($column === 'usergroup_id' ? $usergroup : 0) . ')')->execute();
        }

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_shipments\\_%'")->loadColumn() as $table) {
            $columns = preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table) ? $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() : [];

            if (\in_array('id_shipment', $columns, true) && \in_array('name', $columns, true)) {
                $named = (object) ['id_shipment' => $id, 'name' => $name];
                $db->insertObject($table, $named);
            }
        }

        return ['id' => $id, 'name' => $name];
    };
    [$open, $grouped, $off] = [$carrier('open', 1, 0), $carrier('group', 1, $group), $carrier('off', 0, 0)];
    check('fixture: the group is not one a visitor who is not logged in holds', \in_array($group, SectionTrialVisitor::of(db: $db, groupId: 0)->getAuthorisedGroups(), false), false);

    /** The posted section, with its title and body in every language. */
    $posted = static function (string $title, string $body, array $more = []) use ($tags): array {
        $data = $more + ['id' => 0, 'state' => 1, 'access' => 1, 'placement' => 'sections', 'publish_up' => '', 'publish_down' => '',
            'categories' => [], 'with_subcategories' => 1, 'excluded_categories' => []];

        foreach ($tags as $tag) {
            $data['title_' . $tag] = $title;
            $data['body_' . $tag] = $body;
        }

        return $data;
    };

    /** The form's task: the section as a save filters it, tried on the product for a visitor (0: not logged in), in a language. */
    $try = static function (array $posted, int $itemId, int $groupId, string $language = '') use ($db, $factory): array {
        $form = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true])->getForm([], false);
        $data = MultilingualHelper::mergeValidatedFormData((array) $form->filter($posted), $posted, $form);
        $tag = SectionTrial::language(posted: $language);

        return SectionTrial::run(db: $db, section: SectionTrial::sectionOf(data: $data, language: $tag), itemId: $itemId, visitor: SectionTrialVisitor::of(db: $db, groupId: $groupId), visitorName: 'TL', language: $tag);
    };

    /** The run's methods an answer shows, by name. */
    $shownOfRun = static function (array $answer) use ($run): array {
        $names = array_column(array_filter($answer['methods'], static fn (array $method): bool => $method['shown'] && str_contains($method['name'], $run)), 'name');
        sort($names);

        return $names;
    };

    // [TL1] {ashipping} alone.
    $siteFile = JPATH_SITE . '/language/' . $app->getLanguage()->getTag() . '/com_alfa.ini';
    $heading = (string) ((is_file($siteFile) ? parse_ini_file($siteFile) : [])['COM_ALFA_ITEM_SHIPMENT_METHODS'] ?? '');
    $block = $try($posted('', '<p>{ashipping}</p>'), $inA, 0);
    $byName = array_column($block['methods'], null, 'name');
    check('[TL1] ★ shown, titled with the storefront\'s heading (Shipping methods in en-GB), never its key', [
        $block['shown'], $block['reasons'], $block['title'], $app->getLanguage()->getTag() !== 'en-GB' || $heading === 'Shipping methods', trim($block['body']) !== '',
    ], [true, [], $heading, true, true]);
    check('[TL1] ★ the open method is shown; the unpublished one is left out, told why', [
        $byName[$open['name']]['shown'] ?? null,
        $byName[$off['name']] ?? null,
    ], [true, ['kind' => 'shipment', 'name' => $off['name'], 'shown' => false, 'reasons' => [Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_UNPUBLISHED')]]]);
    $names = $try($posted('', '<p>{ashipping show=label}</p>'), $inA, 0);
    check('[TL1] ★ by name the body lists the methods the product can use, and not the unpublished one', [
        $names['title'], str_contains($names['body'], $open['name']), str_contains($names['body'], $off['name']),
    ], [$heading, true, false]);

    // [TL2] a section of category A, except in E.
    $reach = $posted('TL reach ' . $run, '<p>TL reach body</p>', ['categories' => [(string) $catA], 'excluded_categories' => [(string) $catE]]);
    $nameA = (string) (RecordPickerPolicy::categoryNames([$catA])[$catA] ?? '');
    $nameE = (string) (RecordPickerPolicy::categoryNames([$catE])[$catE] ?? '');
    check('fixture: the run\'s categories are named', [str_contains($nameA, $fx->token()), str_contains($nameE, $fx->token())], [true, true]);
    $reached = array_map(static fn (int $itemId): array => $try($reach, $itemId, 0), [$inA, $inB, $inAE]);
    check('[TL2] ★ shown on a product of the category; not on one outside it, nor on one also in Except in, each with its reason', array_map(
        static fn (array $answer): array => array_intersect_key($answer, ['shown' => 0, 'reasons' => 0]),
        $reached,
    ), [
        ['shown' => true, 'reasons' => []],
        ['shown' => false, 'reasons' => [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NOT_IN_BELOW', $nameA)]],
        ['shown' => false, 'reasons' => [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_EXCLUDED', $nameE)]],
    ]);
    check('[TL2] ★ shown: the section as it stands; not shown: nothing under the reasons, no title, body, method or note', array_map(
        static fn (array $answer): array => [$answer['title'], trim($answer['body']) !== '', $answer['methods'], $answer['notes']],
        $reached,
    ), [['TL reach ' . $run, true, [], []], ['', false, [], []], ['', false, [], []]]);
    $drawnAnswer = static fn (array $answer): string => LayoutHelper::render('pagesection.trial', $answer, null, ['component' => 'com_alfa', 'client' => 1]);
    check('[TL2] ★ the popup draws the section\'s card when the page shows it, and nothing under the reasons when it does not', [
        str_contains($drawnAnswer($reached[0]), 'TL reach body'),
        str_contains($drawnAnswer($reached[1]), 'class="card'),
        str_contains($drawnAnswer($reached[1]), 'TL reach ' . $run),
    ], [true, false, false]);

    // [TL3] a method of one group.
    $storefront = static function (int $groupId) use ($db, $factory, $inA, $run): array {
        $model = $factory->createModel('Item', 'Site', ['ignore_request' => true]);
        $model->setCurrentUser(SectionTrialVisitor::of(db: $db, groupId: $groupId));
        $names = array_values(array_filter(array_map(static fn (object $method): string => trim((string) ($method->name ?? '')), ProductMethods::of(kind: ProductMethods::SHIPMENT, item: $model->getItem($inA))), static fn (string $name): bool => str_contains($name, $run)));
        sort($names);

        return $names;
    };
    $asGuest = $try($posted('', '<p>{ashipping show=label}</p>'), $inA, 0);
    $asGroup = $try($posted('', '<p>{ashipping show=label}</p>'), $inA, $group);
    $both = [$open['name'], $grouped['name']];
    sort($both);
    check('[TL3] ★ the methods shown are those the storefront offers each visitor, and differ: the group\'s method for the group only', [
        $shownOfRun($asGuest), $storefront(0), $shownOfRun($asGroup), $storefront($group),
        str_contains($asGuest['body'], $grouped['name']), str_contains($asGroup['body'], $grouped['name']),
    ], [[$open['name']], [$open['name']], $both, $both, false, true]);
    check('[TL3] ★ the guest is told the method is for that group', array_column($asGuest['methods'], 'reasons', 'name')[$grouped['name']] ?? null, [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_GROUPS', $groupTitle)]);

    // [TL4] the checks.
    $checks = static fn (string $placement): array => SectionchecksField::checksData(placement: $placement, texts: ['<p>{ashipping ' . $off['id'] . '}</p>']);
    [$under, $left] = [$checks(PageSectionPlacement::Sections->value), $checks($gap->value)];
    check('[TL4] ★ a text naming the unpublished method is warned of it', array_column($under['warnings'], 'text'), [Text::sprintf('COM_ALFA_PAGESECTION_METHOD_UNPUBLISHED', '{ashipping ' . $off['id'] . '}', $off['name'])]);
    check('[TL4] ★ the placement changes the answer: the place the page leaves out names the page, the sections under the product nothing', [
        $under['template'], \count($left['template']), str_contains($left['template'][0] ?? '', $pageFile), array_column($left['warnings'], 'text') === array_column($under['warnings'], 'text'),
    ], [[], 1, true, true]);

    // [TL5] the template notice, followed as the deferred work after a write follows it.
    $follow = static function () use ($db): void {
        PageSectionRecords::forget();
        SectionTemplateCheck::notify(db: $db);
    };
    $pushes = static fn (): int => \count(array_filter(PostCommit::journaled($db), static fn (array $entry): bool => ($entry['op']['op'] ?? '') === 'push' && ($entry['op']['key'] ?? '') === SectionTemplateCheck::NOTICE));
    $save = static function (array $data) use ($factory): int {
        $model = $factory->createModel('Pagesection', 'Administrator', ['ignore_request' => true]);

        // Saved as the screen saves it, the dates left out (none), the key made from the title unless given.
        return $model->save(array_diff_key($data, ['publish_up' => 0, 'publish_down' => 0]) + ['section_key' => '']) ? (int) $model->getState('pagesection.id') : 0;
    };

    // Inside a transaction of this arm's own over the copies, closed as the product closes a level
    // (TransactionState::rollBackLevel()) and rolled back with the section and the notice: the follow a save leaves
    // waits for a commit, which is what is proven.
    $db->transactionStart(true);

    try {
        $follow();
        check('fixture: with the run\'s template and no section of the run, nothing is told and no notice stands', [ConditionNotice::told(key: SectionTemplateCheck::NOTICE), NotificationHelper::isOpen(dedupKey: SectionTemplateCheck::NOTICE)], [null, false]);
        $raised = $pushes();
        $sectionId = $save($posted('TL notice ' . $run, '<p>TL notice body</p>', ['placement' => $gap->value, 'section_key' => 'tl-notice-' . $run]));
        check('[TL5] ★ a save of a section leaves the notice\'s follow waiting for its commit', [$sectionId > 0, PostCommit::waiting(db: $db, label: SectionTemplateCheck::NOTICE_FOLLOWED)], [true, true]);
        $follow();
        check('[TL5] ★ followed, it is raised once, telling the page and the place', [ConditionNotice::told(key: SectionTemplateCheck::NOTICE), NotificationHelper::isOpen(dedupKey: SectionTemplateCheck::NOTICE), $pushes() - $raised], [[$pageFile . ':' . $gap->value], true, 1]);
        $follow();
        check('[TL5] ★ a second follow with nothing changed raises nothing', [ConditionNotice::told(key: SectionTemplateCheck::NOTICE), $pushes() - $raised], [[$pageFile . ':' . $gap->value], 1]);
        $movedId = $save($posted('TL notice ' . $run, '<p>TL notice body</p>', ['id' => $sectionId, 'placement' => PageSectionPlacement::Sections->value, 'section_key' => 'tl-notice-' . $run]));
        $follow();
        check('[TL5] ★ the section moved under the product withdraws it', [$movedId, ConditionNotice::told(key: SectionTemplateCheck::NOTICE), NotificationHelper::isOpen(dedupKey: SectionTemplateCheck::NOTICE)], [$sectionId, null, false]);
    } finally {
        TransactionState::rollBackLevel($db);
        PageSectionRecords::forget();
    }

    // [TL6] products only for some: own user groups Super Users; a main category for Super Users; own customers.
    $superTitle = (string) $db->setQuery("SELECT title FROM `{$p}usergroups` WHERE id = 8")->loadResult();
    $superUser = (int) $app->getIdentity()->id;
    $superName = (string) $db->setQuery("SELECT name FROM `{$p}users` WHERE id = {$superUser}")->loadResult();
    $catS = $fx->category(state: 1);
    $db->setQuery("INSERT INTO `{$p}alfa_categories_usergroups` (category_id, usergroup_id) VALUES ({$catS}, 8)")->execute();
    [$ownGroups, $inherits, $ownUsers] = [$product($catA), $product($catS), $product($catA)];
    $db->setQuery("INSERT INTO `{$p}alfa_items_usergroups` (item_id, usergroup_id) VALUES ({$ownGroups}, 8)")->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_items_users` (item_id, user_id) VALUES ({$ownUsers}, {$superUser}), ({$ownUsers}, 2147483000)")->execute();
    $nameS = (string) (RecordPickerPolicy::categoryNames([$catS])[$catS] ?? '');
    $customers = [$superName, '#2147483000'];
    sort($customers, SORT_NATURAL | SORT_FLAG_CASE);
    $plain = $posted('TL access ' . $run, '<p>TL access body</p>');
    check('[TL6] ★ whose list and whom it holds: its own user groups, its main category\'s by name, its own customers by name', array_map(
        static fn (int $itemId): array => array_intersect_key($try($plain, $itemId, 0), ['opened' => 0, 'reasons' => 0]),
        [$ownGroups, $inherits, $ownUsers],
    ), [
        ['opened' => false, 'reasons' => [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_OWN_GROUPS', $superTitle, 'TL')]],
        ['opened' => false, 'reasons' => [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_CATEGORY_GROUPS', $nameS, $superTitle, 'TL')]],
        ['opened' => false, 'reasons' => [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_OWN_USERS', implode(', ', $customers), 'TL')]],
    ]);
    check('[TL6] a Super Users visitor opens the product of its own user groups', $try($plain, $ownGroups, 8)['opened'], true);
    $parity = [];

    foreach ([0, $group, 8] as $groupId) {
        $policy = new \Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy(userId: 0, groups: SectionTrialVisitor::of(db: $db, groupId: $groupId)->getAuthorisedGroups(), db: $db);

        foreach ([$inA, $ownGroups, $inherits, $ownUsers] as $itemId) {
            $audience = $policy->itemAudience($itemId);
            $parity[] = ($audience['users']['admits'] && $audience['groups']['admits']) === $policy->canSeeItem($itemId, \Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy::CATEGORIES_NOT_ASKED);
        }
    }

    check('[TL6] ★ the lists\' answer is the catalogue\'s own: admitted exactly when canSeeItem() admits, 3 visitors x 4 products', array_unique($parity), [true]);

    // [TL7] the language tried.
    $languages = MultilingualHelper::publishedLanguages();
    $default = MultilingualHelper::getDefaultLanguageTag();
    $other = array_values(array_filter($languages, static fn (string $tag): bool => $tag !== $default))[0] ?? null;

    if ($other === null) {
        echo "  note [TL7] the shop has one language: the language tried is not asked\n";
    } else {
        $otherTag = (string) array_search($other, $languages, true);
        $defaultTag = (string) array_search($default, $languages, true);
        $params = ComponentHelper::getParams('com_alfa');
        $option = $params->get(MultilingualHelper::MISSING_TEXT_OPTION);
        $onlyDefault = $posted('TL language ' . $run, '');
        $onlyDefault['body_' . $default] = '<p>TL default text ' . $run . '</p>';

        try {
            $params->set(MultilingualHelper::MISSING_TEXT_OPTION, MultilingualHelper::MISSING_TEXT_EMPTY);
            $empty = $try($onlyDefault, $inA, 0, $otherTag);
            $params->set(MultilingualHelper::MISSING_TEXT_OPTION, MultilingualHelper::MISSING_TEXT_DEFAULT);
            $fallen = $try($onlyDefault, $inA, 0, $otherTag);
            $inDefault = $try($onlyDefault, $inA, 0, $defaultTag);
        } finally {
            $params->set(MultilingualHelper::MISSING_TEXT_OPTION, $option);
        }

        check('[TL7] ★ no text in the language tried, the default\'s not standing in as the Options say: told so, never its variables', [$empty['shown'], $empty['reasons'], $empty['language']], [false, [
            Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TEXT', MultilingualHelper::languageName(langCode: $other)),
            Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TEXT_OPTION', MultilingualHelper::languageName(langCode: $default), Text::_('COM_ALFA_CONFIG_MISSING_TEXT_TRANSLATION_EMPTY')),
        ], MultilingualHelper::languageName(langCode: $other)]);
        check('[TL7] ★ and the popup does not draw its bare title as if the page showed it (section 164 in English)', [
            $empty['title'], $empty['body'], str_contains($drawnAnswer($empty), 'TL language ' . $run),
        ], ['', '', false]);
        check('[TL7] ★ the Options showing the default language: shown with its text; tried in the default language: shown', [
            $fallen['shown'], str_contains($fallen['body'], 'TL default text ' . $run), $inDefault['shown'], $inDefault['language'],
        ], [true, true, true, MultilingualHelper::languageName(langCode: $default)]);
        check('[TL7] a text of variables that show nothing is the one blamed on its variables', $try($posted('TL vars ' . $run, '<p>{afield 2147483000}</p>'), $inA, 0, $otherTag)['reasons'], [Text::_('COM_ALFA_PAGESECTION_TRIAL_EMPTY')]);
        check('[TL7] the storefront\'s reading is put back: the administrator reads the default language\'s texts again', MultilingualHelper::contentTextFallsBack(), true);
        check('[TL7] ★ the editor tab\'s language posted (en_gb) is tried when the site has it; one it has not, or none, is the shop\'s default', [
            SectionTrial::language(posted: $other), SectionTrial::language(posted: $otherTag), SectionTrial::language(posted: 'xx_xx'), SectionTrial::language(posted: ''),
        ], [$other, $other, $default, $default]);
    }
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }

    $pin->setValue(null, null);
    PageSectionRecords::forget();
    @unlink(JPATH_SITE . '/' . $pageFile);

    foreach (['/html/com_alfa/item', '/html/com_alfa', '/html', ''] as $below) {
        @rmdir(JPATH_SITE . '/templates/' . $template . $below);
    }
}

check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'] . '; the run\'s template folder is gone', [$counted['moved'], $counted['left'], is_dir(JPATH_SITE . '/templates/' . $template)], [[], [], false]);

echo "\nsection trial live: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
