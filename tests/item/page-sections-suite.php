<?php

/**
 * THE PRODUCT PAGE'S SECTIONS: WHICH, IN WHAT ORDER, AND WHAT A PRODUCT'S OWN SECTION DOES TO A PAGE SECTION.
 *
 * PageSections::collect() builds the sections under a product's gallery and buy box: the description, the
 * specifications, the page sections that apply to the product (the records of the Page sections screen, in the list's
 * order), the product's own sections and the plugins' sections. This suite proves how it orders them, what a product's
 * section that replaces a page section does to it, what each type of page section shows, and when a page section holds
 * the payment or the shipment methods block instead of the buy form. PageSections, ContentPrepare, PageSectionRecords,
 * PageSectionType and ItemSections are the component's own, and the product view is read as text; Joomla is not booted
 * and nothing is read from a database: the few CMS classes they call are stand-ins declared here (Text answers the
 * key, Surface and Layout draw a mark per slot and layout, HTMLHelper's content.prepare records each text and plays two
 * content plugins), and Joomla's String package comes from the docroot's vendor folder.
 *
 *   [PS1] the order: the description, the specifications, then the page sections in the list's order (the order the
 *         operator dragged), then the product's sections of their own in the order of its rows, the plugins' sections
 *         last; no number decides it.
 *   [PS2] a product's section that replaces a page section keeps that section's place in the order; its body is the
 *         product's and its title the page section's when it gives none; an empty body, or one not translated into
 *         the page's language, shows the page section's own body and never hides it; only the row's switch Hide this
 *         section on this product hides it; a row that replaces a page section the product does not show adds
 *         nothing.
 *   [PS3] the texts the shop wrote run the content plugins: the description (its line breaks drawn first) and the
 *         bodies of the text sections and of the product's own, in the context com_alfa.item; what the plugins write
 *         is what the page shows, and a text they empty leaves no section; a page section a product's replaces is
 *         never prepared, nor what a block or a plugin draws; a text is prepared once in a request.
 *   [PS4] a Payment methods section that applies to the product draws that block in its place, framed, and the buy
 *         form draws none (holds()); replaced by a product's section with an empty body it still draws the block,
 *         under the product's title when it gives one; replaced by a body of the product's own, hidden by the
 *         product, or not applying, the block stays in the buy form; the Shipment methods block is judged on its own. A Field section shows the values the product carries
 *         for its informational field, titled with the field's name when it has no title of its own, and is not there
 *         for a product that carries none or for a field that is not informational.
 *   [PS5] the keys: a key is lower-case letters, digits and hyphens, at most 64 characters; the page's own keys
 *         (description, specifications, own-<id>) are reserved for it.
 *   [PS6] the short description under the title runs the content plugins too, through the same helper, in the product
 *         view once the page's meta description was taken from the text as written.
 *   [PS7] a section's placement: the placements are the sections under the product (the default) and the six places of
 *         an informational field, each a product page slot; a section placed elsewhere is not among the sections under
 *         the product but a block of its title and its content in its place's slot, after what the slot held, in the
 *         list's order among those placed there; a product's section that replaces it is drawn there in its stead, its
 *         switch hides it there too, and a product's section of its own stays under the product; a methods section
 *         placed under the price draws the methods' block there and the buy form draws none; the product view adds the
 *         blocks once the methods are collected.
 *   [PS8] a section's dates and access level: a product shows a section within its publishing dates (its start and its
 *         end included) and to a visitor whose access levels include its level; the sections read once for a request
 *         are the same for every visitor and moment, so a moment after a section's end leaves it out and one after its
 *         start shows it from the same read, and a visitor without the level is never shown it from that read; the
 *         next moment a section the visitor can be shown begins or ends is named, and nothing when none does.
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
        'SurfaceMap' => ['administrator/src/Event/ItemFields/SurfaceMap.php', 'administrator/components/com_alfa/src/Event/ItemFields/SurfaceMap.php'],
        'PageSectionPlacement' => ['administrator/src/Service/Catalog/PageSectionPlacement.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionPlacement.php'],
        'PageSectionType' => ['administrator/src/Service/Catalog/PageSectionType.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionType.php'],
        'PageSectionRecords' => ['administrator/src/Service/Catalog/PageSectionRecords.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionRecords.php'],
        'ItemSections' => ['administrator/src/Service/Catalog/ItemSections.php', 'administrator/components/com_alfa/src/Service/Catalog/ItemSections.php'],
        'ContentPrepare' => ['site/src/Helper/ContentPrepare.php', 'components/com_alfa/src/Helper/ContentPrepare.php'],
        'PageSections' => ['site/src/Helper/PageSections.php', 'components/com_alfa/src/Helper/PageSections.php'],
        'HtmlView' => ['site/src/View/Item/HtmlView.php', 'components/com_alfa/src/View/Item/HtmlView.php'],
    ];

    // The product view is read as text (it is not run here): every other file is loaded.
    $view = '';

    foreach ($sources as $name => [$inRepository, $onSite]) {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        if (!is_file($file)) {
            fwrite(STDERR, "The component's {$name} was not found: the suite reads the repository or an installed site.\n");
            exit(2);
        }

        if ($name === 'HtmlView') {
            $view = (string) file_get_contents($file);

            continue;
        }

        require_once $file;
    }

    use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
    use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
    use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
    use Alfa\Component\Alfa\Site\Helper\PageSections;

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

    /** A page section as PageSectionRecords reads it and forItem() hands it to the item, in the list's order. */
    function page_section(
        int $id,
        string $key,
        string $title,
        string $body,
        string $type = 'text',
        int $fieldId = 0,
        string $placement = 'sections',
        int $access = 1,
        ?string $up = null,
        ?string $down = null,
        array $categories = [],
    ): array {
        return [
            'id' => $id, 'key' => $key, 'type' => $type, 'field_id' => $fieldId, 'placement' => $placement, 'access' => $access,
            'publish_up' => $up, 'publish_down' => $down, 'title' => $title, 'body' => $body, 'categories' => $categories,
        ];
    }

    /** A product's own section as the item model hands it on, in the order of its rows. */
    function product_row(int $id, int $replaces, string $title, string $body, bool $hidden = false): object
    {
        return (object) ['id' => $id, 'page_section_id' => $replaces, 'hidden' => $hidden ? 1 : 0, 'title' => $title, 'body' => $body];
    }

    /** A product with what a test gives it. */
    function product(array $pageSections = [], array $sections = [], array $surfaces = [], string $description = 'The text.', array $fields = []): object
    {
        return (object) ['full_desc' => $description, 'pageSections' => $pageSections, 'sections' => $sections, 'fields' => $fields, 'surfaces' => $surfaces];
    }

    /** The keys of the collection, in order. */
    function keys_of(array $sections): array
    {
        return array_column($sections, 'key');
    }

    /** One of the product's fields as the page reads it. */
    function field(int $id, string $name, string $label, bool $informational, array $values): object
    {
        return (object) [
            'id' => $id,
            'field_name' => $name,
            'label' => $label,
            'display_name' => $label,
            'informational' => $informational ? 1 : 0,
            'value' => array_map(static fn (string $value): object => (object) ['display_name' => $value], $values),
        ];
    }

    $general = [
        page_section(11, 'delivery', 'Delivery', '<p>Two days.</p>'),
        page_section(12, 'warranty', 'Warranty', '<p>Two years.</p>'),
        page_section(13, 'returns', 'Returns', '<p>Thirty days.</p>'),
    ];
    $byKey = static fn (array $sections): array => array_column($sections, null, 'key');

    // [PS1] The order.
    $plugin = ['layout' => 'plugin.box', 'layoutData' => ['key' => 'reviews', 'title' => 'Reviews'], 'layoutPluginName' => 'reviews'];
    $sections = PageSections::collect(product($general, [], ['specifications-section' => [['layout' => 'spec']], 'sections' => [$plugin]]));
    is_same('[PS1] ★ the description and the specifications first, the page sections in the list\'s order, the plugins\' last', keys_of($sections), ['description', 'specifications', 'delivery', 'warranty', 'returns', 'reviews']);

    $dragged = [$general[2], $general[0], $general[1]];
    $sections = PageSections::collect(product($dragged));
    is_same('[PS1] ★ drag order is page order: the list dragged to Returns, Delivery, Warranty shows them so', keys_of($sections), ['description', 'returns', 'delivery', 'warranty']);

    $sections = PageSections::collect(product($general, [product_row(5, 0, 'Story', '<p>Made here.</p>'), product_row(4, 0, 'Care', '<p>Hand wash.</p>')]));
    is_same('[PS1] ★ the product\'s sections of their own follow the page sections, in the order of its rows', keys_of($sections), ['description', 'delivery', 'warranty', 'returns', 'own-5', 'own-4']);

    // [PS2] A product's section that replaces a page section.
    $sections = PageSections::collect(product($general, [product_row(1, 12, '', '<p>Three years.</p>')]));
    is_same('[PS2] ★ a replacing section keeps the page section\'s place in the order', keys_of($sections), ['description', 'delivery', 'warranty', 'returns']);
    is_same('[PS2] its body is the product\'s, its title the page section\'s when it gives none', [$byKey($sections)['warranty']['body'], $byKey($sections)['warranty']['title'], $byKey($sections)['warranty']['source']], ['<p>Three years.</p>', 'Warranty', 'product']);

    $sections = PageSections::collect(product($general, [product_row(6, 0, 'Story', '<p>Made here.</p>'), product_row(2, 11, 'Our delivery', '<p>Same day.</p>')]));
    is_same('[PS2] ★ a replacing row after a row of its own still stands in the page section\'s place, with its own title', [keys_of($sections), $byKey($sections)['delivery']['title']], [['description', 'delivery', 'warranty', 'returns', 'own-6'], 'Our delivery']);

    $sections = PageSections::collect(product($general, [product_row(3, 13, '', '')]));
    is_same('[PS2] ★ an empty body shows the page section\'s own body and title: it never hides the section', [keys_of($sections), $byKey($sections)['returns']['body'], $byKey($sections)['returns']['title']], [['description', 'delivery', 'warranty', 'returns'], '<p>Thirty days.</p>', 'Returns']);

    // A body not translated into the page's language, with the missing translations left empty, reads empty.
    $sections = PageSections::collect(product($general, [product_row(3, 13, 'Our returns', '<p>  </p><p>&nbsp;</p>')]));
    is_same('[PS2] ★ an untranslated (empty) body keeps the page section on that language\'s page, under the product\'s title', [keys_of($sections), $byKey($sections)['returns']['body'], $byKey($sections)['returns']['title']], [['description', 'delivery', 'warranty', 'returns'], '<p>Thirty days.</p>', 'Our returns']);

    $sections = PageSections::collect(product($general, [product_row(3, 13, '', '', hidden: true)]));
    is_same('[PS2] ★ the switch Hide this section on this product hides it', keys_of($sections), ['description', 'delivery', 'warranty']);

    $sections = PageSections::collect(product($general, [product_row(3, 13, 'Ours', '<p>Our own text.</p>', hidden: true)]));
    is_same('[PS2] the switch hides it whatever the row\'s texts say', keys_of($sections), ['description', 'delivery', 'warranty']);

    $sections = PageSections::collect(product($general, [product_row(7, 99, 'Sizes here', '<p>One size.</p>')]));
    is_same('[PS2] a row that replaces a page section the product does not show adds nothing', keys_of($sections), ['description', 'delivery', 'warranty', 'returns']);

    // [PS3] The content plugins.
    $prepared = static fn (): array => array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 1);

    // A request of its own: what the earlier arms prepared is forgotten.
    (new \ReflectionProperty(ContentPrepare::class, 'prepared'))->setValue(null, []);
    \Joomla\CMS\HTML\HTMLHelper::$calls = [];
    $sections = PageSections::collect(product(
        $general,
        [product_row(7, 13, '', '<p>Write to {emailcloak shop@example.com}.</p>'), product_row(8, 0, 'Video', '<p>{loadmoduleid 5}</p>')],
        ['sections' => [$plugin]],
        "First line\nSecond line {loadmoduleid 5}",
    ));
    is_same('[PS3] ★ the description and the shown sections\' bodies run the content plugins, each once, in the context com_alfa.item', [
        array_unique(array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 0)),
        array_unique(array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 2)),
        $prepared(),
    ], [
        ['content.prepare'],
        ['com_alfa.item'],
        ["First line<br />\nSecond line {loadmoduleid 5}", '<p>Two days.</p>', '<p>Two years.</p>', '<p>Write to {emailcloak shop@example.com}.</p>', '<p>{loadmoduleid 5}</p>'],
    ]);
    is_same('[PS3] the description\'s line breaks are drawn before a plugin puts its markup in', $byKey($sections)['description']['body'], "First line<br />\nSecond line <div class=\"module-5\">\n</div>");
    is_same('[PS3] what the plugins write is what a section shows', [$byKey($sections)['returns']['body'], $byKey($sections)['own-8']['body']], ['<p>Write to <a class="cloaked">shop@example.com</a>.</p>', '<p><div class="module-5">' . "\n" . '</div></p>']);
    is_same('[PS3] the page section a product\'s section replaces is never prepared', \in_array('<p>Thirty days.</p>', $prepared(), true), false);
    is_same('[PS3] what a plugin draws in a section is not prepared', array_filter($prepared(), static fn (string $text): bool => str_contains($text, 'data-layout')), []);

    $calls = \count(\Joomla\CMS\HTML\HTMLHelper::$calls);
    $again = PageSections::collect(product(
        $general,
        [product_row(7, 13, '', '<p>Write to {emailcloak shop@example.com}.</p>'), product_row(8, 0, 'Video', '<p>{loadmoduleid 5}</p>')],
        ['sections' => [$plugin]],
        "First line\nSecond line {loadmoduleid 5}",
    ));
    is_same('[PS3] ★ collected again in the same request, no text is prepared again, and the sections are the same', [\count(\Joomla\CMS\HTML\HTMLHelper::$calls) - $calls, $again], [0, $sections]);

    $sections = PageSections::collect(product($general, [product_row(9, 11, '', '<p>{nothing}</p>'), product_row(10, 0, 'Empty', '{nothing}')]));
    is_same('[PS3] a text the plugins empty leaves no section', [isset($byKey($sections)['own-10']), $byKey($sections)['delivery']['body'] ?? null], [false, '<p></p>']);

    // [PS4] The typed sections.
    $payment = page_section(21, 'payment-methods', '', '', PageSectionType::PaymentMethods->value);
    $shipping = page_section(22, 'shipping', 'How we ship', '', PageSectionType::ShipmentMethods->value);
    $methods = ['payment-methods' => [['layout' => 'methods.item']], 'shipment-methods' => [['layout' => 'methods.item']]];

    $item = product([$general[0], $payment], [], $methods);
    $sections = PageSections::collect($item);
    is_same('[PS4] ★ a Payment methods section draws the block in its place, framed as in the buy form, without the frame\'s own heading', [keys_of($sections), $byKey($sections)['payment-methods']['body']], [['description', 'delivery', 'payment-methods'], '<div data-layout="item.methods" data-kind="payment" data-heading="0"></div>']);
    is_same('[PS4] with no title of its own it is headed as the block is', $byKey($sections)['payment-methods']['title'], 'COM_ALFA_ITEM_PAYMENT_METHODS');
    is_same('[PS4] ★ and the buy form draws no payment block, while the shipment block stays there', [PageSections::holds($item, PageSectionType::PaymentMethods), PageSections::holds($item, PageSectionType::ShipmentMethods)], [true, false]);

    $item = product([$payment, $shipping], [product_row(30, 21, '', '<p>Pay as you like.</p>')], $methods);
    is_same('[PS4] ★ a product\'s section that replaces the Payment methods section with a body of its own gives the block back to the buy form', [PageSections::holds($item, PageSectionType::PaymentMethods), PageSections::holds($item, PageSectionType::ShipmentMethods)], [false, true]);
    is_same('[PS4] the Shipment methods section keeps its own title', $byKey(PageSections::collect($item))['shipping']['title'], 'How we ship');

    $item = product([$payment], [product_row(31, 21, 'Ways to pay', '')], $methods);
    is_same('[PS4] ★ replaced with an empty body, the Payment methods section still draws the block, under the product\'s title, and the buy form draws none', [
        PageSections::holds($item, PageSectionType::PaymentMethods),
        $byKey(PageSections::collect($item))['payment-methods']['title'] ?? null,
        $byKey(PageSections::collect($item))['payment-methods']['body'] ?? null,
    ], [true, 'Ways to pay', '<div data-layout="item.methods" data-kind="payment" data-heading="0"></div>']);

    $item = product([$payment], [product_row(32, 21, '', '', hidden: true)], $methods);
    is_same('[PS4] hidden by the product, the Payment methods section is not there and the block stays in the buy form', [PageSections::holds($item, PageSectionType::PaymentMethods), isset($byKey(PageSections::collect($item))['payment-methods'])], [false, false]);

    is_same('[PS4] with no such section applying to the product, both blocks stay in the buy form', [PageSections::holds(product($general, [], $methods), PageSectionType::PaymentMethods), PageSections::holds(product($general, [], $methods), PageSectionType::ShipmentMethods)], [false, false]);
    is_same('[PS4] a methods section on a product that shows no method of its kind is not there', keys_of(PageSections::collect(product([$payment]))), ['description']);

    $material = page_section(31, 'material', '', '', PageSectionType::Field->value, 41);
    $fields = ['material' => field(41, 'material', 'Material', true, ['Wool', 'Silk']), 'size' => field(42, 'size', 'Size', false, ['M'])];
    $sections = PageSections::collect(product([$material], [], [], 'The text.', $fields));
    is_same('[PS4] ★ a Field section shows the values the product carries for its informational field, titled with the field\'s name', [$byKey($sections)['material']['title'] ?? null, $byKey($sections)['material']['body'] ?? null], ['Material', '<div data-layout="item.section_field" data-values="Wool, Silk"></div>']);
    is_same('[PS4] a product that carries no value for the field shows no such section', isset($byKey(PageSections::collect(product([$material], [], [], 'The text.', ['material' => field(41, 'material', 'Material', true, [])])))['material']), false);
    is_same('[PS4] a field that is not informational is no section', isset($byKey(PageSections::collect(product([page_section(32, 'size', '', '', PageSectionType::Field->value, 42)], [], [], 'The text.', $fields)))['size']), false);

    // [PS5] The keys.
    is_same('[PS5] a key is lower-case letters, digits and hyphens', [PageSectionRecords::key('  Warranty & Returns!  '), PageSectionRecords::key('--a--b--'), PageSectionRecords::key('Ünïcode')], ['warranty-returns', 'a-b', 'n-code']);
    is_same('[PS5] at most 64 characters, never ending on a hyphen', [\strlen(PageSectionRecords::key(str_repeat('ab-', 40))), \strlen(PageSectionRecords::key(str_repeat('abc-', 20))), str_ends_with(PageSectionRecords::key(str_repeat('abc-', 20)), '-')], [64, 63, false]);
    is_same('[PS5] the page\'s own keys are reserved', [PageSectionRecords::reserved('description'), PageSectionRecords::reserved('specifications'), PageSectionRecords::reserved('own-12'), PageSectionRecords::reserved('own-story'), PageSectionRecords::reserved('warranty')], [true, true, true, false, false]);

    // [PS6] The short description.
    $prepare = strpos($view, '$this->item->short_desc = ContentPrepare::text(');
    $meta = strpos($view, 'AlfaHelper::metaDescription(text: (string) ($this->item->short_desc');
    $document = strpos($view, '$this->_prepareDocument();');
    // _prepareDocument() takes the meta description from the short description; display() calls it, then prepares.
    is_same('[PS6] ★ the product view prepares the short description with the same helper, after the meta description was taken from it as written', [$prepare !== false, $meta !== false, $document !== false && $document < $prepare], [true, true, true]);

    \Joomla\CMS\HTML\HTMLHelper::$calls = [];
    $short = ContentPrepare::text('<p>Ships today. {loadmoduleid 5}</p>');
    ContentPrepare::text('<p>Ships today. {loadmoduleid 5}</p>');
    is_same('[PS6] a short description is prepared once in a request, in the context com_alfa.item', [\count(\Joomla\CMS\HTML\HTMLHelper::$calls), \Joomla\CMS\HTML\HTMLHelper::$calls[0][2] ?? null, $short], [1, 'com_alfa.item', '<p>Ships today. <div class="module-5">' . "\n" . '</div></p>']);
    is_same('[PS6] an empty one is left as it is, with no call', [ContentPrepare::text('  '), \count(\Joomla\CMS\HTML\HTMLHelper::$calls)], ['  ', 1]);

    // [PS7] The placement.
    is_same('[PS7] ★ the placements: the sections under the product first, the default, then the six places of an informational field', [
        array_map(static fn (PageSectionPlacement $placement): string => $placement->value, PageSectionPlacement::cases()),
        PageSectionPlacement::of('')->value,
        PageSectionPlacement::of(null)->value,
    ], [['sections', 'title', 'price', 'short-description', 'full-description', 'near-add-to-cart', 'specifications'], 'sections', 'sections']);
    is_same('[PS7] each place is a product page slot; the sections under the product are none; a value that names no place is none (a save refuses it)', [
        array_map(static fn (PageSectionPlacement $placement): ?string => $placement->surface()?->value, PageSectionPlacement::cases()),
        PageSectionPlacement::tryOf('sideways'),
        PageSectionPlacement::of('sideways')->value,
    ], [[null, 'title', 'price', 'short-description', 'full-description', 'near-add-to-cart', 'specifications'], null, 'sections']);

    $places = [
        page_section(41, 'by-title', 'By the title', '<p>At the title.</p>', placement: 'title'),
        page_section(42, 'by-price', 'By the price', '<p>At the price.</p>', placement: 'price'),
        page_section(43, 'by-short', 'By the short text', '<p>At the short text.</p>', placement: 'short-description'),
        page_section(44, 'in-text', 'In the text', '<p>In the description.</p>', placement: 'full-description'),
        page_section(45, 'by-cart', 'By the cart', '<p>At add to cart.</p>', placement: 'near-add-to-cart'),
        page_section(46, 'in-box', 'In the box', '<p>In the buy box.</p>', placement: 'specifications'),
        page_section(47, 'under', 'Under it', '<p>Under the product.</p>'),
    ];
    $item = product($places, [], ['price' => [['layout' => 'price.note']]]);
    is_same('[PS7] ★ a section placed elsewhere is not among the sections under the product; the default one is', keys_of(PageSections::collect($item)), ['description', 'under']);

    $placed = PageSections::placed($item);
    is_same('[PS7] ★ each placed section is in its place\'s slot, with its title and its content, and in no other', array_map(
        static fn (array $sections): array => array_map(static fn (array $section): array => [$section['key'], $section['title'], $section['body']], $sections),
        $placed,
    ), [
        'title' => [['by-title', 'By the title', '<p>At the title.</p>']],
        'price' => [['by-price', 'By the price', '<p>At the price.</p>']],
        'short-description' => [['by-short', 'By the short text', '<p>At the short text.</p>']],
        'full-description' => [['in-text', 'In the text', '<p>In the description.</p>']],
        'near-add-to-cart' => [['by-cart', 'By the cart', '<p>At add to cart.</p>']],
        'specifications' => [['in-box', 'In the box', '<p>In the buy box.</p>']],
    ]);

    PageSections::contribute($item);
    is_same('[PS7] ★ the product view\'s step draws each as a block in its slot, after what the slot held', [
        $item->surfaces instanceof SurfaceMap,
        array_column($item->surfaces[ItemSurface::Price->value] ?? [], 'layout'),
        ($item->surfaces[ItemSurface::Price->value][1]['layoutData']['section']['key'] ?? null),
        ($item->surfaces[ItemSurface::Price->value][1]['layoutData']['slot'] ?? null),
        array_column($item->surfaces[ItemSurface::Title->value] ?? [], 'layout'),
    ], [true, ['price.note', 'item.section_block'], 'by-price', 'price', ['item.section_block']]);
    is_same('[PS7] a section placed in the description is drawn inside the description section, after the product\'s text', $byKey(PageSections::collect($item))['description']['body'], 'The text.<div data-slot="full-description"></div>');

    $two = product([page_section(51, 'first', 'First', '<p>One.</p>', placement: 'price'), page_section(52, 'second', 'Second', '<p>Two.</p>', placement: 'price')]);
    is_same('[PS7] the sections placed at one place keep the list\'s order there', array_column(PageSections::placed($two)['price'] ?? [], 'key'), ['first', 'second']);

    $item = product($places, [product_row(61, 42, 'Our price note', '<p>Ours.</p>'), product_row(62, 41, '', '', hidden: true), product_row(63, 0, 'Story', '<p>Made here.</p>')]);
    $placed = PageSections::placed($item);
    is_same('[PS7] ★ a product\'s section that replaces a placed section is drawn at its place in its stead; hidden, it is drawn nowhere; one of its own stays under the product', [
        [$placed['price'][0]['key'] ?? null, $placed['price'][0]['title'] ?? null, $placed['price'][0]['body'] ?? null, $placed['price'][0]['source'] ?? null],
        isset($placed['title']),
        keys_of(PageSections::collect($item)),
    ], [['by-price', 'Our price note', '<p>Ours.</p>', 'product'], false, ['description', 'under', 'own-63']]);

    $payment = page_section(71, 'pay', '', '', PageSectionType::PaymentMethods->value, placement: 'price');
    $item = product([$payment], [], $methods);
    $placed = PageSections::placed($item);
    is_same('[PS7] ★ a Payment methods section placed under the price draws the methods\' block there, headed as the block, and the buy form draws none', [
        $placed['price'][0]['body'] ?? null,
        $placed['price'][0]['title'] ?? null,
        PageSections::holds($item, PageSectionType::PaymentMethods),
        keys_of(PageSections::collect($item)),
    ], ['<div data-layout="item.methods" data-kind="payment" data-heading="0"></div>', 'COM_ALFA_ITEM_PAYMENT_METHODS', true, ['description']]);
    is_same('[PS7] a placed section with nothing inside adds no block', PageSections::placed(product([$payment])), []);

    $contribute = strpos($view, 'PageSections::contribute($this->item);');
    $shipping = strpos($view, 'foreach ($this->item->shipment_methods as');
    $display = strpos($view, 'parent::display($tpl);');
    is_same('[PS7] ★ the product view adds the blocks once the payment and shipment methods are collected, before the page is drawn', [$contribute !== false, $shipping !== false && $shipping < $contribute, $display !== false && $contribute < $display], [true, true, true]);

    // [PS8] The dates and the access level.
    $now = '2026-12-01 10:00:00';
    $dated = [
        page_section(81, 'always', 'Always', '<p>A.</p>'),
        page_section(82, 'later', 'Later', '<p>B.</p>', up: '2026-12-01 10:10:00'),
        page_section(83, 'ended', 'Ended', '<p>C.</p>', down: '2026-12-01 09:00:00'),
        page_section(84, 'now', 'Now', '<p>D.</p>', up: '2026-12-01 09:00:00', down: '2026-12-01 10:20:00'),
        page_section(85, 'members', 'Members', '<p>E.</p>', access: 2),
        page_section(86, 'elsewhere', 'Elsewhere', '<p>F.</p>', categories: [99]),
    ];
    $shown = static fn (array $levels, string $at, array $categories = [7]): array => array_column(PageSectionRecords::shownOf(sections: $dated, categoryIds: $categories, levels: $levels, now: $at), 'key');

    is_same('[PS8] ★ within its dates a section is shown; before its start or after its end it is not', $shown([1, 5], $now), ['always', 'now']);
    is_same('[PS8] its start and its end are moments it is shown at', [$shown([1, 5], '2026-12-01 10:10:00'), $shown([1, 5], '2026-12-01 10:20:00')], [['always', 'later', 'now'], ['always', 'later', 'now']]);
    is_same('[PS8] ★ the same read asked after a section\'s end leaves it out, and after a start shows it: nothing of the moment is kept in the read', [$shown([1, 5], '2026-12-01 10:20:01'), $shown([1, 5], '2026-12-01 10:09:59')], [['always', 'later'], ['always', 'now']]);
    is_same('[PS8] ★ a visitor whose levels include the section\'s is shown it; one whose levels do not, from the same read, is not', [$shown([1, 2], $now), $shown([1, 5], $now)], [['always', 'now', 'members'], ['always', 'now']]);
    is_same('[PS8] a section limited to a category is shown on the products of that category only, within its dates as the others', [$shown([1, 5], $now, [7]), $shown([1, 5], $now, [99])], [['always', 'now'], ['always', 'now', 'elsewhere']]);

    $next = static fn (array $sections, array $levels, string $at): ?string => PageSectionRecords::nextChangeOf(sections: $sections, categoryIds: [7], levels: $levels, now: $at);
    is_same('[PS8] ★ the next moment a section the visitor can be shown begins or ends: the earliest start after now or end at or after now', [
        $next($dated, [1, 5], $now),
        $next($dated, [1, 5], '2026-12-01 10:10:00'),
        $next($dated, [1, 5], '2026-12-01 10:20:01'),
    ], ['2026-12-01 10:10:00', '2026-12-01 10:20:00', null]);
    is_same('[PS8] a section the visitor may not see, or of other categories, names no moment for the visitor\'s page', [
        $next([page_section(91, 'members-later', 'M', '<p>M.</p>', access: 2, up: '2026-12-01 10:05:00')], [1, 5], $now),
        $next([page_section(91, 'members-later', 'M', '<p>M.</p>', access: 2, up: '2026-12-01 10:05:00')], [1, 2], $now),
        $next([page_section(92, 'other-later', 'O', '<p>O.</p>', up: '2026-12-01 10:05:00', categories: [99])], [1, 5], $now),
    ], [null, '2026-12-01 10:05:00', null]);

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

    /** Draws a mark naming the layout, and what decides a block or a field section's body. */
    final class Layout
    {
        public static function render(string $layout, mixed $data = null): string
        {
            $data = (array) $data;

            if ($layout === 'item.methods') {
                $slot = ($data['kind'] ?? '') === 'shipment' ? 'shipment-methods' : 'payment-methods';

                if (($data['item']->surfaces[$slot] ?? []) === []) {
                    return '';
                }

                return '<div data-layout="item.methods" data-kind="' . $data['kind'] . '" data-heading="' . (int) $data['heading'] . '"></div>';
            }

            if ($layout === 'item.section_field') {
                return '<div data-layout="item.section_field" data-values="' . implode(', ', array_map(static fn (object $value): string => $value->display_name, $data['values'] ?? [])) . '"></div>';
            }

            return '<div data-layout="' . $layout . '"></div>';
        }
    }

    final class ItemFieldsHelper
    {
        public static function find(object $item, int|string $key): ?object
        {
            foreach ((array) ($item->fields ?? []) as $field) {
                if (\is_int($key) ? (int) $field->id === $key : (string) ($field->field_name ?? '') === $key) {
                    return $field;
                }
            }

            return null;
        }
    }
}

namespace Joomla\CMS\HTML {
    /** content.prepare: records each call and plays two content plugins, a module loaded by id and an e-mail cloaked. */
    final class HTMLHelper
    {
        /** @var list<array{0: string, 1: string, 2: string}> The key, the text and the context of every call. */
        public static array $calls = [];

        public static function _(string $key, mixed ...$arguments): string
        {
            $text = (string) ($arguments[0] ?? '');
            self::$calls[] = [$key, $text, (string) ($arguments[2] ?? '')];

            $text = str_replace('{loadmoduleid 5}', '<div class="module-5">' . "\n" . '</div>', $text);
            $text = str_replace('{nothing}', '', $text);

            return (string) preg_replace('/\{emailcloak ([^}]+)\}/', '<a class="cloaked">$1</a>', $text);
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
