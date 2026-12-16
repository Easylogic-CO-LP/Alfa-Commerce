<?php

/**
 * THE VIDEO PLAYER OF THE PRODUCT'S GALLERY COMES WITH THE PACKAGE: NO PAGE AND NO OPENED SLIDE ASKS THE PLAYER'S OWN
 * HOST FOR ITS FILES, AND THE PLAYER IS THE ONE THE LIGHTBOX SETS UP.
 *
 * Measured in headless Chrome, every request of the page recorded (HeadlessChromeTab::requests()), on product pages
 * drawn through their own view as a guest's request draws them, with the scripts and styles the view names.
 *
 *   [GP1] a product of pictures alone, in both layouts of the gallery: none of the player's files is asked, on the page
 *         or in the lightbox, and nothing of another host.
 *   [GP2] ★ a link to a film, in both layouts: the player's script, style and icons come from this site, each with the
 *         version of the page's own files, and nothing is asked of another host; every button shown has its icon; the
 *         player has the settings the lightbox gives it, its shape among them; the film plays, and the Escape key gives
 *         the focus back to the link.
 *   [GP3] ★ a film that is taken away ends its download on the empty film of this site.
 *   [GP4] ★ a picture first and a film second: the player is made ready while the picture is shown, from this site.
 *   [GP5] ★ a link to YouTube and a link to Vimeo: the player's script and style come from this site, and nothing is
 *         asked of the player's own host. Their services may be out of reach: what the page asked for is enough.
 *   [GP6] ★ a variant with a film, swapped in by the shopper's choice on a page that opened with another variant's
 *         picture: the same.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean.
 *
 * Fixtures: products of the run's own with media rows of the run's own, pictures Alfa ships, and as the film the empty
 * one the player has; all written in this process's copies of the tables, the work sealed (InventoryFixtures,
 * ProcessSeam::seal()). The pages are served on 127.0.0.1 (harness AdminPages). Where no Chrome is, the suite's last line
 * says "skipped: environment" with the checks not measured, exit 2, never passed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/gallery-player-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    echo "skipped: no Joomla here, run it from a docroot\n";
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/AdminPages.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeadlessChrome.php';

if (HeadlessChrome::binary() === '') {
    exit(HeadlessChrome::exitCode(0, ['[GP1]', '[GP2]', '[GP3]', '[GP4]', '[GP5]', '[GP6]']));
}

// The server first: its address is the shop's while the pages are drawn.
$pages = AdminPages::serve(userId: 0);
$_SERVER['HTTP_HOST'] = (string) preg_replace('#^http://#', '', $pages->site);
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\FactoryInterface as DocumentFactory;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

foreach (['OwnShop', 'BackgroundTables', 'MailOff', 'InventoryFixtures', 'SiteTemplate'] as $harness) {
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/' . $harness . '.php';
}

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

SiteTemplate::pin($app);
$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

$db = $container->get('DatabaseDriver');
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
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    echo "  FAIL {$what}\n    got  ", json_encode($got, $flags), "\n    want ", json_encode($want, $flags), "\n";
};

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $db->getPrefix());

echo "The video player of the product's gallery\n", str_repeat('=', 70), "\n";

$before = $census();
$endRefused = '';
$options = ComponentHelper::getParams('com_alfa');
$kept = $options->toArray();
$version = $app->getDocument()->getMediaVersion();
$picture = 'media/com_alfa/images/placeholders/no-image.webp';
$second = 'media/com_alfa/images/placeholders/url.webp';
$film = $pages->site . '/media/com_alfa/images/libraries/plyr-blank.mp4';
// The player's files as the page names them.
$files = [
    'style' => '/media/com_alfa/css/libraries/plyr.min.css?' . $version,
    'script' => '/media/com_alfa/js/libraries/plyr.min.js?' . $version,
    'icons' => '/media/com_alfa/images/libraries/plyr.svg?' . $version,
    'empty film' => '/media/com_alfa/images/libraries/plyr-blank.mp4?' . $version,
];
$fx = new InventoryFixtures(db: $db, token: 'GP' . bin2hex(random_bytes(3)));
OwnRows::hold($db, 'alfa_media');
$fx->begin();

/**
 * What the page asked for: the player's files of this site, by their names above, and the hosts that are not it.
 *
 * @return array{0: string[], 1: string[]}
 */
