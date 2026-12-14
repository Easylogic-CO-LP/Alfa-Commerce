<?php

/**
 * A LABEL NOT SHOWN AUTOMATICALLY IS DRAWN NOWHERE BY ITSELF AND STAYS IN THE PRODUCT'S DATA FOR AN OVERRIDE.
 *
 * A label's card position and product page position (list_slot, item_slot) offer Not shown automatically, as an item
 * field's placement does: the label is drawn on no slot of that place by itself, and a template override prints it where
 * it wants from the product's labels, which the storefront models fill from Labels::carried(): $this->item->labels on
 * the product page and on a card of the shop's listings, $item->labels on a card of the Alfa Catalog module. Each label
 * there has its name, colours and class, and Label::shownOn() says whether it is drawn by itself.
 *
 *   [LN1] ★ the product page: a ticked label Not shown automatically on the page is in the page's labels with its name,
 *         colours and class, and not drawn; the labels shown there are drawn, each once.
 *   [LN2] ★ a card: a ticked label Not shown automatically on cards, and an own label shown nowhere automatically, are
 *         in the card's labels and not drawn; the labels shown on cards are drawn.
 *   [LN3] ★ the storefront models fill the product's labels from Labels::carried() on the product page, in the list
 *         loop and on the single card a variant change draws; no model fills them from the drawn labels alone.
 *   [LN4] ★ the REST API states, as before, the labels the storefront shows in the context, and none Not shown
 *         automatically there.
 *   [LN5] ★ the words: Not shown automatically, the item fields' own name for it; the card and the page positions' help
 *         says where the label sits and that it is drawn nowhere by itself, in plain words, pointing to the label's
 *         note, the one the sections and the fields have, under the corner: its ID and the property an override reads,
 *         with the label's name, colours and class, its key and how it says where it is drawn, and no code for a text;
 *         no example, no text code and no other extension named; a discount's badge positions say Not shown
 *         automatically and that a template override prints the badge, the product's price it reads named in the
 *         form beside the fields, never in a help.
 *   [LN6] ★ a label's look is written once (decision 5 of 11 Dec: it stays in the Options for every product):
 *         label_look.xml holds its seven fields; label.xml and item_own_label.xml write none of them again, only the
 *         name's attributes of their own; the three forms as built hold the same seven fields first, in the file's
 *         order, each with the file's attributes and choices and the form's own laid over (the Options' New label
 *         loads the file as its subform's form, a shop's label through LabelModel, a product's own labels through
 *         ItemModel, LabelLook the one way); each form's own fields follow as before; a discount's badge keeps its own
 *         fields.
 *
 * Joomla is not booted and no database is read: the shop's labels, the product's ticks and the New label's look are
 * given to Labels' own memo of the request, a label's name in the shop's one language comes from a stand-in of
 * MultilingualHelper, the pricing engine's clock is one moment (a stand-in of ActiveDateCondition), and the slots are drawn by the component's own layouts (item.labels, item.label), included by a
 * stand-in of Layout as the slots' render includes them. Reads the component's files where the repository keeps them,
 * or where an installed site does.
 *
 *   php tests/listing/label-not-shown-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/label-not-shown-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper {
    // The shop's languages: one, English, and a name by language read in it.
    final class MultilingualHelper
    {
        public static function getDefaultLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function getCurrentLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function resolveLangMap($map, string $lang = ''): string
        {
            return \is_array($map) ? (string) ($map['en-GB'] ?? '') : (string) $map;
        }

        public static function resolveTextMap($map, string $lang = ''): string
        {
            return self::resolveLangMap($map, $lang);
        }
    }
}

namespace Alfa\Component\Alfa\Site\Helper {
    // The component's own layouts, included as Joomla's layout file would include them.
    final class Layout
    {
        /** @var \Closure(string): string Where a file named by its place in the repository is. */
        public static \Closure $path;

        public static function render(string $layout, array|object $data = [], string $pluginType = '', string $pluginName = ''): string
        {
            $file = (self::$path)('site/layouts/' . str_replace('.', '/', $layout) . '.php');

            return is_file($file) ? self::draw($file, (array) $data) : '';
        }

        public static function draw(string $file, array $displayData): string
        {
            ob_start();
            include $file;

            return (string) ob_get_clean();
        }
    }
}

