<?php

/**
 * THE METHODS CODES ON A PRODUCT'S PAGE: THE WHOLE BLOCK, EACH PLUGIN'S PART BELOW ITS METHOD, ONCE; ONE METHOD OR THE
 * NAMES, CORE'S VALUES ONLY.
 *
 * The owner's answer A of 11 Dec (the ruling R1): a plugin's part sits below its own method inside the methods block,
 * wherever the shop places the block, never anywhere else and never twice; a developer who wants another place picks
 * another surface. The block a text prints is the buy box's own: core's row of each method (the layout methods.item)
 * then what its plugin added, as the page's one collection placed them (MethodSurfaces). A code that names one method,
 * {apayment 2}, and the names, show=label, print the method's own values set in the administration and ask no plugin.
 *
 *   [MC1] ★ a text that holds the whole block, {apayment}, draws each method's row with its plugin's part right below
 *         it, in the methods' order, each once; printed a second time, it prints nothing, so no part shows twice; no
 *         plugin is asked by the text, only by the page's one collection.
 *   [MC2] ★ a code that names one method, {apayment 3}, draws core's row of that method alone in core's frame, never
 *         its plugin's part, whatever its switch ({apayment 2}, switched off); show=label prints the names and
 *         show=content the descriptions; none of them asks a plugin or draws the block's layout.
 *   [MC3] the methods' slots are printed by the block's layout alone (item.methods): no template or other layout of
 *         the storefront prints them, so a plugin's part stands nowhere but below its method in the block.
 *   [MC4] ★ the method's own values set in the administration, no price (the owner's answer B): show=image prints a
 *         method's picture through core's own layout of it (methods.image), nothing for a method without one, and
 *         the block's pictures without a number; with show=label, image=yes puts each picture before its name; a
 *         code refuses image= without show=label, a value of image= other than yes or no, and show=price; none of
 *         them asks a plugin.
 *
 * Joomla's libraries with no database: the codes, the block's layouts and the page's collection are the component's
 * own; the published methods stand in AlfaHelper's cache and their pictures in MediaHelper's memo of the request, the
 * plugins are stand-ins given to the collection, and the component's layout helper below draws the component's own
 * layout files and names the rest (core's row as row:<method>, a plugin's part as <plugin>:<layout>).
 *
 *   php tests/item/method-codes-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/method-codes-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace {
    PHP_SAPI === 'cli' or exit;

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[ltrim($name, '-')] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $component = \dirname(__DIR__, 2);
    $installed = !is_dir($component . '/administrator/src');
    $siteRoot = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
    $adminRoot = $installed ? $component : $component . '/administrator';

    if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($siteRoot . '/src/Service/Content/TextVariables.php')) {
        fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    define('_JEXEC', 1);
    define('JDEBUG', false);
    define('JPATH_BASE', $docroot);
    require $docroot . '/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminRoot . '/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteRoot . '/src');
    \Alfa\Component\Alfa\Site\Helper\Layout::$root = $siteRoot . '/layouts';

    // The request's language, which the codes load their words into: Joomla's site application, made without its
    // request, holding one (no file of it is here; a code's words are not read), and a configuration of its own, as a
    // suite's application has one: the runner's MailOff tells it mail is off (build 98).
    $application = (new \ReflectionClass(\Joomla\CMS\Application\SiteApplication::class))->newInstanceWithoutConstructor();
    (new \ReflectionProperty(\Joomla\Application\AbstractApplication::class, 'config'))->setValue($application, new \Joomla\Registry\Registry());
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'language'))->setValue($application, new \Joomla\CMS\Language\Language('en-GB'));
    \Joomla\CMS\Factory::$application = $application;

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

    /** What a drawing shows, in order: the block's frames, core's rows, the plugins' parts and the marks of the blocks. */
    $shown = static function (string $html): array {
        preg_match_all('/item-(payment|shipment)-methods"|\b(row:\d+|[a-z]+:part)\b|data-alfa-methods="[0-9a-f]+ (box|text) (apayment|ashipping)"/', $html, $found, PREG_SET_ORDER);

        return array_map(static fn (array $match): string => match (true) {
            ($match[1] ?? '') !== '' => 'frame:' . $match[1],
            ($match[2] ?? '') !== '' => $match[2],
            default => 'mark:' . $match[3] . ' ' . $match[4],
        }, $found);
    };

    // The request's published payment methods, as AlfaHelper's own cache holds them, open to every product and visitor:
    // card and cod set to show on the product page, bank switched off; no picture of any.
    $published = static fn (int $id, string $type, bool $shown): object => (object) [
        'id' => $id, 'type' => $type, 'name' => 'Method ' . $id, 'description' => 'Said of ' . $id, 'show_on_product' => (int) $shown,
        'manufacturers' => '0', 'categories' => '0', 'excluded_categories' => '', 'usergroups' => '0', 'users' => '0',
        'places' => '0', 'shipments' => '0',
    ];
    (new \ReflectionProperty(\Alfa\Component\Alfa\Site\Helper\AlfaHelper::class, 'loaded'))->setValue(null, [
        'payment' => [1 => $published(1, 'card', true), 2 => $published(2, 'bank', false), 3 => $published(3, 'cod', true)],
        'shipment' => [],
    ]);
    (new \ReflectionProperty(\Alfa\Component\Alfa\Administrator\Helper\MediaHelper::class, 'mediaRead'))->setValue(null, ['payment|1,2,3|0|0' => []]);

    // The page's product as its view holds it: every method that applies judged by the model, the block's in its lists,
    // then the page's one collection asks each method's plugin of the block (card and cod each add a part in the
    // methods place) and hands the item the slots.
    $page = (object) ['id' => 7, 'categories' => [], 'manufacturers' => [], 'surfaces' => []];
    $judged = \Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods::judge(item: $page, kind: 'payment', groups: [1], userId: 0);
    $page->payment_methods = \Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods::inBlock($judged);
    $page->shipment_methods = [];
    $asked = [];
    $collected = \Alfa\Component\Alfa\Site\Service\Catalog\MethodSurfaces::collect(
        item: $page,
        slots: [],
        images: [],
        ask: static function (string $group, string $type, object $event) use (&$asked): void {
            $asked[] = $type . '#' . (int) $event->getMethod()->id;

            if (\in_array($type, ['card', 'cod'], true)) {
                $event->paymentMethods()->setLayout('part')->setData(['method' => (int) $event->getMethod()->id]);
            }
        },
        sellsOnline: true,
    );
    $page->surfaces = new \Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap($collected['slots']);
    \Alfa\Component\Alfa\Site\Helper\PageProduct::set($page);
    $collectedAsked = $asked;
    $prepare = static fn (string $text): string => \Alfa\Component\Alfa\Site\Service\Content\TextVariables::prepare(
        text: $text,
        context: \Alfa\Component\Alfa\Site\Service\Content\TextVariables::PRODUCT_CONTEXT,
    );

    echo "The methods codes on a product's page\n" . str_repeat('=', 70) . "\n";

    // ── MC1 ─────────────────────────────────────────────────────────────────
    echo "MC1 the whole block, each plugin's part below its method, once\n";
    \Alfa\Component\Alfa\Site\Helper\Layout::forget();
    $first = $prepare('<p>Pay as you like:</p><p>{apayment}</p>');
    $second = $prepare('<p>{apayment}</p>');
    $check('[MC1] ★ a text that holds the block draws each method\'s row with its plugin\'s part right below it, in order, each once, the block signed', $shown($first), [
        'mark:text apayment', 'frame:payment', 'row:1', 'card:part', 'row:3', 'cod:part',
    ]);
    $check('[MC1] ★ printed a second time, the block prints nothing: no part shows twice', [$shown($second), trim($second)], [[], '']);
    $check('[MC1] ★ the plugins were asked by the page\'s one collection, once each for the block\'s methods, and by no text', [$collectedAsked, $asked], [['card#1', 'cod#3'], ['card#1', 'cod#3']]);

    // ── MC2 ─────────────────────────────────────────────────────────────────
    echo "MC2 one method, the names, the descriptions: core's values only\n";
    \Alfa\Component\Alfa\Site\Helper\Layout::forget();
    $one = $prepare('<p>{apayment 3}</p><p>{apayment 2}</p>');
    $words = $prepare('<p>We take {apayment show=label}.</p><p>{apayment 3 show=content}</p>');
    $check('[MC2] ★ a code that names one method draws core\'s row of it alone in core\'s frame, whatever its switch: no plugin\'s part, and no mark, since it is not the block', $shown($one), ['frame:payment', 'row:3', 'frame:payment', 'row:2']);
    $check('[MC2] ★ show=label prints the block\'s names, show=content the method\'s description, and nothing of the block', [
        str_contains($words, '<span class="amethods-names">Method 1, Method 3</span>'),
        str_contains($words, '<span class="amethods-description">Said of 3</span>'),
        $shown($words),
    ], [true, true, []]);
    $check('[MC2] ★ none of them asks a plugin or draws the block\'s layout', [
        $asked,
        array_values(array_unique(array_intersect(\Alfa\Component\Alfa\Site\Helper\Layout::asked(), ['item.methods', 'item.surfaces']))),
    ], [['card#1', 'cod#3'], []]);

    // ── MC3 ─────────────────────────────────────────────────────────────────
    echo "MC3 the block's layout alone prints the methods' slots\n";
    $printers = [];

    foreach ([$siteRoot . '/tmpl', $siteRoot . '/layouts'] as $folder) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && preg_match('/ItemSurface::(?:Payment|Shipment)Methods\b/', (string) file_get_contents($file->getPathname())) === 1) {
                $printers[] = substr($file->getPathname(), \strlen($siteRoot) + 1);
            }
        }
    }

    sort($printers);
    $check('[MC3] the methods\' slots are printed by the block\'s layout alone, so a part stands below its method in the block and nowhere else', $printers, ['layouts/item/methods.php']);

    // ── MC4 ─────────────────────────────────────────────────────────────────
    echo "MC4 the pictures, through core's own layout of them\n";
    // Pictures for card and cod, none for bank, as MediaHelper's memo of the request holds them.
    (new \ReflectionProperty(\Alfa\Component\Alfa\Administrator\Helper\MediaHelper::class, 'mediaRead'))->setValue(null, ['payment|1,2,3|0|0' => [
        1 => [(object) ['url' => 'images/card.png', 'thumbnail_url' => 'images/card-small.png', 'alt' => 'Card']],
        3 => [(object) ['url' => 'images/cod.png', 'alt' => '']],
    ]]);
    $cod = '<span class="method-image"><img src="images/cod.png" alt="" loading="lazy"></span>';
    $card = '<span class="method-image"><img src="images/card-small.png" alt="Card" loading="lazy"></span>';
    $check('[MC4] ★ show=image: one method\'s picture through methods.image, nothing for a method without one; without a number the block\'s pictures, in order', [
        trim($prepare('<p>{apayment 3 show=image}</p>')),
        trim($prepare('<p>{apayment 2 show=image}</p>')),
        trim($prepare('<p>{apayment show=image}</p>')),
    ], [
        '<p><span class="amethods-images">' . $cod . '</span></p>',
        '',
        '<p><span class="amethods-images">' . $card . $cod . '</span></p>',
    ]);
    $check('[MC4] ★ show=label image=yes puts each method\'s picture before its name; without it the names alone', [
        trim($prepare('<p>{apayment show=label image=yes}</p>')),
        trim($prepare('<p>{apayment show=label image=no}</p>')),
    ], [
        '<p><span class="amethods-names">' . $card . 'Method 1, ' . $cod . 'Method 3</span></p>',
        '<p><span class="amethods-names">Method 1, Method 3</span></p>',
    ]);
    $read = static function (string $code): string {
        preg_match('/^\{([a-z]+)(.*)\}$/s', $code, $parts);
        $token = \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::parse(name: $parts[1] ?? '', said: $parts[2] ?? '', typed: $code);

        return \is_string($token) ? $token : 'read';
    };
    $check('[MC4] ★ a code refuses image= without show=label, a value of image= other than yes or no, and show=price; show=image and image=yes with show=label are read', [
        $read('{apayment 3 show=content image=yes}'),
        $read('{apayment image=yes}'),
        $read('{apayment show=label image=large}'),
        $read('{apayment show=price}'),
        $read('{apayment 3 show=image}'),
        $read('{ashipping show=label image=yes}'),
    ], [
        \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::UNKNOWN_OPTION,
        \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::UNKNOWN_OPTION,
        \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::BAD_VALUE,
        \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::BAD_VALUE,
        'read',
        'read',
    ]);
    $check('[MC4] none of them asks a plugin', $asked, ['card#1', 'cod#3']);

    echo "\nmethod codes: {$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