$asked = static function (HeadlessChromeTab $tab) use ($pages, $files): array {
    $own = [];
    $hosts = [];

    foreach ($tab->requests() as $address) {
        if (str_starts_with($address, $pages->site . '/')) {
            $own[] = array_search(substr($address, \strlen($pages->site)), $files, true);
        } elseif (preg_match('#^(?:https?|wss?):#', $address) === 1) {
            $hosts[] = (string) parse_url($address, PHP_URL_HOST);
        }
    }

    $own = array_values(array_intersect(array_keys($files), $own));
    $hosts = array_values(array_unique($hosts));
    sort($hosts);

    return [$own, $hosts];
};

/** The player of the slide shown, once its buttons are drawn; waited for at most ten seconds. */
$player = 'window.itemGlightbox && itemGlightbox.getSlidePlayerInstance(itemGlightbox.index)';
$ready = static function (HeadlessChromeTab $tab) use ($player): bool {
    for ($turn = 0; $turn < 50; $turn++) {
        if ($tab->evaluate("(() => { const p = {$player}; const u = p && p.elements.controls && p.elements.controls.querySelector('[data-plyr=\"mute\"] use'); "
            . 'return !!u && [...p.elements.controls.querySelectorAll("use")].some((one) => one.getBBox().width > 0); })()') === true) {
            return true;
        }

        $tab->wait(200);
    }

    return false;
};

/** The gallery's image at a place, opened with the keyboard. */
$open = static function (HeadlessChromeTab $tab, int $place = 0): void {
    $tab->evaluate("document.querySelectorAll('a.item-image')[{$place}].focus()");
    $tab->key('Enter');
    $tab->wait(1000);
};

/** The buttons the shopper sees, each with the width of the icon it draws, and the player's place in its slide. */
$buttons = "(() => { const p = {$player}; if (!p) { return 'no player'; } const seen = (e) => e.getClientRects().length > 0; "
    . "return [...p.elements.container.querySelectorAll('.plyr__controls__item.plyr__control, .plyr__controls__item > .plyr__control, .plyr__control--overlaid')]"
    . ".filter(seen).map((b) => b.dataset.plyr + ' ' + [...b.querySelectorAll('use')].some((u) => seen(u.parentNode) && u.getBBox().width > 0)); })()";
$shape = "(() => { const p = {$player}; if (!p) { return 'no player'; } const own = p.elements.container.getBoundingClientRect(), slide = document.querySelector('.gslide.current .gslide-media').getBoundingClientRect(); "
    . 'return [Math.round(own.width / own.height * 100), own.width === slide.width]; })()';
$settings = "(() => { const p = {$player}; if (!p) { return 'no player'; } const c = p.config; "
    . 'return [c.ratio, c.fullscreen.enabled, c.fullscreen.iosNative, c.youtube.noCookie, c.youtube.rel, c.youtube.showinfo, c.youtube.iv_load_policy, c.vimeo.byline, c.vimeo.portrait, c.vimeo.title, c.vimeo.transparent]; })()';

