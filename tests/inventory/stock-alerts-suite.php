<?php

/**
 * BACK-IN-STOCK ALERTS: A VISITOR ASKS TO BE TOLD BY E-MAIL WHEN A PRODUCT, OR A VARIANT OF IT, CAN BE BOUGHT AGAIN.
 *
 * The notify button of a product the shop sells but that is out of stock, with the stock action Notify, opens a small
 * window over the page: an e-mail address and a consent box. The request is kept in the shop's own table
 * (#__alfa_stock_alerts) until the product can be bought again.
 *
 *   [SA1] ★ the table: the install SQL and 3.0.0.sql make it alike, and the installer's NEW_TABLES lists it, so an
 *         updated shop gets it as a new one does.
 *   [SA2] ★ the button shows only where the unit could be bought once in stock (VariantHelper's cart state, as the
 *         model resolves and prices a product): a plain product out of stock with the action Notify and a price that
 *         applies (or applies from a larger quantity) shows it; with no price, in catalogue-only mode, in stock or with
 *         another action it does not; a variant shows it for a complete selection whose combination is out of stock
 *         with its own action Notify, or inheriting the product's, and names that combination and its selection; an
 *         incomplete selection does not. The product offers the window (mayNotify) when any unit takes the action,
 *         never in catalogue-only mode.
 *   [SA3] ★ the layouts: the button is drawn with the unit it asks for and owes the page the window; nothing is drawn
 *         without the cart state's word; the window draws the e-mail (filled for a signed-in customer), the consent
 *         box, both required, and the site's captcha, or, for a shop that takes signed-in customers only and a visitor
 *         who is not signed in, the sentence to sign in with the sign-in link and no form.
 *   [SA4] ★ the request (StockAlerts on SQLite in memory, the install SQL's table): refused without consent, for a
 *         unit that does not offer it (no price, catalogue-only, in stock: offeredBy() of the cart state), to a guest
 *         where the shop takes signed-in customers only, and for an address that is none; taken with the address in
 *         lower case, the account, the language and the network address's keyed hash, never the address; asked again,
 *         in any case of letters, the same answer and still one row; the limits: requests from one network address
 *         and new requests for one e-mail address in an hour, and waiting requests one address holds.
 *   [SA5] ★ the endpoint refuses in catalogue-only mode before anything is read (CartController::execute() on the
 *         notify task, answered as JSON with the catalogue-only sentence).
 *   [SA8] ★ the endpoint whole, with Joomla's own form and the site's captcha (CartController::notify() in a process of
 *         its own, a product that offers the button): on a site with no captcha (the Global Configuration's 0, '' or
 *         none set) a request is taken, with no check asked and none drawn; on one with a captcha it is refused with
 *         no answer, an empty one or a wrong one, and taken with the captcha's own yes; the captcha the shop's options
 *         name is the one asked; one the page's menu item alone names, which the request's own address does not carry,
 *         is neither drawn nor asked.
 *   [SA7] ★ the e-mail (layout emails.stockalert.default): said in the request's language (the html element's lang),
 *         its words through the language given, the product's name, the link to its page and the link that deletes the
 *         request; the unsubscribe secret the same each time it is made for a request, another for another, kept as
 *         its hash; a request marked sent no longer waits (no rise counts it), and the address may ask for the unit
 *         anew.
 *   [SA6] ★ the window in headless Chrome, the shop's own script, layouts and styles: the button is reached with Tab
 *         and opened with Enter; the window opens on the e-mail with the product's name; the rest of the page cannot
 *         take the focus while it is open; Escape closes it and the focus returns to the button; a send without
 *         consent sends nothing; a send posts the unit, the address, the consent and the page's token over the
 *         cart's path and shows "We will let you know" in the same window, its text taking the focus; a refusal is
 *         said in the window; the Close button returns the focus; the sign-in window's link returns to the product;
 *         light and dark read the palette.
 *
 * Joomla is not booted. The component's files are loaded from the repository, or from an installed site; the words are
 * their keys (a stand-in of Text); the database is SQLite in memory with the install SQL's table. Nothing is written to
 * a shop, and no mail is sent.
 *
 *   php tests/inventory/stock-alerts-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-alerts-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS\Language {
    // The words: each key as itself, a sentence with its values after it.
    final class Text
    {
        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return (string) $key;
        }

        public static function sprintf($key, ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;

    \define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        fwrite(STDERR, "PHP's pdo_sqlite is needed: the statements are run on SQLite in memory.\n");
        exit(2);
    }

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it.
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    \define('JPATH_ROOT', $docroot);
    \define('JPATH_ADMINISTRATOR', $docroot . '/administrator');
    \define('JPATH_SITE', $docroot);
    \define('JPATH_BASE', $docroot);

    require_once $path('tests/harness/Components.php');
    require_once $path('tests/harness/HeadlessChrome.php');

    use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
    use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
    use Alfa\Component\Alfa\Site\Controller\CartController;
    use Alfa\Component\Alfa\Site\Helper\StockAlertDialog;
    use Alfa\Component\Alfa\Site\Helper\VariantHelper;
    use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\CMS\Component\ComponentRecord;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Input\Input;

    $pass = 0;
    $fail = 0;
    $check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
        if ($got === $want) {
            $pass++;
            echo "  ok    {$label}\n";

            return;
        }

        $fail++;
        echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    };
    // What a check reads, or why it could not be read: a build without the change fails the check, it does not stop
    // the run.
    $try = static function (callable $read): mixed {
        try {
            return $read();
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        }
    };
    // The shop's Options, as a suite sets them.
    $shop = static function (array $params): void {
        Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => json_encode($params)])]);
    };

    // The install SQL's CREATE as SQLite reads it: no comments, no unsigned, the id its row id, the keys as indexes.
    $sqlite = static function (string $mysql, string $prefix): array {
        $mysql = str_replace('#__', $prefix, (string) preg_replace("/\\s+COMMENT\\s+'(?:[^']|'')*'/", '', $mysql));
        preg_match('/CREATE TABLE IF NOT EXISTS `(\\w+)` \\((.*)\\) ENGINE=/s', $mysql, $parts);
        [$table, $body] = [$parts[1], $parts[2]];
        $columns = [];
        $indexes = [];

        foreach (array_map('trim', explode("\n", $body)) as $line) {
            $line = rtrim($line, ',');

            if ($line === '' || str_starts_with($line, 'PRIMARY KEY')) {
                continue;
            }

            if (preg_match('/^(UNIQUE )?KEY `(\\w+)` \\((.*)\\)$/', $line, $key) === 1) {
                $indexes[] = 'CREATE ' . ($key[1] !== '' ? 'UNIQUE ' : '') . 'INDEX ' . $table . '_' . $key[2] . ' ON ' . $table . ' (' . $key[3] . ')';

                continue;
            }

            $columns[] = str_contains($line, 'AUTO_INCREMENT')
                ? (string) preg_replace('/^(`\\w+`).*$/', '$1 INTEGER PRIMARY KEY AUTOINCREMENT', $line)
                : str_replace([' UNSIGNED', ' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin'], '', $line);
        }

        return ['CREATE TABLE ' . $table . ' (' . implode(', ', $columns) . ')', ...$indexes];
    };
    // The table's CREATE as a file writes it, '' when it has none.
    $create = static fn (string $sql, string $table): string => preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \(.*?\) ENGINE=[^\n]*;[ \t]*$/ms', $sql, $found) === 1 ? $found[0] : '';
    $install = (string) file_get_contents($path('administrator/sql/install.mysql.utf8.sql'));

    // [SA8]'s own process: a request whole, on a site whose captcha is the one given. The application answers what the
    // site's configuration, the shop's options and the page's menu item name; the product offers the button; the form,
    // its captcha field and rule, the token, the controller and the request's writer are Joomla's and the shop's own.
    if (($options['part'] ?? '') === 'request') {
        $case = json_decode(base64_decode((string) ($options['case'] ?? '')), true);
        $shop(['catalogue_only' => 0, 'stock_action' => 0] + (isset($case['shop']) ? ['captcha' => $case['shop']] : []));
        // Joomla's site application is final: its base, answering as the site's, with the parameters of the page shown.
        $app = new class () extends \Joomla\CMS\Application\CMSApplication {
            public mixed $menuCaptcha = null;

            public function __construct()
            {
            }

            protected function doExecute()
            {
            }

            public function getParams($option = null)
            {
                // The shop's options, the page's menu item over them.
                $params = clone \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa');

                if ($this->menuCaptcha !== null) {
                    $params->set('captcha', $this->menuCaptcha);
                }

                return $params;
            }
        };
        $input = new Input(['option' => 'com_alfa', 'task' => 'cart.notify', 'item_id' => 7], ['filter' => null]);
        (new \ReflectionProperty(\Joomla\Application\AbstractWebApplication::class, 'input'))->setValue($app, $input);
        (new \ReflectionProperty(\Joomla\Application\AbstractWebApplication::class, 'response'))->setValue($app, new \Laminas\Diactoros\Response());
        (new \ReflectionProperty(\Joomla\Application\AbstractApplication::class, 'config'))->setValue($app, new \Joomla\Registry\Registry(
            ['secret' => 'stock-alerts-suite'] + (\array_key_exists('site', $case) ? ['captcha' => $case['site']] : []),
        ));
        (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'clientId'))->setValue($app, 0);
        (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'name'))->setValue($app, 'site');
        $session = new \Joomla\Session\Session(new \Joomla\Session\Storage\RuntimeStorage());
        $session->start();
        $app->setSession($session);
        $visitor = new \Joomla\CMS\User\User();
        $session->set('user', $visitor);
        $app->loadIdentity($visitor);
        // The language of the request, by its tag: the words are their keys here.
        $language = (new \ReflectionClass(\Joomla\CMS\Language\Language::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\Joomla\Language\Language::class, 'metadata'))->setValue($language, ['name' => 'Greek', 'nativeName' => 'Ελληνικά', 'tag' => 'el-GR', 'rtl' => 0]);
        Factory::$language = $language;
        $app->loadLanguage($language);
        $lite = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);

        foreach ($sqlite($create($install, '#__alfa_stock_alerts'), 'x_') as $statement) {
            $lite->setQuery($statement)->execute();
        }

        // Joomla's groups, which say whom a visitor is priced as.
        $lite->setQuery('CREATE TABLE x_usergroups (id INTEGER PRIMARY KEY, parent_id INTEGER, lft INTEGER, rgt INTEGER, title TEXT)')->execute();
        $lite->setQuery("INSERT INTO x_usergroups VALUES (1, 0, 1, 4, 'Public'), (9, 1, 2, 3, 'Guest')")->execute();
        // The site's captcha: the answer it takes is "right".
        $captchas = new \Joomla\CMS\Captcha\CaptchaRegistry();
        $captchas->add(new class () implements \Joomla\CMS\Captcha\CaptchaProviderInterface {
            public function getName(): string
            {
                return 'suite';
            }

            public function display(string $name = '', array $attributes = []): string
            {
                return '<input name="' . $name . '">';
            }

            public function checkAnswer(?string $code = null): bool
            {
                return $code === 'right';
            }

            public function setupField(\Joomla\CMS\Form\FormField $field, \SimpleXMLElement $element): void
            {
            }
        });
        $container = new \Joomla\DI\Container();
        $container->share(DatabaseInterface::class, $lite);
        $container->share('DatabaseDriver', $lite);
        $container->share(\Joomla\CMS\Captcha\CaptchaRegistry::class, $captchas);
        $container->share(\Joomla\CMS\Form\FormFactoryInterface::class, static function () use ($lite): \Joomla\CMS\Form\FormFactory {
            $factory = new \Joomla\CMS\Form\FormFactory();
            $factory->setDatabase($lite);

            return $factory;
        });
        Factory::$container = $container;
        Factory::$application = $app;
        \Joomla\CMS\Form\FormHelper::addFieldPrefix('Joomla\\CMS\\Form\\Field');
        // The page draws the window: what its menu item names is the page's alone.
        $app->menuCaptcha = $case['menu'] ?? null;
        $drawn = \count(StockAlertDialog::form()->getFieldset('captcha'));
        $app->menuCaptcha = null;
        // The request, as the window's script posts it.
        $_POST = ['consent' => '1', 'email' => 'eleni@example.org', \Joomla\CMS\Session\Session::getFormToken() => '1']
            + (\array_key_exists('answer', $case) ? ['captcha' => $case['answer']] : []);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $item = new class () extends \Alfa\Component\Alfa\Site\Model\ItemModel {
            public function __construct()
            {
            }

            public function getItem($pk = null): mixed
            {
                return (object) ['cartState' => (object) ['showNotify' => true, 'notifyCombination' => 0]];
            }

            public function setState($property, $value = null)
            {
                return null;
            }
        };
        $controller = new class () extends CartController {
            public ?object $product = null;

            public function __construct()
            {
            }

            public function getModel($name = '', $prefix = '', $config = [])
            {
                return $this->product;
            }
        };
        $controller->product = $item;
        (new \ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'app'))->setValue($controller, $app);
        (new \ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'input'))->setValue($controller, $input);
        register_shutdown_function(static function () use ($lite, $drawn): void {
            echo "\n" . json_encode(['drawn' => $drawn, 'rows' => (int) $lite->setQuery('SELECT COUNT(*) FROM x_alfa_stock_alerts')->loadResult()]);
        });
        $controller->notify();
        exit(0);
    }

    // [SA5]'s own process: the cart's notify task in catalogue-only mode, on Joomla's site application made without its
    // request; what it answers is this process's output, and its close() ends it.
    if (($options['part'] ?? '') === 'endpoint') {
        $shop(['catalogue_only' => 1]);
        $app = (new \ReflectionClass(SiteApplication::class))->newInstanceWithoutConstructor();
        $input = new Input(['option' => 'com_alfa', 'task' => 'cart.notify', 'item_id' => 7, 'consent' => 1, 'email' => 'eleni@example.invalid'], ['filter' => null]);
        (new \ReflectionProperty(\Joomla\Application\AbstractWebApplication::class, 'input'))->setValue($app, $input);
        (new \ReflectionProperty(\Joomla\Application\AbstractWebApplication::class, 'response'))->setValue($app, new \Laminas\Diactoros\Response());
        $app->setSession(new \Joomla\Session\Session(new \Joomla\Session\Storage\RuntimeStorage()));
        Factory::$application = $app;
        $controller = (new \ReflectionClass(CartController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'app'))->setValue($controller, $app);
        (new \ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'input'))->setValue($controller, $input);
        $controller->execute('notify');
        echo json_encode(['success' => 'not refused']);
        exit(0);
    }

    echo "Back-in-stock alerts\n" . str_repeat('=', 70) . "\n";

    // ── SA1 ─────────────────────────────────────────────────────────────────────
    echo "SA1 the table\n";
    $update = (string) file_get_contents($path('administrator/sql/updates/mysql/3.0.0.sql'));
    $check('[SA1] ★ the install SQL and 3.0.0.sql make #__alfa_stock_alerts alike, with one waiting request per address and unit, the address compared letter by letter also on a shop that holds the table, and one row per unsubscribe secret; NEW_TABLES lists it', $try(static function () use ($install, $update, $create, $path): array {
        if (!class_exists('com_alfaInstallerScript', false)) {
            require_once $path('script.php');
        }

        $made = $create($install, '#__alfa_stock_alerts');

        return [
            $made !== '',
            $made === $create($update, '#__alfa_stock_alerts'),
            str_contains($made, 'UNIQUE KEY `idx_waiting` (`id_item`, `id_combination`, `email`, `waiting`)'),
            str_contains($made, 'UNIQUE KEY `idx_token` (`token`)'),
            preg_match('/`email` varchar\(254\) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin [^\n]*(?=,\n)/', $made, $address) === 1
                && $address[0] === '`email` ' . (new \ReflectionClassConstant('com_alfaInstallerScript', 'EXACT_ALERT_ADDRESS'))->getValue(),
            \in_array('#__alfa_stock_alerts', (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_TABLES'))->getValue(), true),
        ];
    }), [true, true, true, true, true, true]);

    // ── SA2 ─────────────────────────────────────────────────────────────────────
    echo "SA2 where the button shows\n";
    $shop(['stock_action' => 0, 'catalogue_only' => 0]);
    // A price result of the calculator: priced, or with none here (and one from a larger quantity, or none at all).
    $result = static function (bool $priced, ?int $from = null): PriceResult {
        $made = (new \ReflectionClass(PriceResult::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PriceResult::class, 'priced'))->setValue($made, $priced);
        (new \ReflectionProperty(PriceResult::class, 'pricedFrom'))->setValue($made, $from);

        return $made;
    };
    // The model's two steps on a product: its stock verdict (resolve()'s cart state), then its price (priceOnto()).
    $state = static function (object $item, ?string $status, ?PriceResult $price) use ($try): array|string {
        return $try(static function () use ($item, $status, $price): array {
            (new \ReflectionMethod(VariantHelper::class, 'buildCartState'))->invoke(null, $item, $status);
            VariantHelper::priceOnto(item: $item, result: $price);

            return [
                'show' => $item->cartState->showNotify,
                'may' => $item->cartState->mayNotify,
                'unit' => $item->cartState->notifyCombination,
                'selection' => $item->cartState->notifySelection,
            ];
        });
    };
    $plain = static fn (int|string|null $action): object => (object) ['id' => 7, 'stock_action' => $action, 'fields' => [], 'variant' => null, 'combinations' => []];
    $out = InventoryAvailabilityService::STATUS_OUT_OF_STOCK;
    $in = InventoryAvailabilityService::STATUS_IN_STOCK;
    $check('[SA2] ★ a plain product out of stock, action Notify: priced, shown; no price, not; priced from a larger quantity, shown; in stock, not; action none, not', [
        $state($plain(1), $out, $result(true)),
        $state($plain(1), $out, null),
        $state($plain(1), $out, $result(false, 5)),
        $state($plain(1), $out, $result(false)),
        $state($plain(1), $in, $result(true)),
        $state($plain(0), $out, $result(true)),
    ], [
        ['show' => true, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => true, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => false, 'unit' => 0, 'selection' => []],
    ]);
    $shop(['stock_action' => 1, 'catalogue_only' => 0]);
    $check('[SA2] ★ the product following the shop (-1) takes the shop\'s Notify', $state($plain(-1), $out, $result(true)), ['show' => true, 'may' => true, 'unit' => 0, 'selection' => []]);
    $shop(['stock_action' => 0, 'catalogue_only' => 1]);
    $check('[SA2] ★ catalogue-only mode: no button and no window, priced or not', [
        $state($plain(1), $out, $result(true)),
        $state($plain(1), $out, null),
    ], [
        ['show' => false, 'may' => false, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => false, 'unit' => 0, 'selection' => []],
    ]);
    $shop(['stock_action' => 0, 'catalogue_only' => 0]);
    // A product with two dimensions (fields 3 and 4) and three combinations: 41 its own Notify, 42 inheriting, 43 none.
    $variant = static function (int|string|null $productAction, ?int $active, bool $complete) {
        $combinations = [
            41 => (object) ['id' => 41, 'stock_action' => 1],
            42 => (object) ['id' => 42, 'stock_action' => null],
            43 => (object) ['id' => 43, 'stock_action' => 0],
        ];

        return (object) [
            'id' => 9,
            'stock_action' => $productAction,
            'fields' => [],
            'combinations' => array_values($combinations),
            'variant' => (object) [
                'variantFieldIds' => [3, 4],
                'activeCombination' => $active !== null ? $combinations[$active] : null,
                'selection' => $complete ? [3 => 12, 4 => 20] : [3 => 12],
                'complete' => $complete,
            ],
        ];
    };
    $check('[SA2] ★ a variant: its own Notify, shown with its combination and selection; inheriting the product\'s Notify, shown; its own none, not; an incomplete selection, not', [
        $state($variant(0, 41, true), $out, $result(true)),
        $state($variant(1, 42, true), $out, $result(true)),
        $state($variant(1, 43, true), $out, $result(true)),
        $state($variant(1, null, false), null, $result(true)),
        $state($variant(0, 41, true), $out, null),
    ], [
        ['show' => true, 'may' => true, 'unit' => 41, 'selection' => [3 => 12, 4 => 20]],
        ['show' => true, 'may' => true, 'unit' => 42, 'selection' => [3 => 12, 4 => 20]],
        ['show' => false, 'may' => true, 'unit' => 43, 'selection' => [3 => 12, 4 => 20]],
        ['show' => false, 'may' => true, 'unit' => 0, 'selection' => []],
        ['show' => false, 'may' => true, 'unit' => 41, 'selection' => [3 => 12, 4 => 20]],
    ]);
    $check('[SA2] ★ no combination takes Notify (the product none, 41 none): the product offers no window', $try(static function () use ($variant, $state, $out, $result): bool {
        $item = $variant(0, 43, true);
        $item->combinations[0]->stock_action = 0;

        return $state($item, $out, $result(true))['may'];
    }), false);

    // ── SA3 ─────────────────────────────────────────────────────────────────────
    echo "SA3 the layouts\n";
    // A layout of this copy, drawn as a site with no override of it draws it.
    $draw = static function (string $layout, mixed $displayData) use ($path): string {
        ob_start();
        include $path('site/layouts/' . str_replace('.', '/', $layout) . '.php');

        return (string) ob_get_clean();
    };
    $owed = static fn (): bool => (new \ReflectionProperty(StockAlertDialog::class, 'owed'))->getValue();
    $forget = static function (): void {
        (new \ReflectionProperty(StockAlertDialog::class, 'owed'))->setValue(null, false);
        (new \ReflectionProperty(StockAlertDialog::class, 'drawn'))->setValue(null, false);
    };
    $button = static function (string $html): array {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $found = (new \DOMXPath($dom))->query('//button[@data-action="cart-notify"]')->item(0);

        return $found instanceof \DOMElement ? [
            'item' => $found->getAttribute('data-item-id'),
            'combination' => $found->getAttribute('data-combination-id'),
            'selection' => json_decode($found->getAttribute('data-selection'), true),
            'name' => $found->getAttribute('data-product-name'),
            'popup' => $found->getAttribute('aria-haspopup'),
            'type' => $found->getAttribute('type'),
        ] : [];
    };
    $forget();
    $shown = $variant(0, 41, true);
    $shown->name = 'Coat';
    $shown->link = '/shop/coat';
    $state($shown, $out, $result(true));
    $check('[SA3] ★ a unit that offers it: the button names its product, combination and selection, opens a dialog, and the page owes the window', $try(static fn (): array => [$button($draw('cart.notify', $shown)), $owed()]), [
        ['item' => '9', 'combination' => '41', 'selection' => ['3' => 12, '4' => 20], 'name' => 'Coat', 'popup' => 'dialog', 'type' => 'button'],
        true,
    ]);
    $forget();
    $unpriced = $plain(1);
    $state($unpriced, $out, null);
    $check('[SA3] ★ no price: no button drawn (the window is still owed, for another unit or a later price); no cart state, nothing at all', $try(static fn (): array => [
        trim($draw('cart.notify', $unpriced)),
        $owed(),
        trim($draw('cart.notify', (object) ['id' => 3])),
    ]), ['', true, '']);
    $forget();
    $dialog = static function (string $html): array {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new \DOMXPath($dom);
        $one = static fn (string $query): string => trim((string) $xpath->evaluate('string(' . $query . ')'));

        return [
            'dialog' => (int) $xpath->evaluate('count(//dialog[@data-stock-alert and @aria-labelledby="alfa-stock-alert-title"])'),
            'email' => $one('//input[@name="email" and @type="email" and @required]/@value'),
            'consent' => (int) $xpath->evaluate('count(//input[@name="consent" and @type="checkbox" and @required])'),
            'captcha' => (int) $xpath->evaluate('count(//*[@id="suite-captcha"])'),
            'signin' => $one('//a[@data-stock-alert-signin]/@href'),
            'sentence' => $one('//*[@id="alfa-stock-alert-intro"]'),
            'done' => $one('//*[@data-stock-alert-done]//p'),
        ];
    };
    $check('[SA3] ★ the window: the e-mail filled for a signed-in customer, the consent box, both required, the captcha, the answer to show', $try(static fn (): array => $dialog($draw('cart.notify_dialog', [
        'action' => '/index.php?option=com_alfa&task=cart.notify&format=json', 'email' => 'eleni@example.invalid', 'signIn' => false, 'signInUrl' => '/login', 'captcha' => '<div id="suite-captcha"></div>',
    ]))), ['dialog' => 1, 'email' => 'eleni@example.invalid', 'consent' => 1, 'captcha' => 1, 'signin' => '', 'sentence' => 'COM_ALFA_STOCK_ALERT_INTRO', 'done' => 'COM_ALFA_STOCK_ALERT_ASKED']);
    $check('[SA3] ★ signed-in customers only, a visitor not signed in: the sentence to sign in and the sign-in link, no form', $try(static fn (): array => $dialog($draw('cart.notify_dialog', [
        'action' => '/x', 'email' => '', 'signIn' => true, 'signInUrl' => '/login', 'captcha' => '',
    ]))), ['dialog' => 1, 'email' => '', 'consent' => 0, 'captcha' => 0, 'signin' => '/login', 'sentence' => 'COM_ALFA_STOCK_ALERT_SIGN_IN', 'done' => '']);

    // ── SA4 ─────────────────────────────────────────────────────────────────────
    echo "SA4 the request\n";
    $lite = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $container = new \Joomla\DI\Container();
    $container->share(DatabaseInterface::class, $lite);
    $container->share('DatabaseDriver', $lite);
    Factory::$container = $container;

    foreach ($sqlite($create($install, '#__alfa_stock_alerts'), 'x_') as $statement) {
        $lite->setQuery($statement)->execute();
    }

    $alerts = new StockAlerts($lite);
    $now = '2026-12-14 12:00:00';
    $hash = StockAlerts::addressHash(address: '203.0.113.7', secret: 'suite-secret');
    $ask = static fn (array $over = []): string => $alerts->ask(...$over + [
        'itemId' => 7, 'combinationId' => 0, 'email' => 'Eleni@Example.invalid', 'consent' => true, 'offered' => true, 'membersOnly' => false,
        'userId' => 0, 'placeId' => 85, 'language' => 'el-GR', 'addressHash' => $hash, 'now' => $now,
    ]);
    $rows = static fn (): array => array_map(static fn (array $row): array => array_map(static fn ($value) => $value === null ? null : (string) $value, $row), (array) $lite->setQuery('SELECT id_item, id_combination, email, id_user, id_place, language, ip_hash, created, notified, waiting, token FROM x_alfa_stock_alerts ORDER BY id')->loadAssocList());
    $check('[SA4] ★ refused: no consent, a unit that does not offer it, a guest where signed-in customers only may ask, an address that is none; nothing written', $try(static fn (): array => [
        $ask(['consent' => false]),
        $ask(['offered' => false]),
        $ask(['membersOnly' => true]),
        $ask(['email' => 'not an address']),
        $rows(),
    ]), [StockAlerts::NO_CONSENT, StockAlerts::NOT_OFFERED, StockAlerts::SIGN_IN, StockAlerts::BAD_EMAIL, []]);
    $check('[SA4] ★ offeredBy: the cart state\'s showNotify for the combination asked; none without a cart state, without showNotify (no price, catalogue-only, in stock) or for another combination', [
        StockAlerts::offeredBy(cartState: (object) ['showNotify' => true, 'notifyCombination' => 41], combinationId: 41),
        StockAlerts::offeredBy(cartState: null, combinationId: 0),
        StockAlerts::offeredBy(cartState: (object) ['showNotify' => false, 'notifyCombination' => 0], combinationId: 0),
        StockAlerts::offeredBy(cartState: (object) ['showNotify' => true, 'notifyCombination' => 41], combinationId: 42),
    ], [true, false, false, false]);
    $check('[SA4] ★ taken: the address in lower case, the language, the keyed hash of the network address and never the address, waiting', $try(static fn (): array => [$ask(), $rows()]), [
        StockAlerts::ASKED,
        [['id_item' => '7', 'id_combination' => '0', 'email' => 'eleni@example.invalid', 'id_user' => '0', 'id_place' => '85', 'language' => 'el-GR', 'ip_hash' => hash_hmac('sha256', '203.0.113.7', 'suite-secret'), 'created' => $now, 'notified' => null, 'waiting' => '1', 'token' => null]],
    ]);
    $check('[SA4] ★ asked again, in other letters: the same answer, still one row; a signed-in customer of a members-only shop for a variant: a second row with the account', $try(static fn (): array => [
        $ask(['email' => '  ELENI@example.INVALID ']),
        \count($rows()),
        $ask(['combinationId' => 41, 'itemId' => 9, 'userId' => 42, 'membersOnly' => true]),
        array_map(static fn (array $row): array => [$row['id_item'], $row['id_combination'], $row['id_user']], $rows()),
    ]), [StockAlerts::ASKED, 1, StockAlerts::ASKED, [['7', '0', '0'], ['9', '41', '42']]]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();
    $check('[SA4] ★ asked as a guest, then signed in: the one request takes the account, the place and the language of the newer asking; a guest, or another account, who types the address changes nothing of it', $try(static function () use ($ask, $rows): array {
        $holds = static fn (): array => array_map(static fn (array $row): array => [$row['id_user'], $row['id_place'], $row['language']], $rows());
        $answers = [$ask(), $ask(['userId' => 42, 'placeId' => 86, 'language' => 'en-GB'])];
        $signedIn = $holds();
        array_push($answers, $ask(['placeId' => 87]), $ask(['userId' => 43, 'placeId' => 88]));
        $others = $holds();
        $answers[] = $ask(['userId' => 42, 'placeId' => 0]);

        return [array_unique($answers), $signedIn, $others, $holds()];
    }), [[StockAlerts::ASKED], [['42', '86', 'en-GB']], [['42', '86', 'en-GB']], [['42', '0', 'el-GR']]]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();
    $check('[SA4] ★ one network address: ' . StockAlerts::PER_ADDRESS_HOUR . ' requests in an hour, the next refused; an hour later taken again', $try(static function () use ($ask, $rows): array {
        $answers = [];

        for ($i = 1; $i <= StockAlerts::PER_ADDRESS_HOUR + 1; $i++) {
            $answers[] = $ask(['email' => 'visitor' . $i . '@example.invalid']);
        }

        return [array_count_values($answers), $ask(['email' => 'later@example.invalid', 'now' => '2026-12-14 13:00:01']), \count($rows())];
    }), [[StockAlerts::ASKED => StockAlerts::PER_ADDRESS_HOUR, StockAlerts::TOO_MANY => 1], StockAlerts::ASKED, StockAlerts::PER_ADDRESS_HOUR + 1]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();
    $check('[SA4] ★ one e-mail address from many network addresses: ' . StockAlerts::PER_EMAIL_HOUR . ' new requests in an hour, the next refused', $try(static function () use ($ask): array {
        $answers = [];

        for ($i = 1; $i <= StockAlerts::PER_EMAIL_HOUR + 1; $i++) {
            $answers[] = $ask(['itemId' => 100 + $i, 'addressHash' => StockAlerts::addressHash(address: '198.51.100.' . $i, secret: 'suite-secret')]);
        }

        return array_count_values($answers);
    }), [StockAlerts::ASKED => StockAlerts::PER_EMAIL_HOUR, StockAlerts::TOO_MANY => 1]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();
    $check('[SA4] ★ one e-mail address holds ' . StockAlerts::WAITING_PER_EMAIL . ' waiting requests at most, whenever they were made', $try(static function () use ($ask, $lite): array {
        for ($i = 1; $i <= StockAlerts::WAITING_PER_EMAIL; $i++) {
            $lite->setQuery("INSERT INTO x_alfa_stock_alerts (id_item, id_combination, email, id_user, language, ip_hash, created, waiting) VALUES (" . (200 + $i) . ", 0, 'eleni@example.invalid', 0, 'el-GR', 'x', '2026-11-01 10:00:00', 1)")->execute();
        }

        return [$ask(['itemId' => 300]), $ask(['itemId' => 300, 'email' => 'other@example.invalid'])];
    }), [StockAlerts::TOO_MANY, StockAlerts::ASKED]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();

    // ── SA5 ─────────────────────────────────────────────────────────────────────
    echo "SA5 the endpoint in catalogue-only mode\n";
    $shop(['catalogue_only' => 1]);
    $check('[SA5] ★ the notify task is refused before anything is read: JSON with the catalogue-only sentence, nothing written', $try(static function () use ($rows, $docroot): array {
        // In a process of its own: the application's close() ends the process.
        $answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' part=endpoint 2>&1'), true);

        return [$answer['success'] ?? null, $answer['message'] ?? null, \count($rows())];
    }), [false, 'COM_ALFA_CATALOGUE_ONLY_NOTICE', 0]);
    $shop(['stock_action' => 0, 'catalogue_only' => 0]);

    // ── SA8 ─────────────────────────────────────────────────────────────────────
    echo "SA8 the endpoint whole, with the site's captcha\n";
    $request = static function (array $case) use ($docroot): mixed {
        $said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' part=request ' . escapeshellarg('case=' . base64_encode((string) json_encode($case))) . ' 2>&1');
        // Its two lines of JSON, whatever the harness says around them (the runner's mail guard has its own line); with
        // anything else of it, an error among them, the check shows all it said.
        $lines = array_values(array_filter(array_map(static fn (string $line): mixed => json_decode($line, true), explode("\n", $said)), is_array(...)));
        [$answer, $kept] = $lines + [[], []];

        return \count($lines) === 2 && isset($kept['drawn'], $kept['rows']) ? [$kept['drawn'], $answer['success'] ?? null, $answer['message'] ?? null, $kept['rows']] : $said;
    };
    $taken = static fn (int $drawn): array => [$drawn, true, 'COM_ALFA_STOCK_ALERT_ASKED', 1];
    $refused = [1, false, 'COM_ALFA_STOCK_ALERT_CAPTCHA', 0];
    $check('[SA8] ★ a site with no captcha, its setting 0, the text 0, empty, null or not there: none drawn, none asked, the request taken', array_map($request, [
        ['site' => 0], ['site' => '0'], ['site' => ''], ['site' => null], [],
    ]), array_fill(0, 5, $taken(0)));
    $check('[SA8] ★ a site with a captcha: drawn; refused with no answer, an empty one and a wrong one, taken with its own yes', array_map($request, [
        ['site' => 'suite'], ['site' => 'suite', 'answer' => ''], ['site' => 'suite', 'answer' => 'wrong'], ['site' => 'suite', 'answer' => 'right'],
    ]), [$refused, $refused, $refused, $taken(1)]);
    $check('[SA8] ★ the captcha the shop\'s options name, over the site\'s: one where the site has none, none where the site has one', array_map($request, [
        ['site' => '0', 'shop' => 'suite'], ['site' => '0', 'shop' => 'suite', 'answer' => 'right'], ['site' => 'suite', 'shop' => '0'],
    ]), [$refused, $taken(1), $taken(0)]);
    $check('[SA8] ★ one the page\'s menu item alone names, which the request does not carry: the window and the request keep to the site\'s, none or its own', array_map($request, [
        ['site' => '0', 'menu' => 'suite'], ['site' => 'suite', 'menu' => '0'], ['site' => 'suite', 'menu' => '0', 'answer' => 'right'],
    ]), [$taken(0), $refused, $taken(1)]);

    // ── SA7 ─────────────────────────────────────────────────────────────────────
    echo "SA7 the e-mail\n";
    $mail = $try(static function () use ($path): array {
        $displayData = [
            'langTag' => 'el-GR',
            'text' => static fn (string $key, string ...$values): string => $key . ($values === [] ? '' : ':' . implode('|', $values)),
            'subject' => 'COM_ALFA_STOCK_ALERT_MAIL_SUBJECT:Coat',
            'siteName' => 'Shop',
            'productName' => 'Coat',
            'productUrl' => 'https://shop.example/el/coat?sel%5B3%5D=12',
            'unsubscribeUrl' => 'https://shop.example/index.php?option=com_alfa&task=stockalert.unsubscribe&token=abc&lang=el-GR',
        ];
        ob_start();
        include $path('administrator/layouts/emails/stockalert/default.php');
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . (string) ob_get_clean());
        $xpath = new \DOMXPath($dom);

        return [
            'lang' => $xpath->evaluate('string(//html/@lang)'),
            'title' => $xpath->evaluate('string(//title)'),
            'name' => trim((string) $xpath->evaluate('string(//h1)')),
            'links' => array_map(static fn (\DOMElement $a): array => [trim($a->textContent), $a->getAttribute('href')], iterator_to_array($xpath->query('//a'))),
            'intro' => str_contains($dom->textContent, 'COM_ALFA_STOCK_ALERT_MAIL_INTRO') && str_contains($dom->textContent, 'COM_ALFA_STOCK_ALERT_MAIL_ONCE'),
        ];
    });
    $check('[SA7] ★ the e-mail: in the request\'s language, the product\'s name, its page and the link that deletes the request, the words through the language given', $mail, [
        'lang' => 'el-GR',
        'title' => 'COM_ALFA_STOCK_ALERT_MAIL_SUBJECT:Coat',
        'name' => 'Coat',
        'links' => [
            ['COM_ALFA_STOCK_ALERT_MAIL_LINK', 'https://shop.example/el/coat?sel%5B3%5D=12'],
            ['COM_ALFA_STOCK_ALERT_MAIL_FORGET', 'https://shop.example/index.php?option=com_alfa&task=stockalert.unsubscribe&token=abc&lang=el-GR'],
        ],
        'intro' => true,
    ]);
    $check('[SA7] ★ the unsubscribe secret: the same for a request each time, another for another, never the hash kept', [
        StockAlerts::unsubscribeSecret(id: 5, secret: 's') === StockAlerts::unsubscribeSecret(id: 5, secret: 's'),
        StockAlerts::unsubscribeSecret(id: 5, secret: 's') === StockAlerts::unsubscribeSecret(id: 6, secret: 's'),
        StockAlerts::tokenOf(StockAlerts::unsubscribeSecret(id: 5, secret: 's')) === StockAlerts::unsubscribeSecret(id: 5, secret: 's'),
        \strlen(StockAlerts::tokenOf('x')),
    ], [true, false, false, 64]);
    $check('[SA7] ★ marked sent: notified, no longer waiting, not counted for a rise; the same address may ask for the unit anew', $try(static function () use ($alerts, $ask, $lite): array {
        $ask();
        $id = (int) $lite->setQuery('SELECT id FROM x_alfa_stock_alerts')->loadResult();
        $before = $alerts->waitingFor(itemId: 7, combinationId: 0);
        $alerts->markSent(id: $id, now: '2026-12-14 15:00:00');
        $row = $alerts->find(id: $id);

        return [$before, $alerts->waitingFor(itemId: 7, combinationId: 0), $row?->waiting, $row?->notified, $alerts->waitingAfter(itemId: 7, combinationId: 0, afterId: 0, limit: 10), $ask(), $alerts->waitingFor(itemId: 7, combinationId: 0)];
    }), [1, 0, null, '2026-12-14 15:00:00', [], StockAlerts::ASKED, 1]);
    $lite->setQuery('DELETE FROM x_alfa_stock_alerts')->execute();

    // ── SA6 ─────────────────────────────────────────────────────────────────────
    echo "SA6 the window in headless Chrome\n";
    $unmeasured = [];

    if (HeadlessChrome::binary() === '') {
        $unmeasured[] = '[SA6]';
        echo "  skip  [SA6] not measured: no Chrome here\n";
    } else {
        $forget();
        $css = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($path($file)), ['media/css/site/tokens.css', 'media/css/site/general.css', 'media/css/site/cart-added.css']));
        // The page: a link before the product, the product's button as the layout draws it, the window as the page
        // draws it. Joomla's script options give the token; fetch is the cart's answer, set by each step, and each
        // request is kept.
        $page = static function (bool $signIn) use ($draw, $shown, $css, $path): string {
            return '<!DOCTYPE html><html lang="en" data-theme="auto"><head><meta charset="utf-8"><style>' . $css . '</style>'
                . '<script>window.Joomla = {getOptions: (name, fallback) => name === "csrf.token" ? "suite-token" : fallback};'
                . 'window.sent = []; window.answer = {success: true, message: "COM_ALFA_STOCK_ALERT_ASKED"};'
                . 'window.fetch = async (url, init) => { const body = {}; init.body.forEach((value, name) => { body[name] = value; });'
                . 'window.sent.push({url: new URL(url).search, headers: init.headers, body: body});'
                . 'return new Response(JSON.stringify(window.answer), {headers: {"Content-Type": "application/json"}}); };</script>'
                . '</head><body><a id="home" href="#home">Home</a><main><div class="alfa-app" data-item-id="9">' . $draw('cart.notify', $shown) . '</div></main>'
                . $draw('cart.notify_dialog', ['action' => '/index.php?option=com_alfa&task=cart.notify&format=json', 'email' => '', 'signIn' => $signIn, 'signInUrl' => '/index.php?option=com_users&view=login', 'captcha' => ''])
                . '<script>' . file_get_contents($path('media/js/site/cart/notify.js')) . '</script></body></html>';
        };
        $steps = <<<'JS'
            JSON.stringify({
                active: document.activeElement ? (document.activeElement.dataset.action || document.activeElement.id || document.activeElement.className || document.activeElement.tagName) : '',
                open: document.querySelector('[data-stock-alert]').open,
                product: (document.querySelector('[data-stock-alert-product]') || {}).textContent || '',
                formHidden: document.querySelector('[data-stock-alert-form]') ? document.querySelector('[data-stock-alert-form]').hidden : null,
                doneHidden: document.querySelector('[data-stock-alert-done]') ? document.querySelector('[data-stock-alert-done]').hidden : null,
                error: document.querySelector('[data-stock-alert-error]') && !document.querySelector('[data-stock-alert-error]').hidden ? document.querySelector('[data-stock-alert-error]').textContent : '',
                sent: window.sent.length,
            })
            JS;
        $seen = HeadlessChrome::session($page(false), static function (HeadlessChromeTab $tab) use ($steps): array {
            $read = static fn (): array => (array) json_decode((string) $tab->evaluate($steps), true);
            $out = [];
            $tab->key('Tab');
            $tab->key('Tab');
            $out['reached'] = $read()['active'];
            $tab->key('Enter');
            $tab->wait(50);
            $out['opened'] = $read();
            $out['inert'] = $tab->evaluate('(() => { document.getElementById("home").focus(); return document.activeElement.id === "home"; })()');
            $tab->key('Escape');
            $tab->wait(50);
            $out['escaped'] = $read();
            $tab->key('Enter');
            $tab->wait(50);
            $tab->evaluate('(() => { document.querySelector("[name=email]").value = "eleni@example.invalid"; document.querySelector("[data-stock-alert-form]").requestSubmit(); return true; })()');
            $tab->wait(100);
            $out['unconsented'] = $read();
            $tab->evaluate('(() => { document.querySelector("[name=consent]").checked = true; document.querySelector("[data-stock-alert-form]").requestSubmit(); return true; })()');
            $tab->wait(200);
            $out['sent'] = $read();
            $out['request'] = json_decode((string) $tab->evaluate('JSON.stringify(window.sent[0])'), true);
            $tab->evaluate('(() => { document.querySelector("[data-stock-alert-done] [data-action=stock-alert-close]").click(); return true; })()');
            $tab->wait(50);
            $out['closed'] = $read();
            $tab->evaluate('window.answer = {success: false, message: "COM_ALFA_STOCK_ALERT_TOO_MANY"}');
            $tab->key('Enter');
            $tab->wait(50);
            $tab->evaluate('(() => { document.querySelector("[name=consent]").checked = true; document.querySelector("[data-stock-alert-form]").requestSubmit(); return true; })()');
            $tab->wait(200);
            $out['refused'] = $read();
            $out['surface'] = $tab->evaluate('getComputedStyle(document.querySelector("[data-stock-alert]")).backgroundColor');

            return $out;
        });
        $closedOn = ['active' => 'cart-notify', 'open' => false, 'product' => 'Coat', 'formHidden' => false, 'doneHidden' => true, 'error' => '', 'sent' => 0];
        $check('[SA6] ★ Tab reaches the button, Enter opens the window on the e-mail with the product\'s name, the page behind cannot take the focus, Escape closes it with the focus back on the button', [
            $seen['reached'] ?? null, $seen['opened'] ?? null, $seen['inert'] ?? null, $seen['escaped'] ?? null,
        ], [
            'cart-notify',
            ['active' => 'alfa-stock-alert-email', 'open' => true, 'product' => 'Coat', 'formHidden' => false, 'doneHidden' => true, 'error' => '', 'sent' => 0],
            false,
            $closedOn,
        ]);
        $check('[SA6] ★ a send without consent sends nothing; with it, the unit, the address, the consent and the token go to the cart\'s task, and "We will let you know" shows in the window with the focus', [
            $seen['unconsented']['sent'] ?? null,
            $seen['unconsented']['open'] ?? null,
            $seen['sent'] ?? null,
            $seen['request'] ?? null,
        ], [
            0,
            true,
            ['active' => 'stock-alert-done-text', 'open' => true, 'product' => 'Coat', 'formHidden' => true, 'doneHidden' => false, 'error' => '', 'sent' => 1],
            [
                'url' => '?option=com_alfa&task=cart.notify&format=json',
                'headers' => ['X-Requested-With' => 'XMLHttpRequest', 'X-CSRF-Token' => 'suite-token'],
                'body' => ['email' => 'eleni@example.invalid', 'consent' => '1', 'item_id' => '9', 'combination_id' => '41', 'sel[3]' => '12', 'sel[4]' => '20'],
            ],
        ]);
        $check('[SA6] ★ the Close button closes it with the focus back on the button; a refusal is said in the window, the form kept', [
            $seen['closed'] ?? null,
            $seen['refused'] ?? null,
        ], [
            ['active' => 'cart-notify', 'open' => false, 'product' => 'Coat', 'formHidden' => true, 'doneHidden' => false, 'error' => '', 'sent' => 1],
            ['active' => 'alfa-stock-alert-email', 'open' => true, 'product' => 'Coat', 'formHidden' => false, 'doneHidden' => true, 'error' => 'COM_ALFA_STOCK_ALERT_TOO_MANY', 'sent' => 2],
        ]);
        $dark = HeadlessChrome::session($page(false), static fn (HeadlessChromeTab $tab): mixed => $tab->evaluate('getComputedStyle(document.querySelector("[data-stock-alert]")).backgroundColor'), 'dark');
        $check('[SA6] ★ the window reads the palette: white in light, the dark surface in dark (a template that follows the device)', [$seen['surface'] ?? null, $dark], ['rgb(255, 255, 255)', 'rgb(31, 41, 55)']);
        $signedOut = HeadlessChrome::session($page(true), static function (HeadlessChromeTab $tab): array {
            $tab->evaluate('(() => { document.querySelector("[data-action=cart-notify]").click(); return true; })()');
            $tab->wait(50);

            return [
                'active' => $tab->evaluate('document.activeElement.hasAttribute("data-stock-alert-signin")'),
                'return' => $tab->evaluate('new URL(document.querySelector("[data-stock-alert-signin]").href).searchParams.get("return")'),
                'forms' => $tab->evaluate('document.querySelectorAll("[data-stock-alert] form").length'),
            ];
        });
        $check('[SA6] ★ signed-in customers only, a visitor not signed in: the window opens on the sign-in link, which returns to the product; no form', $signedOut, [
            'active' => true,
            'return' => base64_encode('file:///shop/coat'),
            'forms' => 0,
        ]);
    }

    echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";

    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}
