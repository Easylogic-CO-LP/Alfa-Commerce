<?php

/**
 * THE PRODUCT PAGE'S SECTIONS: WHICH, IN WHAT ORDER, AND WHAT A PRODUCT'S OWN SECTION DOES TO A GENERAL ONE.
 *
 * PageSections::collect() builds the sections under a product's gallery and buy box: the description, the
 * specifications, the general sections of Options, the product's own sections, the fields placed in a section of their
 * own and the plugins' sections. This suite proves how it orders them and what a product's section that names a
 * general section does to it. PageSections and ItemSections are the component's own; Joomla is not booted and nothing
 * is read from a database: the few CMS classes they call are stand-ins declared here (Text answers the key, Surface
 * and Layout draw a mark per slot), and Joomla's Registry comes from the docroot's vendor folder.
 *
 *   [PS1] the order: the description, the specifications, then the general sections, the product's own and the
 *         fields' sections by their ordering number, the plugins' sections last; a general section a product's
 *         categories do not admit is not there.
 *   [PS2] a product's section that replaces a general section keeps that section's place in the order, whatever
 *         number the product's row holds; its body is the product's and its title the general one's when it gives
 *         none; an empty body removes the section; a product's section of its own is placed by its own number.
 *
 *   php tests/item/page-sections-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/page-sections-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace {
    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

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

    require_once $docroot . '/libraries/vendor/autoload.php';

    // The component's own files: beside this suite in the repository, in the component's folders on a site.
    $sources = [
        'ItemSurface' => ['administrator/src/Event/ItemFields/ItemSurface.php', 'administrator/components/com_alfa/src/Event/ItemFields/ItemSurface.php'],
        'ItemSections' => ['administrator/src/Service/Catalog/ItemSections.php', 'administrator/components/com_alfa/src/Service/Catalog/ItemSections.php'],
        'PageSections' => ['site/src/Helper/PageSections.php', 'components/com_alfa/src/Helper/PageSections.php'],
    ];

    foreach ($sources as $name => [$inRepository, $onSite]) {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        if (!is_file($file)) {
            fwrite(STDERR, "The component's {$name} was not found: the suite reads the repository or an installed site.\n");
            exit(2);
        }

        require_once $file;
    }

    $pass = 0;
    $fail = 0;

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
    }

    /** A general section of Options as the Options form stores it. */
    function general_row(string $key, int $ordering, string $title, string $body, array $categories = []): array
    {
        return ['key' => $key, 'title' => ['*' => $title], 'body' => ['*' => $body], 'ordering' => $ordering, 'categories' => $categories];
    }

    /** A product's own section as the item model hands it on. */
    function product_row(int $id, string $replaces, int $position, string $title, string $body): object
    {
        return (object) ['id' => $id, 'section_key' => $replaces, 'position' => $position, 'title' => $title, 'body' => $body];
    }

    /** A product of category 7, with what a test gives it. */
    function product(array $sections = [], array $surfaces = [], string $description = 'The text.'): object
    {
        return (object) ['full_desc' => $description, 'categories' => [7 => 'Shoes'], 'sections' => $sections, 'fields' => [], 'surfaces' => $surfaces];
    }

    /** The keys of the collection, in order. */
    function keys_of(array $sections): array
    {
        return array_column($sections, 'key');
    }

    $params = new \Joomla\Registry\Registry(['product_sections' => [
        general_row('delivery', 10, 'Delivery', '<p>Two days.</p>'),
        general_row('warranty', 20, 'Warranty', '<p>Two years.</p>'),
        general_row('returns', 30, 'Returns', '<p>Thirty days.</p>'),
        general_row('sizes', 15, 'Sizes', '<p>Small to large.</p>', [9]),
    ]]);

    $collect = static fn (object $item): array => \Alfa\Component\Alfa\Site\Helper\PageSections::collect($item, $params);
    $byKey = static fn (array $sections): array => array_column($sections, null, 'key');

    // [PS1] The order.
    $plugin = ['layout' => 'plugin.box', 'layoutData' => ['key' => 'reviews', 'title' => 'Reviews'], 'layoutPluginName' => 'reviews'];
    $sections = $collect(product(surfaces: ['specifications-section' => [['layout' => 'spec']], 'sections' => [$plugin]]));
    is_same('[PS1] the description and the specifications first, the general sections by their number, the plugins\' last', keys_of($sections), ['description', 'specifications', 'delivery', 'warranty', 'returns', 'reviews']);
    is_same('[PS1] a general section the product\'s categories do not admit is not there', isset($byKey($sections)['sizes']), false);

    // [PS2] A product's section that replaces a general one.
    $sections = $collect(product([product_row(1, 'warranty', 0, '', '<p>Three years.</p>')]));
    is_same('[PS2] ★ a replacing section keeps the general section\'s place, not the row\'s number 0', keys_of($sections), ['description', 'delivery', 'warranty', 'returns']);
    is_same('[PS2] and its ordering is the general section\'s', $byKey($sections)['warranty']['ordering'], 20);
    is_same('[PS2] its body is the product\'s, its title the general one\'s when it gives none', [$byKey($sections)['warranty']['body'], $byKey($sections)['warranty']['title'], $byKey($sections)['warranty']['source']], ['<p>Three years.</p>', 'Warranty', 'product']);

    $sections = $collect(product([product_row(2, 'delivery', 99, 'Our delivery', '<p>Same day.</p>')]));
    is_same('[PS2] ★ a replacing section with a number of its own still keeps the general section\'s place', keys_of($sections), ['description', 'delivery', 'warranty', 'returns']);
    is_same('[PS2] with its own title', $byKey($sections)['delivery']['title'], 'Our delivery');

    $sections = $collect(product([product_row(3, 'returns', 5, '', '')]));
    is_same('[PS2] an empty body removes the general section for the product', keys_of($sections), ['description', 'delivery', 'warranty']);

    $sections = $collect(product([product_row(4, '', 25, 'Care', '<p>Hand wash.</p>'), product_row(5, '', 0, 'Story', '<p>Made here.</p>')]));
    is_same('[PS2] a product\'s section of its own is placed by its own number', keys_of($sections), ['description', 'own-5', 'delivery', 'warranty', 'own-4', 'returns']);

    $sections = $collect(product([product_row(6, 'sizes', 12, 'Sizes here', '<p>One size.</p>')]));
    is_same('[PS2] a row naming a general section the product\'s categories do not admit is a section of its own, by its number', [keys_of($sections), $byKey($sections)['sizes']['ordering'] ?? null], [['description', 'delivery', 'sizes', 'warranty', 'returns'], 12]);

    echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";

    exit($fail ? 1 : 0);
}

namespace Alfa\Component\Alfa\Site\Helper {
    /** Draws a mark for a slot that has contributions, nothing for one that has none. */
    final class Surface
    {
        public static function render(object $owner, \BackedEnum $slot, array $only = [], array $except = [], string $tag = 'div'): string
        {
            return self::has($owner, $slot) ? '<' . $tag . ' data-slot="' . $slot->value . '"></' . $tag . '>' : '';
        }

        public static function has(object $owner, \BackedEnum $slot, array $only = [], array $except = []): bool
        {
            return ($owner->surfaces[$slot->value] ?? []) !== [];
        }
    }

    /** Draws a mark naming the layout. */
    final class Layout
    {
        public static function render(string $layout, mixed $data = null): string
        {
            return '<div data-layout="' . $layout . '"></div>';
        }
    }

    final class ItemFieldsHelper
    {
        public static function find(object $item, int $id): ?object
        {
            return null;
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Helper {
    /** A {language: text} map in the request's language: here, its only text. */
    final class MultilingualHelper
    {
        public static function resolveLangMap(mixed $value): string
        {
            return \is_array($value) ? (string) reset($value) : (string) $value;
        }
    }
}

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
}