namespace Alfa\Component\Alfa\Site\Service\Pricing {
    // The pricing engine's clock, which the drawing reads: one moment, the run's.
    final class ActiveDateCondition
    {
        public static function now(): string
        {
            return '2026-12-04 12:00:00';
        }
    }
}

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
            str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    \Alfa\Component\Alfa\Site\Helper\Layout::$path = \Closure::fromCallable($path);

    $read = static fn (string $file): string => is_file($path($file)) ? (string) file_get_contents($path($file)) : '';
    /** A form file of the component, read as XML; an empty form when it cannot be. */
    $xmlOf = static fn (string $file): \SimpleXMLElement => simplexml_load_string($read($file)) ?: new \SimpleXMLElement('<form/>');

    if ($read('site/src/Service/Catalog/Labels.php') === '' || $read('administrator/languages/en-GB/com_alfa.ini') === '') {
        fwrite(STDERR, "The component's files are neither where the repository nor where an installed site keeps them.\n");
        exit(2);
    }

    use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
    use Alfa\Component\Alfa\Administrator\Field\LabelslotField;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\LabelLook;
    use Alfa\Component\Alfa\Site\Helper\Layout;
    use Alfa\Component\Alfa\Site\Service\Catalog\Label;
    use Alfa\Component\Alfa\Site\Service\Catalog\Labels;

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
    // What a check reads, or why it could not be read: a build without the feature fails the check, it does not stop
    // the run.
    $try = static function (callable $read): mixed {
        try {
            return $read();
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        }
    };

    // The request's memo of the shop's labels, the product's ticks and the New label, as Labels reads them once.
    // Gift wrap: on cards in the image, Not shown automatically on the product page. Outlet: on the page beside the
    // title, Not shown automatically on cards. The New label: on both. Product 41 ticks both labels as the labels have
    // them, always shows the New label, and has its own label Only here, shown nowhere automatically.
    $memo = static function (string $name, mixed $value): void {
        (new \ReflectionProperty(Labels::class, $name))->setValue(null, $value);
    };
    $memo('predefined', [
        7 => Label::fromSettings(key: '7', kind: Label::KIND_PREDEFINED, settings: ['name' => 'Gift wrap', 'bg' => '#fde68a', 'color' => '#111111', 'class' => 'gift', 'list_slot' => 'image', 'item_slot' => '', 'corner' => 'top-left']),
        8 => Label::fromSettings(key: '8', kind: Label::KIND_PREDEFINED, settings: ['name' => 'Outlet', 'bg' => '#1d4ed8', 'color' => '#ffffff', 'class' => 'outlet', 'list_slot' => '', 'item_slot' => 'title', 'corner' => 'top-right']),
    ]);
    $memo('new', Label::fromSettings(key: Labels::KEY_NEW, kind: Label::KIND_NEW, settings: ['name' => 'New', 'list_slot' => 'image', 'item_slot' => 'title', 'corner' => 'bottom-left']));
    $memo('rows', [41 => [7 => ['corner' => null, 'list_slot' => null, 'item_slot' => null], 8 => ['corner' => null, 'list_slot' => null, 'item_slot' => null]]]);

    $now = '2026-12-04 12:00:00';
    /** The product as a storefront model hands it over: its columns, no price, an empty surface map. */
    $product = static fn (): object => (object) [
        'id' => 41, 'created' => '2026-01-01 00:00:00', 'publish_up' => null, 'new_label' => '1',
        'label_settings' => json_encode(['own' => [['name' => ['en-GB' => 'Only here'], 'bg' => '#333333', 'color' => '#ffffff', 'class' => 'here', 'list_slot' => '', 'item_slot' => '', 'corner' => 'bottom-right', 'publish_up' => '', 'publish_down' => '']]]),
        'price' => null,
        'surfaces' => new SurfaceMap([]),
    ];
    /** A label as an override reads it: its key, name, colours, class, and whether it is drawn by itself there. */
    $seen = static fn (Label $label, bool $isListing): array => [$label->key, $label->name, $label->bg, $label->color, $label->class, $label->shownOn($isListing)];
    /** The labels the product carries, as the storefront models put them on the item. */
    $carried = static fn (object $item): mixed => Labels::carried(item: $item, now: $now);
    /** The labels drawn on the item's slots, by key, as the templates print the slots. */
    $drawn = static function (object $item, bool $isListing): array {
        Labels::contribute(item: $item, isListing: $isListing);
        $html = '';

        foreach ($item->surfaces as $descriptors) {
            foreach ($descriptors as $descriptor) {
                $html .= Layout::render((string) $descriptor['layout'], (array) $descriptor['layoutData']);
            }
        }

        preg_match_all('/data-label="([^"]+)"/', $html, $keys);
        sort($keys[1]);

        return $keys[1];
    };

    echo "A label not shown automatically is drawn nowhere by itself and stays in the product's data\n" . str_repeat('=', 70) . "\n";

    // ── LN1 ─────────────────────────────────────────────────────────────────
    echo "LN1 the product page\n";
    $check('[LN1] ★ the page\'s labels hold every label the product carries: the New label, Gift wrap, Outlet, its own Only here', $try(static fn (): array => array_map(
        static fn (Label $label): string => $label->key,
        $carried($product()),
    )), ['new', '7', '8', 'custom-1']);
    $check('[LN1] ★ Gift wrap, Not shown automatically on the page, is there with its name, colours and class, and says it is not drawn by itself', $try(static function () use ($carried, $product, $seen): mixed {
        foreach ($carried($product()) as $label) {
            if ($label->key === '7') {
                return $seen($label, false);
            }
        }

        return null;
    }), ['7', 'Gift wrap', '#fde68a', '#111111', 'gift', false]);
    $check('[LN1] ★ the page draws the New label and Outlet, each once, and neither Gift wrap nor Only here', $try(static fn (): array => $drawn($product(), false)), ['8', 'new']);

    // ── LN2 ─────────────────────────────────────────────────────────────────
    echo "LN2 a card\n";
    $check('[LN2] ★ Outlet, Not shown automatically on cards, and Only here are in the card\'s labels, each saying it is not drawn by itself there', $try(static function () use ($carried, $product, $seen): array {
        $found = [];

        foreach ($carried($product()) as $label) {
            if (\in_array($label->key, ['8', 'custom-1'], true)) {
                $found[] = $seen($label, true);
            }
        }

        return $found;
    }), [['8', 'Outlet', '#1d4ed8', '#ffffff', 'outlet', false], ['custom-1', 'Only here', '#333333', '#ffffff', 'here', false]]);
    $check('[LN2] ★ the card draws the New label and Gift wrap, and neither Outlet nor Only here', $try(static fn (): array => $drawn($product(), true)), ['7', 'new']);
    $check('[LN2] the labels a context shows are the carried ones drawn by themselves there', $try(static fn (): array => [
        array_map(static fn (Label $label): string => $label->key, Labels::of(item: $product(), isListing: false, now: $now)),
        array_map(static fn (Label $label): string => $label->key, Labels::of(item: $product(), isListing: true, now: $now)),
    ]), [['new', '8'], ['new', '7']]);

    // ── LN3 ─────────────────────────────────────────────────────────────────
    echo "LN3 the storefront models\n";
    $fills = static function (string $file): array {
        preg_match_all('/->labels = Labels::(\w+)\(/', (string) file_get_contents($file), $calls);

        return $calls[1];
    };
    $check('[LN3] ★ the product page, the list loop and the single card fill the product\'s labels from Labels::carried(), never from the drawn ones', [
        $fills($path('site/src/Model/ItemModel.php')),
        $fills($path('site/src/Model/ItemsModel.php')),
    ], [['carried'], ['carried', 'carried']]);

    // ── LN4 ─────────────────────────────────────────────────────────────────
    echo "LN4 the REST API\n";
    $check('[LN4] ★ the product\'s resource states the labels the page shows, a list\'s item those a card shows', $try(static fn (): array => [
        array_column(Labels::forWire(labels: $carried($product()), isListing: false), 'key'),
        array_column(Labels::forWire(labels: $carried($product()), isListing: true), 'key'),
    ]), [['new', '8'], ['new', '7']]);
    $check('[LN4] ★ each payload states its context', [
        str_contains($read('api/src/Model/CatalogitemModel.php'), 'sanitiseCatalogItem(item: $item, isListing: false)'),
        str_contains($read('api/src/Model/CatalogitemsModel.php'), 'sanitiseCatalogItem(item: $item, isListing: true)'),
    ], [true, true]);

    // ── LN5 ─────────────────────────────────────────────────────────────────
    echo "LN5 the words\n";
    $words = (array) parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW);
    $check('[LN5] ★ the choice is Not shown automatically, the item fields\' own name for it', [$words['COM_ALFA_LABEL_SLOT_NONE'] ?? null, $words['COM_ALFA_ITEMFIELD_PLACEMENT_MANUAL'] ?? null], ['Not shown automatically', 'Not shown automatically']);
    // The choice stands last in a position's list, after the real places, as a section's placement list ends with it
    // (the owner's ruling of 14 Dec).
    $slotList = (string) preg_replace('/\s+/', ' ', (string) ((new ReflectionMethod(LabelslotField::class, 'getOptions'))->getDocComment() . $read('administrator/src/Field/LabelslotField.php')));
    $places = strpos($slotList, 'foreach (LabelSlots::of(');
    $none = strpos($slotList, "HTMLHelper::_('select.option', '', Text::_(\$none));");
    $check('[LN5] ★ in the card and the page positions\' lists, Not shown automatically comes last, once, after the real places', [
        $places !== false && $none !== false && $none > $places,
        substr_count($slotList, "HTMLHelper::_('select.option', '', Text::_(\$none));"),
    ], [true, 1]);
    // What a position's help must hold: where the label sits, the choice, that it is drawn nowhere by itself, the
    // property an override reads with the label's name, colours and class, and how a label says it is drawn.
    $holds = static function (string $key, array $parts) use ($words): array {
        $text = (string) ($words[$key] ?? '');

        return array_values(array_filter($parts, static fn (string $part): bool => !str_contains($text, $part)));
    };
    $check('[LN5] ★ the card position\'s help, in plain words: where it sits, drawn nowhere by itself, a template override of the card prints it, as the note below says', [
        $holds('COM_ALFA_FORM_DESC_LABEL_LIST_SLOT', [
            'Where the label sits on a product\'s card', 'Not shown automatically: the label is drawn nowhere by itself',
            'only where a template override of the card prints it, as the note below says.',
        ]),
        str_contains((string) ($words['COM_ALFA_FORM_DESC_LABEL_LIST_SLOT'] ?? ''), '$'),
    ], [[], false]);
    $check('[LN5] ★ the page position\'s help, in plain words: where it sits, drawn nowhere by itself, a template override of the page prints it, as the note below says', [
        $holds('COM_ALFA_FORM_DESC_LABEL_ITEM_SLOT', [
            'Where the label sits on the product page', 'Not shown automatically: the label is drawn nowhere by itself',
            'only where a template override of the page prints it, as the note below says.',
        ]),
        str_contains((string) ($words['COM_ALFA_FORM_DESC_LABEL_ITEM_SLOT'] ?? ''), '$'),
    ], [[], false]);
    // The label's note (RecordnoteField), the one the sections and the fields have: its ID and a template override's
    // way to it, the card's and the page's labels with their name, colours and class, which of them it is and how it
    // says where it is drawn; a label has no code for a text, so no such line.
    $note = $read('administrator/src/Field/RecordnoteField.php');
    $check('[LN5] ★ the label\'s note: its ID, then the override\'s way to it, $this->item->labels and a module\'s $item->labels, its name, colours (bg, color) and class, its key, shownOn(true) and shownOn(false); no code for a text', [
        $holds('COM_ALFA_RECORD_NOTE_OVERRIDE_LABEL', ['In a template override of a card or of the product page', 'each with its name, colours (bg, color) and class', 'the one whose key is %3$s', '%4$s says whether a card shows it by itself, %5$s the product page']),
        str_contains($note, "'COM_ALFA_RECORD_NOTE_OVERRIDE_LABEL',\n                \$copyable('\$this->item->labels'),\n                \$copyable('\$item->labels'),\n                \$copyable((string) \$id),\n                \$copyable('\$label->shownOn(true)'),\n                \$copyable('\$label->shownOn(false)'),"),
        preg_match('/\$kind === \'label\'|COM_ALFA_RECORD_NOTE_TEXT_LABEL/', $note),
        (string) ($xmlOf('administrator/forms/label.xml')->xpath('//field[@name="record_note"]')[0]['kind'] ?? ''),
        str_contains($read('administrator/tmpl/label/edit.php'), "renderField('corner'); ?>\n                <?php echo \$this->form->renderField('record_note'); ?>"),
    ], [[], true, 0, 'label', true]);
    // The property an override finds the badge through is the form's, beside the fields, never the help's.
    $check('[LN5] ★ a discount\'s badge positions say Not shown automatically and that a template override prints the badge; the property it reads is in the form, with no code in the help', [
        $holds('COM_ALFA_FORM_DESC_DISCOUNT_TAG_LIST_SLOT', ['Not shown automatically: no badge is drawn by itself', 'only where a template override of the card prints it.']),
        $holds('COM_ALFA_FORM_DESC_DISCOUNT_TAG_ITEM_SLOT', ['Not shown automatically: no badge is drawn by itself', 'only where a template override of the page prints it.']),
        str_contains((string) ($words['COM_ALFA_FORM_DESC_DISCOUNT_TAG_LIST_SLOT'] ?? '') . ($words['COM_ALFA_FORM_DESC_DISCOUNT_TAG_ITEM_SLOT'] ?? ''), '$'),
        str_contains($read('administrator/forms/discount.xml'), '($this->item->price->getDiscounts()->getApplied()) for an override'),
    ], [[], [], false, true]);
    $helps = array_map(static fn (string $key): string => (string) ($words[$key] ?? ''), [
        'COM_ALFA_FORM_DESC_LABEL_LIST_SLOT', 'COM_ALFA_FORM_DESC_LABEL_ITEM_SLOT', 'COM_ALFA_FORM_DESC_DISCOUNT_TAG_LIST_SLOT', 'COM_ALFA_FORM_DESC_DISCOUNT_TAG_ITEM_SLOT',
    ]);
    $check('[LN5] ★ no example, no text code, no other extension named, no long dash', array_values(array_filter($helps, static fn (string $text): bool => preg_match('/for example|e\.g\.|foreach|\{a[a-z]+|\bpro\b|premium|enterprise|\x{2014}|--/iu', $text) === 1)), []);

    // ── LN6 ─────────────────────────────────────────────────────────────────
    echo "LN6 a label's look, written once\n";
    /**
     * A form's fields as written, in order: each one's attributes (sorted) and its choices.
     *
     * @return list<array{name: string, attributes: array<string, string>, options: list<array{0: string, 1: string}>}>
     */
    $fieldsOf = static function (string $xml): array {
        $out = [];

        foreach ((simplexml_load_string($xml) ?: new \SimpleXMLElement('<form/>'))->xpath('//field') ?: [] as $field) {
            $attributes = [];

            foreach ($field->attributes() ?? [] as $key => $value) {
                $attributes[(string) $key] = (string) $value;
            }

            ksort($attributes);
            $options = [];

            foreach ($field->option as $option) {
                $options[] = [(string) $option['value'], (string) $option];
            }

            $out[] = ['name' => (string) $field['name'], 'attributes' => $attributes, 'options' => $options];
        }

        return $out;
    };
    $look = $fieldsOf($read('administrator/forms/label_look.xml'));
    $seven = array_column($look, 'name');
    $check('[LN6] ★ label_look.xml holds the seven fields of a label\'s look', $seven, ['name', 'bg', 'color', 'class', 'list_slot', 'item_slot', 'corner']);
    // What each form writes of the look itself: the name alone, with no type, label or description of its own.
    $written = [];

    foreach (['label.xml', 'item_own_label.xml'] as $file) {
        $own = array_values(array_filter($fieldsOf($read('administrator/forms/' . $file)), static fn (array $field): bool => \in_array($field['name'], $seven, true)));
        $written[$file] = array_combine(array_column($own, 'name'), array_map(static fn (array $field): array => array_keys($field['attributes']), $own));
    }

    $check('[LN6] ★ label.xml and item_own_label.xml write none of the seven again: only the name, with attributes of their own', $written, [
        'label.xml' => ['name' => ['filter', 'hint', 'multilingual_pk', 'multilingual_table', 'name', 'required', 'translateLabel']],
        'item_own_label.xml' => ['name' => ['content_text', 'name']],
    ]);
    // The three forms as built: the Options' subform is the file; the other two through LabelLook, the look's fields
    // first with the form's own attributes laid over, then the form's own fields.
    $config = $xmlOf('administrator/config.xml');
    $built = [];
    $laid = [];

    foreach (['label.xml', 'item_own_label.xml'] as $file) {
        try {
            $built[$file] = $fieldsOf(LabelLook::form(file: $path('administrator/forms/' . $file)));
        } catch (\Throwable $e) {
            $built[$file] = [];
            echo '    ' . $file . ': ' . $e->getMessage() . "\n";
        }

        $stubs = array_column(array_filter($fieldsOf($read('administrator/forms/' . $file)), static fn (array $field): bool => \in_array($field['name'], $seven, true)), 'attributes', 'name');
        $laid[$file] = array_map(static function (array $field) use ($stubs): array {
            $attributes = ($stubs[$field['name']] ?? []) + $field['attributes'];
            ksort($attributes);

            return ['name' => $field['name'], 'attributes' => $attributes, 'options' => $field['options']];
        }, $look);
    }

    $check('[LN6] ★ the three forms hold the same seven fields first, in the file\'s order, each with the file\'s attributes and choices and the form\'s own laid over', [
        'options' => (string) ($config->xpath('//field[@name="new_label"]')[0]['formsource'] ?? ''),
        'label.xml' => \array_slice($built['label.xml'], 0, 7) === $laid['label.xml'],
        'item_own_label.xml' => \array_slice($built['item_own_label.xml'], 0, 7) === $laid['item_own_label.xml'],
    ], ['options' => 'administrator/components/com_alfa/forms/label_look.xml', 'label.xml' => true, 'item_own_label.xml' => true]);
    $check('[LN6] ★ each form\'s own fields follow as before: a label\'s id, note, its categories (the page sections\' three), filter switch and publishing; an own label\'s period', [
        array_column(\array_slice($built['label.xml'], 7), 'name'),
        array_column(\array_slice($built['item_own_label.xml'], 7), 'name'),
    ], [
        ['id', 'record_note', 'categories', 'with_subcategories', 'excluded_categories', 'filterable', 'state', 'publish_up', 'publish_down', 'created_by', 'modified_by', 'modified', 'checked_out', 'checked_out_time'],
        ['publish_up', 'publish_down'],
    ]);
    $check('[LN6] ★ the models build them so, LabelLook the one way; a discount\'s badge keeps its own fields', [
        str_contains($read('administrator/src/Model/LabelModel.php'), "LabelLook::form(file: JPATH_ADMINISTRATOR . '/components/com_alfa/forms/label.xml')"),
        (bool) preg_match('/function preprocessForm\(Form \$form, \$data, \$group = \'content\'\)\s*\{\s*LabelLook::rows\(form: \$form, field: \'own_labels\'\);\s*parent::preprocessForm/', $read('administrator/src/Model/ItemModel.php')),
        (string) ($xmlOf('administrator/forms/item.xml')->xpath('//field[@name="own_labels"]')[0]['formsource'] ?? ''),
        array_values(array_intersect(array_column($fieldsOf($read('administrator/forms/discount.xml')), 'name'), ['tag_list_slot', 'tag_item_slot', 'tag_bg', 'tag_color', 'tag_class', 'tag_corner'])),
        str_contains($read('administrator/src/Model/DiscountModel.php'), 'LabelLook'),
    ], [true, true, 'administrator/components/com_alfa/forms/item_own_label.xml', ['tag_list_slot', 'tag_item_slot', 'tag_bg', 'tag_color', 'tag_class', 'tag_corner'], false]);

    echo "\nlabel not shown: {$pass} passed, {$fail} failed\n";
    exit($fail > 0 ? 1 : 0);
}