try {
    $app->loadIdentity(new User());
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $category = $fx->category(state: 1);

    /** Media of the run's, in their order: an address is a link, a path a picture. */
    $media = static function (int $id, string $origin, array $sources) use ($db, $picture): void {
        foreach ($sources as $place => $source) {
            OwnRows::insert($db, 'alfa_media', ['item_id' => $id, 'origin' => $origin, 'type' => str_contains($source, '://') ? 'url' : 'image', 'path' => $source, 'thumbnail' => $picture, 'ordering' => $place]);
        }
    };

    /** A published product of the run's with a gallery. */
    $product = static function (array $sources) use ($fx, $category, $media): int {
        $id = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
        $fx->price(itemId: $id, combinationId: null, value: 10.0);
        $media($id, 'item', $sources);

        return $id;
    };

    /** The product's page as a visitor's request draws it, in a document of its own, with its scripts and styles. */
    $draw = static function (int $id, array $sel = [], string $script = '') use ($app, $factory, $container): string {
        $document = $container->get(DocumentFactory::class)->createDocument('html', ['charset' => 'utf-8', 'lineend' => 'unix', 'tab' => '', 'language' => 'en-GB', 'direction' => 'ltr', 'mediaversion' => $app->getDocument()->getMediaVersion()]);
        $app->loadDocument($document);
        $input = $app->getInput();

        foreach (['option' => 'com_alfa', 'view' => 'item', 'id' => $id, 'category_id' => 0, 'tmpl' => '', 'sel' => $sel] as $name => $value) {
            $input->set($name, $value);
        }

        $model = $factory->createModel('Item', 'Site', ['ignore_request' => true]);
        $model->setState('item.id', $id);
        $view = $factory->createView('Item', 'Site', 'Html', ['base_path' => JPATH_SITE . '/components/com_alfa']);
        $view->setModel($model, true);
        $view->setDocument($document);
        ob_start();

        try {
            $view->display();
        } finally {
            $html = (string) ob_get_clean();
        }

        $head = $script;

        foreach (['metas', 'styles', 'scripts'] as $part) {
            $head .= $document->loadRenderer($part)->render('');
        }

        return '<!DOCTYPE html><html lang="en"><head>' . $head . '</head><body>' . $html . '</body></html>';
    };

    foreach (['images' => 'the slider', 'images-grid' => 'the grid'] as $layout => $called) {
        $options->set('item_images_layout', $layout);

        // [GP1]
        $address = $pages->put('pictures ' . $layout, $draw($product([$picture, $second])));
        $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $asked): array {
            $tab->open($address);
            $open($tab);
            $out = [$tab->evaluate("document.querySelectorAll('#glightbox-body .gslide').length")];
            $tab->key('ArrowRight');
            $tab->wait(1500);

            return [...$out, $tab->evaluate('itemGlightbox.index'), $asked($tab)];
        });
        $check("[GP1] two pictures, {$called}: the lightbox opens, goes to the second, and no file of the player's and no other host is asked", $seen, [2, 1, [[], []]]);

        // [GP2]
        $html = $draw($product([$film]));
        $address = $pages->put('film ' . $layout, $html);
        $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $ready, $asked, $buttons, $shape, $settings, $player): array {
            $tab->open($address);
            $out = ['the page' => $asked($tab)];
            $open($tab);
            $out['drawn'] = $ready($tab);
            $tab->wait(800);
            $out += ['asked' => $asked($tab), 'shape' => $tab->evaluate($shape), 'settings' => $tab->evaluate($settings),
                'played' => $tab->evaluate("(() => { const p = {$player}; return !!p && (p.playing || p.ended || p.currentTime > 0); })()")];
            // The pointer over the player: the buttons show.
            $tab->evaluate("(() => { const p = {$player}; p && p.toggleControls(true); })()");
            $tab->wait(400);
            $out['buttons'] = $tab->evaluate($buttons);
            $tab->key('Escape');
            $tab->wait(1200);
            $out['after Escape'] = $tab->evaluate("[document.getElementById('glightbox-body') === null, document.activeElement.matches('a.item-image')]");
            $out['in the end'] = $asked($tab)[1];

            return $out;
        });
        $check("[GP2] ★ a film, {$called}: the page alone asks for none of the player's files", $seen['the page'] ?? null, [[], []]);
        $check("[GP2] ★ a film, {$called}: opened, the player's style, script and icons are this site's, with the version of the page's files, and no other host is asked", [$seen['drawn'] ?? null, $seen['asked'] ?? null, $seen['in the end'] ?? null], [true, [['style', 'script', 'icons'], []], []]);
        $check("[GP2] a film, {$called}: it plays", $seen['played'] ?? null, true);
        $check("[GP2] a film, {$called}: every button shown has its icon", [array_filter((array) ($seen['buttons'] ?? ['none']), static fn (string $one): bool => !str_ends_with($one, ' true')), \count((array) ($seen['buttons'] ?? [])) >= 4], [[], true]);
        $check("[GP2] a film, {$called}: the player has the shape and the settings the lightbox gives it", [$seen['shape'] ?? null, $seen['settings'] ?? null], [[178, true], ['16:9', true, true, true, 0, 0, 3, false, false, false, false]]);
        $check("[GP2] a film, {$called}: Escape closes the lightbox and gives the focus back to the link", $seen['after Escape'] ?? null, [true, true]);
    }

    $options->set('item_images_layout', 'images');

    // [GP3]
    $address = $pages->put('film taken away', $draw($product([$film])));
    $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $ready, $asked, $player): array {
        $tab->open($address);
        $open($tab);
        $drawn = $ready($tab);
        $tab->evaluate("(() => { const p = {$player}; p && p.destroy(); })()");
        $tab->wait(800);

        return [$drawn, $asked($tab)];
    });
    $check('[GP3] ★ a film taken away ends its download on this site\'s empty film', $seen, [true, [array_keys($files), []]]);

    // [GP4]
    $address = $pages->put('picture then film', $draw($product([$picture, $film])));
    $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $ready, $asked): array {
        $tab->open($address);
        $open($tab);
        $tab->wait(1500);
        $picture = $tab->evaluate("[document.querySelector('.gslide.current img') !== null, document.querySelectorAll('#glightbox-body .plyr').length]");
        $out = [$picture, $asked($tab)];
        $tab->key('ArrowRight');

        return [...$out, $ready($tab), $tab->evaluate('itemGlightbox.index'), $asked($tab)[1]];
    });
    $check('[GP4] ★ a picture, then a film: the film\'s player is ready while the picture is shown, from this site alone', $seen, [[true, 1], [['style', 'script', 'icons'], []], true, 1, []]);

    // [GP5]
    foreach (['YouTube' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'Vimeo' => 'https://vimeo.com/76979871'] as $service => $link) {
        $address = $pages->put('link ' . $service, $draw($product([$link])));
        $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $ready, $asked): array {
            $tab->open($address);
            $page = $asked($tab);
            $open($tab);
            $drawn = $ready($tab);
            $tab->wait(800);

            return [$page, $drawn, $asked($tab)];
        });
        echo "  note [GP5] {$service}: ", ($seen[1] ?? false) ? 'the player was drawn' : 'the service did not answer here', '; the hosts asked: ', implode(', ', $seen[2][1] ?? []), "\n";
        $check("[GP5] ★ a link to {$service}: the page asks nothing; opened, the player's style and script are this site's and its own host is not asked", [
            $seen[0] ?? null, \array_slice($seen[2][0] ?? [], 0, 2), array_values(array_filter($seen[2][1] ?? ['?'], static fn (string $host): bool => $host === '?' || str_ends_with($host, 'plyr.io'))),
        ], [[[], []], ['style', 'script'], []]);
    }

    // [GP6]
    $size = $fx->choiceField(['S', 'L'], $category);
    $tee = $product([]);

    foreach (['S' => $picture, 'L' => $film] as $label => $source) {
        $variant = $fx->combination($tee, ['ordering' => $label === 'S' ? 1 : 2]);
        $fx->linkValues($variant, [$size['values'][$label]]);
        $media($variant, 'combination', [$source]);
    }

    $chosen = $draw($tee, [$size['field_id'] => $size['values']['L']]);
    $address = $pages->put('variant', $draw(
        $tee,
        script: '<script>window.fetch = async () => new Response(' . json_encode($chosen, JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ');</script>',
    ));
    $seen = HeadlessChrome::session('<p></p>', static function (HeadlessChromeTab $tab) use ($address, $open, $ready, $asked, $size, $film): array {
        $link = "document.querySelector('a.item-image').href === " . json_encode($film);
        $tab->open($address);
        $out = [$tab->evaluate($link), $asked($tab)];
        $value = (int) $size['values']['L'];
        $tab->evaluate("(() => { const one = document.querySelector('[data-item-reload][value=\"{$value}\"]'); const control = one || document.querySelector('select[data-item-reload]'); "
            . "one ? one.checked = true : control.value = '{$value}'; control.dispatchEvent(new Event('change', { bubbles: true })); })()");
        $tab->wait(800);
        $out[] = $tab->evaluate($link);
        $open($tab);

        return [...$out, $ready($tab), $asked($tab)];
    });
    $check('[GP6] ★ a variant\'s film, swapped in by the shopper\'s choice: opened, the player\'s files are this site\'s and no other host is asked', $seen, [false, [[], []], true, true, [['style', 'script', 'icons'], []]]);
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $options->loadObject((object) $kept);
    $app->loadIdentity(new User());

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $db->getPrefix());
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\ngallery player: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
