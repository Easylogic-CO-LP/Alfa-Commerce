<?php

/**
 * THE CART MODULE READS THE CART WHEN IT IS OPENED: A PAGE WHOSE DRAWER STAYS CLOSED ASKS NO PLUGIN AND NO CARRIER.
 *
 * The owner's decisions of 14 Dec on the drawer's totals: its reading must run no display event (1d: a plugin's display
 * events run only where its surfaces are shown), and no carrier may be asked for a quote on every page a visitor with a
 * cart opens. The cart holds no quote between requests (CarrierAnswers keeps one per request), so the page draws the
 * drawer from how much the cart holds, counted from its rows (CartOpener::counts()), and the drawer reads its lines and
 * totals by its own request when the visitor opens it (AlfaCartHelper::reading(), the money settled as the cart page
 * settles it; tests/modules/cart-module-suite.php CM4 and CM5).
 *
 *   [CO1] ★ the closed drawer's reading, the shop's own CartOpener::counts() run in memory on a store that records what
 *         it is asked: a guest with this browser's key is counted from the cart's id and its line counts, nothing else
 *         asked; a signed-in customer's count first looks for a guest cart of this browser to adopt, as every reading
 *         does, then counts their own; a visitor with no key costs no question. No event is dispatched and no carrier
 *         answer is kept. The module's page hands its layouts these counts and no reading.
 *   [CO2] ★ the page's drawer drawn from the counts by the module's own layouts: a cart that holds lines is drawn
 *         waiting (data-cart-pending, aria-busy, its number of lines in the header and the words Loading your cart,
 *         no line, no totals, no button), with the toggler's counter from the counts; an empty cart draws the empty
 *         drawer, not waiting.
 *   [CO3] ★ the module's own script in headless Chrome, its requests answered by the module's layouts: a page left
 *         with the drawer closed asks nothing; a change made elsewhere while it is closed asks for the count alone and
 *         draws the drawer waiting with the new counter; opening a waiting drawer asks for the reading once; a change
 *         while it is open reads it again; opening it again once read asks nothing; with "Open the cart", an add
 *         reads it and opens it.
 *
 * The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, CO1 and CO2 run, and the
 * suite's last line says "skipped: environment", exit 2 (skipped, never passed), unless a check failed (exit 1). No
 * database is read or written: the store is a stand-in, the Options are the form's defaults (harness Components), the
 * session is the command line's own, and nothing is written but the measured page, in the system temp folder, removed.
 *
 *   php tests/modules/cart-module-open-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/cart-module-open-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// The shop's layout helper and Joomla's module layout finder, standing in for the ones that ask a site's template:
// each draws the file this copy holds, as a site with no override of it does.

namespace Alfa\Component\Alfa\Site\Helper {
    final class Layout
    {
        /**
         * A shop layout (cart.messages), drawn from this copy's site/layouts.
         *
         * @param string $layout The layout, dotted.
         * @param array|object $data Its display data.
         */
        public static function render(string $layout, array|object $data = [], string $pluginType = '', string $pluginName = ''): string
        {
            $displayData = (array) $data;
            ob_start();
            include \ALFA_OPEN_SITE_LAYOUTS . '/' . str_replace('.', '/', $layout) . '.php';

            return (string) ob_get_clean();
        }
    }
}

namespace Joomla\CMS\Helper {
    final class ModuleHelper
    {
        /** The module's own sub-layout, from this copy's module folder. */
        public static function getLayoutPath(string $module, string $layout = 'default'): string
        {
            return \ALFA_OPEN_MODULE_TMPL . '/' . $layout . '.php';
        }
    }
}

namespace {
    use Alfa\Component\Alfa\Administrator\Service\Cart\CartOwner;
    use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
    use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
    use Alfa\Component\Alfa\Site\Service\Cart\CartOpener;
    use Alfa\Component\Alfa\Site\Service\Cart\RecognizeKey;
    use Alfa\Component\Alfa\Site\Service\Shipping\CarrierAnswers;
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\CMS\Factory;
    use Joomla\CMS\User\User;
    use Joomla\Event\Dispatcher;
    use Joomla\Event\EventInterface;
    use Joomla\Input\Input;
    use Joomla\Registry\Registry;