namespace Alfa\Component\Alfa\Site\Helper {
    /**
     * The component's layout helper, drawing the component's own layout files of the methods and their codes, and
     * naming the rest: core's row of a method as row:<method>, a plugin's part as <plugin>:<layout>. It keeps the
     * layouts it was asked for.
     */
    final class Layout
    {
        /** The component's layouts folder. */
        public static string $root = '';

        /** @var list<string> The layouts asked for, in order. */
        private static array $drawn = [];

        /**
         * The layouts asked for since the last forget(), in order.
         *
         * @return list<string>
         */
        public static function asked(): array
        {
            return self::$drawn;
        }

        /** Forget the layouts asked for so far. */
        public static function forget(): void
        {
            self::$drawn = [];
        }

        /** The layouts drawn from the component's own files. */
        private const OWN = ['item.methods', 'item.surfaces', 'tokens.apayment', 'tokens.ashipping', 'tokens.methods', 'methods.image'];

        public static function render(string $layout, array|object $data = [], string $pluginType = '', string $pluginName = ''): string
        {
            self::$drawn[] = $layout;

            if ($pluginName !== '') {
                return '<span>' . $pluginName . ':' . $layout . '</span>';
            }

            if ($layout === 'methods.item') {
                return '<span>row:' . (int) (((array) $data)['method']->id ?? 0) . '</span>';
            }

            if (!\in_array($layout, self::OWN, true)) {
                return '<span>' . $layout . '</span>';
            }

            $displayData = $data;
            ob_start();

            try {
                include self::$root . '/' . str_replace('.', '/', $layout) . '.php';
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        }
    }
}