    PHP_SAPI === 'cli' or exit;
    \define('_JEXEC', 1);
    // The command line's session is made with Joomla's debug switch read: off, as a site with debug off has it.
    \defined('JDEBUG') or \define('JDEBUG', false);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($docroot . '/includes/defines.php')) {
        fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot);
    require_once $docroot . '/includes/defines.php';
    require_once JPATH_LIBRARIES . '/bootstrap.php';
    require_once \dirname(__DIR__) . '/harness/Components.php';
    require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
    require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $component = \dirname(__DIR__, 2);
    $installed = !is_dir($component . '/administrator/src');
    $place = $installed
        ? ['admin' => $component, 'site' => $docroot . '/components/com_alfa', 'module' => $docroot . '/modules/mod_alfa_cart',
            'media' => $docroot . '/media/com_alfa', 'moduleMedia' => $docroot . '/media/mod_alfa_cart',
            'siteWords' => $docroot . '/language/en-GB/com_alfa.ini', 'moduleWords' => $docroot . '/language/en-GB/mod_alfa_cart.ini']
        : ['admin' => $component . '/administrator', 'site' => $component . '/site', 'module' => $component . '/modules/mod_alfa_cart',
            'media' => $component . '/media', 'moduleMedia' => $component . '/modules/mod_alfa_cart/media',
            'siteWords' => $component . '/site/languages/en-GB/com_alfa.ini', 'moduleWords' => $component . '/modules/mod_alfa_cart/language/en-GB/mod_alfa_cart.ini'];
    \define('ALFA_OPEN_SITE_LAYOUTS', $place['site'] . '/layouts');
    \define('ALFA_OPEN_MODULE_TMPL', $place['module'] . '/tmpl');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $place['admin'] . '/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $place['site'] . '/src');
    \JLoader::registerNamespace('Alfa\\Module\\AlfaCart\\Site', $place['module'] . '/src');

    // The words, as Joomla loads them: the site's and the module's files, laid out as Joomla's language folder in a
    // folder of the run's own, removed after.
    $words = sys_get_temp_dir() . '/alfa-cart-open-words-' . bin2hex(random_bytes(4));
    mkdir($words . '/language/en-GB', 0700, true);
    copy($place['siteWords'], $words . '/language/en-GB/com_alfa.ini');
    copy($place['moduleWords'], $words . '/language/en-GB/mod_alfa_cart.ini');
    $language = \Joomla\CMS\Language\Language::getInstance('en-GB');
    Factory::$language = $language;
    $language->load('com_alfa', $words);
    $language->load('mod_alfa_cart', $words);
    ProcessEnd::removeTree($words);

    // The Options: the form's defaults.
    $shopOptions = new \Joomla\CMS\Component\ComponentRecord(['option' => 'com_alfa', 'enabled' => 1]);
    $shopOptions->setParams(new Registry([]));
    Components::set(['com_alfa' => $shopOptions]);

    $pass = 0;
    $fail = 0;
    $check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
        if ($got === $want) {
            $pass++;
            echo "  ok   {$label}\n";

            return;
        }

        $fail++;
        echo "  FAIL {$label}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ",
            json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    };

    echo "The cart module reads the cart when it is opened\n", str_repeat('=', 70), "\n";

    // ── CO1 ─────────────────────────────────────────────────────────────────────
    echo "CO1 the closed drawer's reading\n";

    // A request of the storefront, with this browser's key, on an application of the run's own whose dispatcher
    // records every event it is handed.
    $_SERVER += ['HTTP_HOST' => 'localhost', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1'];
    $key = hash('sha256', 'cart-module-open-suite');
    $recorder = new class () extends Dispatcher {
        /** @var string[] Every event's name, in order. */
        public array $heard = [];

        public function dispatch(string $name, ?EventInterface $event = null): EventInterface
        {
            $this->heard[] = $name;

            return parent::dispatch($name, $event);
        }
    };
    $application = static function (string $browserKey) use ($recorder): SiteApplication {
        $_COOKIE = $browserKey === '' ? [] : [RecognizeKey::COOKIE => $browserKey];
        // Joomla 5's application takes its own input class alone; Joomla 6's takes the framework's.
        $inputClass = class_exists('Joomla\\CMS\\Input\\Input') ? 'Joomla\\CMS\\Input\\Input' : Input::class;
        $app = new SiteApplication(new $inputClass([]), new Registry([]), null, Factory::getContainer());
        $app->setDispatcher($recorder);
        Factory::$application = $app;

        return $app;
    };

    // The cart store, recording each question: a guest cart of this browser and a customer's own cart, with what each
    // holds. Every other question a reading would ask (the cart's row, its lines) is recorded too, answered empty.
    $store = new class () extends CartRepository {
        /** @var string[] Every question, in order. */
        public array $asked = [];

        public function __construct()
        {
        }

        public function findCartIdFor(CartOwner $owner, int $excludeCartId = 0): int
        {
            $this->asked[] = 'findCartIdFor ' . ($owner->isMember() ? 'member' : 'guest');

            return $owner->isMember() ? 52 : 41;
        }

        public function lineCounts(int $cartId): array
        {
            $this->asked[] = 'lineCounts ' . $cartId;

            return $cartId === 41 ? ['lines' => 2, 'quantity' => 5] : ['lines' => 1, 'quantity' => 3];
        }

        public function loadCartFor(CartOwner $owner): ?object
        {
            $this->asked[] = 'loadCartFor';

            return null;
        }

        public function loadCart(int $cartId): ?object
        {
            $this->asked[] = 'loadCart';

            return null;
        }

        public function loadLines(int $cartId): array
        {
            $this->asked[] = 'loadLines';

            return [];
        }

        public function claimCart(int $cartId, int $customerId): bool
        {
            $this->asked[] = 'claimCart';

            return false;
        }
    };
    $answers = new \ReflectionProperty(CarrierAnswers::class, 'answers');
    $kept = \count((array) $answers->getValue());
    $counted = [];

    $guestApp = $application($key);
    $guestApp->loadIdentity(new User(0));

    // The recorder hears what the shop broadcasts: an event sent through its plugin layer, as every broadcast is.
    (new \Alfa\Component\Alfa\Administrator\Plugin\JoomlaPluginLayer())->dispatch(new \Joomla\Event\Event('onCartModuleOpenProbe'));
    $probe = $recorder->heard;
    $recorder->heard = [];
    $counted['guest'] = [(new CartOpener($store))->counts(CartSubject::shopper(new User(0))), $store->asked];

    // A signed-in customer: the command line's own session holds what adoption remembers.
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $memberApp = $application($key);
    $memberApp->setSession($container->get('session.cli'));
    $member = new User();
    $member->id = 900000000 + random_int(1, 99999);
    $member->guest = 0;
    $memberApp->loadIdentity($member);
    $store = new class () extends CartRepository {
        /** @var string[] Every question, in order. */
        public array $asked = [];

        public function __construct()
        {
        }

        public function findCartIdFor(CartOwner $owner, int $excludeCartId = 0): int
        {
            $this->asked[] = 'findCartIdFor ' . ($owner->isMember() ? 'member' : 'guest');

            // No guest cart was left in this browser.
            return $owner->isMember() ? 52 : 0;
        }

        public function lineCounts(int $cartId): array
        {
            $this->asked[] = 'lineCounts ' . $cartId;

            return ['lines' => 1, 'quantity' => 3];
        }

        public function loadCartFor(CartOwner $owner): ?object
        {
            $this->asked[] = 'loadCartFor';

            return null;
        }

        public function loadLines(int $cartId): array
        {
            $this->asked[] = 'loadLines';

            return [];
        }
    };
    $counted['member'] = [(new CartOpener($store))->counts(CartSubject::shopper($member)), $store->asked];

    // A first visit: no account and no key in the browser.
    $store->asked = [];
    $application('')->loadIdentity(new User(0));
    $counted['no key'] = [(new CartOpener($store))->counts(CartSubject::shopper(new User(0))), $store->asked];

    $check('[CO1] ★ a guest with this browser\'s key: counted from the cart\'s id and its line counts, nothing else asked', $counted['guest'],
        [['lines' => 2, 'quantity' => 5], ['findCartIdFor guest', 'lineCounts 41']]);
    $check('[CO1] ★ a signed-in customer: adoption looks for this browser\'s guest cart, as every reading does, then their own cart is counted', $counted['member'],
        [['lines' => 1, 'quantity' => 3], ['findCartIdFor guest', 'findCartIdFor member', 'lineCounts 52']]);
    $check('[CO1] ★ a visitor with no key costs no question', $counted['no key'], [['lines' => 0, 'quantity' => 0], []]);
    $check('[CO1] ★ no event is dispatched (the recorder heard the shop\'s own probe, then nothing) and no carrier is asked: no answer is kept', [$probe, $recorder->heard, \count((array) $answers->getValue()) - $kept], [['onCartModuleOpenProbe'], [], 0]);

    // The page's code, its comments left out.
    $dispatcher = implode('', array_map(
        static fn (mixed $token): string => \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
        token_get_all((string) file_get_contents($place['module'] . '/src/Dispatcher/Dispatcher.php')),
    ));
    $helper = (string) file_get_contents($place['module'] . '/src/Helper/AlfaCartHelper.php');
    $service = (string) file_get_contents($place['site'] . '/src/Service/Cart/CartService.php');
    $check('[CO1] ★ the module\'s page hands its layouts these counts and no reading: its counter and the page cache\'s exclusion read them', [
        str_contains($dispatcher, "\$data['counts'] = AlfaCartHelper::counts();") && str_contains($dispatcher, "\$data['snapshot'] = null;"),
        str_contains($dispatcher, "if (\$data['counts']['lines'] > 0) {"),
        str_contains($dispatcher, "\$data['togglerCounter'] = \$data['togglerCounterMode'] === 'items' ? \$data['counts']['lines'] : \$data['counts']['quantity'];"),
        str_contains($dispatcher, 'AlfaCartHelper::reading()'),
        str_contains($helper, 'return CartService::ambient()->counts();') && str_contains($service, 'return $this->opener->counts($this->subject);'),
    ], [true, true, true, false, true]);

    // ── CO2 ─────────────────────────────────────────────────────────────────────
    echo "CO2 the page's drawer, drawn from the counts\n";

    /**
     * The module as the page draws it (default.php, which draws default_items.php), from the counts and no reading.
     *
     * @param array{lines: int, quantity: int} $counts What the cart holds.
     * @param string $onAdd What an add does: refresh or open.
     */
    $page = static function (array $counts, string $onAdd = 'refresh'): string {
        $module = (object) ['id' => 7];
        $params = new Registry(['on_add' => $onAdd]);
        $snapshot = null;
        $priceSettings = [];
        $togglerCounterMode = 'quantity';
        $togglerCounter = $counts['quantity'];
        ob_start();
        include \ALFA_OPEN_MODULE_TMPL . '/default.php';

        return (string) ob_get_clean();
    };

    /**
     * The drawer's items as an AJAX answer draws them (default_items.php alone).
     *
     * @param array $displayData What the answer hands the layout.
     */
    $items = static function (array $displayData): string {
        ob_start();
        (static function (array $displayData): void {
            include \ALFA_OPEN_MODULE_TMPL . '/default_items.php';
        })($displayData);

        return (string) ob_get_clean();
    };
    $read = static function (string $html): array {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
        $xpath = new \DOMXPath($dom);
        $one = static fn (string $path): string => trim((string) $xpath->evaluate('string(' . $path . ')'));

        return [
            'pending' => (int) $xpath->evaluate('count(//*[@data-cart-items and @data-cart-pending])'),
            'busy' => $one('//*[@data-cart-items]/@aria-busy'),
            'lines' => $one('//*[@data-cart-items]/@data-cart-items'),
            'header' => $one('//*[contains(@class, "cart-quantity-number")]'),
            'loading' => $one('//*[contains(@class, "cart-loading")]'),
            'empty' => $one('//*[contains(@class, "cart-empty")]'),
            'drawn' => (int) $xpath->evaluate('count(//*[contains(@class, "cart-list") or contains(@class, "cart-footer") or contains(@class, "cart-totals")])'),
            'counter' => $one('//button[contains(@class, "cart-toggler")]/@data-counter'),
        ];
    };
    $check('[CO2] ★ a cart that holds lines is drawn waiting: data-cart-pending and aria-busy, its lines numbered in the header, the words Loading your cart, no line, no totals, no button; the counter from the counts', $read($page(['lines' => 3, 'quantity' => 7])), [
        'pending' => 1, 'busy' => 'true', 'lines' => '3', 'header' => '3', 'loading' => 'Loading your cart', 'empty' => '', 'drawn' => 0, 'counter' => '7',
    ]);
    $check('[CO2] ★ an empty cart draws the empty drawer, not waiting', $read($page(['lines' => 0, 'quantity' => 0])), [
        'pending' => 0, 'busy' => '', 'lines' => '0', 'header' => '', 'loading' => '', 'empty' => 'Your cart is empty', 'drawn' => 0, 'counter' => '0',
    ]);

    // ── CO3 ─────────────────────────────────────────────────────────────────────
    echo "CO3 the module's script asks for the reading when the drawer is opened\n";
    $unmeasured = [];

    if (HeadlessChrome::binary() === '') {
        $unmeasured[] = '[CO3]';
    } else {
        // The answers, drawn by the module's layouts as its endpoints draw them: the count after a change elsewhere
        // (four lines, nine pieces, waiting), and the reading (here, a cart emptied meanwhile: read, not waiting).
        $answers = [
            'count' => ['success' => true, 'data' => ['tmpl' => $items(['snapshot' => null, 'counts' => ['lines' => 4, 'quantity' => 9]]), 'total_items' => 4, 'total_quantity' => 9]],
            'reload' => ['success' => true, 'data' => ['tmpl' => $items(['snapshot' => null]), 'total_items' => 0, 'total_quantity' => 0]],
        ];
        $script = static fn (string $file): string => '<script src="file://' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '"></script>';
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Cart</title>'
            . '<script>window.Joomla = { getOptions: (name, fallback) => ({ "system.paths": { base: "" }, "csrf.token": "token" })[name] ?? fallback };'
            . 'window.asked = []; window.answers = ' . json_encode($answers, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';'
            . 'window.fetch = async (url) => { const method = new URL(url, location.href).searchParams.get("method"); window.asked.push(method);'
            . ' await new Promise((done) => setTimeout(done, 30));'
            . ' return new Response(JSON.stringify(window.answers[method]), { status: 200, headers: { "Content-Type": "application/json" } }); };</script>'
            . $script($place['media'] . '/js/site/cart/redraw.js') . $script($place['moduleMedia'] . '/js/cart.js')
            . '</head><body>' . $page(['lines' => 3, 'quantity' => 7]) . '</body></html>';
        $steps = <<<'JS'
(async () => {
    const pause = (ms) => new Promise((done) => setTimeout(done, ms));
    const root = document.querySelector('[data-mod-cart-outer]');
    const drawer = root.querySelector('dialog');
    const state = () => ({
        asked: [...window.asked],
        open: drawer.classList.contains('cart--visible'),
        pending: !!root.querySelector('[data-cart-items][data-cart-pending]'),
        counter: root.querySelector('.cart-toggler').getAttribute('data-counter'),
    });
    const changed = () => document.dispatchEvent(new CustomEvent('alfa:cart:changed', { bubbles: true, detail: { source: 'add-to-cart', action: 'add' } }));
    const seen = {};
    await pause(400);
    seen.loaded = state();
    changed();
    await pause(300);
    seen.changedClosed = state();
    root.querySelector('.cart-toggler').click();
    await pause(400);
    seen.opened = state();
    changed();
    await pause(300);
    seen.changedOpen = state();
    root.querySelector('.close-btn').click();
    await pause(400);
    root.querySelector('.cart-toggler').click();
    await pause(300);
    seen.reopened = state();
    root.querySelector('.close-btn').click();
    await pause(400);
    root.setAttribute('data-on-add', 'open');
    document.dispatchEvent(new CustomEvent('alfaProductAdded', { cancelable: true }));
    changed();
    await pause(400);
    seen.addOpens = state();
    return JSON.stringify(seen);
})()
JS;
        $seen = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($steps): ?array {
            $result = json_decode((string) $tab->evaluate($steps), true);

            return \is_array($result) ? $result : null;
        });

        if ($seen === null) {
            $unmeasured[] = '[CO3]';
        } else {
            $check('[CO3] ★ a page left with the drawer closed asks nothing', $seen['loaded'], ['asked' => [], 'open' => false, 'pending' => true, 'counter' => '7']);
            $check('[CO3] ★ a change made elsewhere while it is closed asks for the count alone, and draws the drawer waiting with the new counter', $seen['changedClosed'],
                ['asked' => ['count'], 'open' => false, 'pending' => true, 'counter' => '9']);
            $check('[CO3] ★ opening the waiting drawer asks for the reading once, drawn in the open drawer', $seen['opened'],
                ['asked' => ['count', 'reload'], 'open' => true, 'pending' => false, 'counter' => '0']);
            $check('[CO3] ★ a change while it is open reads it again', $seen['changedOpen']['asked'], ['count', 'reload', 'reload']);
            $check('[CO3] ★ opening it again once read asks nothing', $seen['reopened'], ['asked' => ['count', 'reload', 'reload'], 'open' => true, 'pending' => false, 'counter' => '0']);
            $check('[CO3] ★ with "Open the cart", an add reads the drawer and opens it', [$seen['addOpens']['asked'], $seen['addOpens']['open']],
                [['count', 'reload', 'reload', 'reload'], true]);
        }
    }

    echo "\ncart module open: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}
