<?php

/**
 * THE PRODUCT PAGE'S SECTIONS: WHICH, IN WHAT ORDER, WHAT THEIR VARIABLES LEAVE, AND WHAT A PRODUCT'S OWN SECTION DOES.
 *
 * PageSections::collect() builds the sections under a product's gallery and buy box: the description, the
 * specifications, the page sections that apply to the product (the records of the Page sections screen, in the list's
 * order), the product's own sections and the plugins' sections. A page section is a text with variables ({afield 3},
 * {aproduct weight}, {ashipping}) each product fills with its own. This suite proves how the sections are ordered,
 * which title and body stand in which language, what a section's variables leave on the page, when a section holds the
 * payment or the shipping block instead of the buy form, where a placed section goes, and which products a section's
 * categories reach. PageSections, ContentPrepare, PageSectionRecords, TextTokens and ItemSections are the component's
 * own, and the product view is read as text; Joomla is not booted and nothing is read from a database: the few CMS
 * classes they call are stand-ins declared here (Text answers the key, Surface and Layout draw a mark per slot and
 * layout, HTMLHelper's content.prepare records each text, plays two content plugins and draws the variables as each arm
 * says through the real TextTokens::replace(), MultilingualHelper says whether a missing translation shows the default
 * language's), the categories' tree is given to PageSectionRecords, and Joomla's String package comes from the
 * docroot's vendor folder.
 *
 *   [PS1] the order: the description, the specifications, then the page sections in the list's order (the order the
 *         operator dragged), each keyed by its number, then the product's sections of their own in the order of its
 *         rows, the plugins' sections last.
 *   [PS2] a product's section that replaces a page section keeps that section's place; an empty body, or one of an
 *         editor's empty paragraphs, shows the page section's own and never hides it; only the row's switch Hide this
 *         section on this product hides it; a row that replaces a page section the product does not show adds nothing.
 *   [PS3] the languages: the title and the body each stand in the order the product's in the page's language, the page
 *         section's in the page's language, the product's in the default language, the page section's in the default
 *         language; a Greek title of the product's never hides the English title of the page section on an English
 *         page; with the Options leaving a missing translation empty, no body of the default language stands and a
 *         section with none in the page's language is not shown, while a title still falls back.
 *   [PS4] the texts the shop wrote run the content plugins: the description (its line breaks drawn first) and the
 *         bodies of the sections, in the context com_alfa.item; what the plugins write is what the page shows, and a
 *         text they empty leaves no section; a page section a product's replaces is never prepared, nor what a plugin
 *         draws; a text is prepared once in a request.
 *   [PS5] the variables: a variable with nothing to show prints nothing and its line goes, the words around the others
 *         stay; a section its variables leave empty is not shown, its title neither; a section of one variable alone
 *         and no title is titled with the variable's name; {ashipping} alone draws the shipping block and takes it out
 *         of the buy form, {ashipping show=label} or {ashipping 2} leaves it there, the payment block is judged on its
 *         own; a product's section that replaces it with a body of its own, or hides it, gives the block back.
 *   [PS6] the keys: a key is lower-case letters, digits and hyphens, at most 64 characters; the page's own keys
 *         (description, specifications, own-<id>) are reserved for it.
 *   [PS7] the short description under the title runs the content plugins too, through the same helper, in the product
 *         view once the page's meta description was taken from the text as written.
 *   [PS8] a section's placement: the placements are the sections under the product (the default), the six places of
 *         an informational field, each a product page slot, and Not shown automatically, no slot; a section placed elsewhere is not among the sections under
 *         the product but a block of its title and its content in its place's slot, after what the slot held, in the
 *         list's order among those placed there; a product's section that replaces it is drawn there in its stead, its
 *         switch hides it there too; {apayment} placed under the price draws the block there and the buy form draws
 *         none; the product view adds the blocks once the methods are collected.
 *   [PS9] a section's dates and access level: a product shows a section within its publishing dates (its start and its
 *         end included) and to a visitor whose access levels include its level; one read serves every visitor and
 *         moment; the next moment a section the visitor can be shown begins or ends is named, and nothing when none
 *         does.
 *   [PS10] the reach: a section of Clothes with the subcategories reaches a jumper only in Clothes > Knitwear, without
 *         them only the products of Clothes itself; a section of no category reaches every product; Except Gift cards
 *         keeps out a product of Gift cards and of Gift cards > Digital, whatever its other categories; a tree that
 *         loops ends where it loops.
 *   [PS11] a product's own section's variables print with the product's own data: its body runs the content plugins
 *         of the product page as a page section's does.
 *   [PS12] ★ the methods block is drawn once on a page (the owner's decision 1, the ruling Never twice): a description
 *         that holds {apayment} may hold the payment block, the shipping block not; a section of the product's own
 *         drawn by itself may too, while it has a title to be shown (what the buy form's reload asks); the block is the
 *         page's the first time a text draws it and is drawn no second time, per product and per kind, and once drawn
 *         it is held; the block's layout asks before it draws, and a code that prints it where it was drawn prints
 *         nothing; the plugins are asked once, in the view's one collection, never by a text.
 *   [PS13] ★ the buy box's blocks are placed once the page is drawn (PageSections::settle(), the ruling on F2 of the
 *         display's review): a text the page printed that drew a block keeps it and the buy box's place takes nothing;
 *         the description printed as written, or a text that drew the block and was not printed, or one inside an
 *         HTML comment, leaves the block to the buy box, drawn then; a second place takes nothing; the marks go; once
 *         settled, a later text prints no block the page has. A code inside an HTML comment is left as typed and holds
 *         no block. The template prints the places and asks nothing; the view settles its whole output, and its reload
 *         draws the sections when a text of theirs may hold a block.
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
        'TextToken' => ['administrator/src/Service/Catalog/TextToken.php', 'administrator/components/com_alfa/src/Service/Catalog/TextToken.php'],
        'TextTokens' => ['administrator/src/Service/Catalog/TextTokens.php', 'administrator/components/com_alfa/src/Service/Catalog/TextTokens.php'],
        'PageSectionRecords' => ['administrator/src/Service/Catalog/PageSectionRecords.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionRecords.php'],
        'ItemSections' => ['administrator/src/Service/Catalog/ItemSections.php', 'administrator/components/com_alfa/src/Service/Catalog/ItemSections.php'],
        'CategoryScope' => ['administrator/src/Service/Catalog/CategoryScope.php', 'administrator/components/com_alfa/src/Service/Catalog/CategoryScope.php'],
        'ProductMethods' => ['site/src/Service/Catalog/ProductMethods.php', 'components/com_alfa/src/Service/Catalog/ProductMethods.php'],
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
    use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryScope;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
    use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
    use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
    use Alfa\Component\Alfa\Site\Helper\PageSections;

    $pass = 0;
    $fail = 0;

    /**
     * The checks passed and failed so far.
     *
     * @return array{0: int, 1: int}
     */
    function tally(): array
    {
        global $pass, $fail;

        return [(int) $pass, (int) $fail];
    }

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
        string $title,
        string $body,
        string $placement = 'sections',
        int $access = 1,
        ?string $up = null,
        ?string $down = null,
        array $categories = [],
        bool $withSubcategories = true,
        array $excluded = [],
        string $defaultTitle = '',
        string $defaultBody = '',
    ): array {
        return [
            'id' => $id, 'key' => 'section-' . $id, 'placement' => $placement, 'access' => $access, 'publish_up' => $up,
            'publish_down' => $down, 'with_subcategories' => $withSubcategories, 'categories' => $categories,
            'excluded' => $excluded, 'title' => $title, 'body' => $body, 'default_title' => $defaultTitle,
            'default_body' => $defaultBody,
        ];
    }

    /** A product's own section as the item model hands it on, in the order of its rows. */
    function product_row(int $id, int $replaces, string $title, string $body, bool $hidden = false, string $defaultTitle = '', string $defaultBody = ''): object
    {
        return (object) [
            'id' => $id, 'page_section_id' => $replaces, 'hidden' => $hidden ? 1 : 0, 'title' => $title, 'body' => $body,
            'default_title' => $defaultTitle, 'default_body' => $defaultBody,
        ];
    }

    /** A product with what a test gives it. */
    function product(array $pageSections = [], array $sections = [], array $surfaces = [], string $description = 'The text.'): object
    {
        return (object) ['full_desc' => $description, 'pageSections' => $pageSections, 'sections' => $sections, 'fields' => [], 'surfaces' => $surfaces];
    }

    /** The keys of the collection, in order. */
    function keys_of(array $sections): array
    {
        return array_column($sections, 'key');
    }

    /** A request of its own: what the earlier arms prepared is forgotten, and the variables draw as given. */
    function fresh_request(array $drawn = []): void
    {
        (new \ReflectionProperty(ContentPrepare::class, 'prepared'))->setValue(null, []);
        \Joomla\CMS\HTML\HTMLHelper::$calls = [];
        \Joomla\CMS\HTML\HTMLHelper::$drawn = $drawn;
    }

    $general = [
        page_section(11, 'Delivery', '<p>Two days.</p>'),
        page_section(12, 'Warranty', '<p>Two years.</p>'),
        page_section(13, 'Returns', '<p>Thirty days.</p>'),
    ];
    $byKey = static fn (array $sections): array => array_column($sections, null, 'key');

    // The categories' tree the reach reads: Clothes 3 > Knitwear 7 > Chunky 8; Gift cards 20 > Digital 21; Furniture 30.
    (new \ReflectionProperty(CategoryScope::class, 'parents'))->setValue(null, [3 => 0, 7 => 3, 8 => 7, 20 => 0, 21 => 20, 30 => 0, 40 => 41, 41 => 40]);

    // [PS1] The order.
    fresh_request();
    $plugin = ['layout' => 'plugin.box', 'layoutData' => ['key' => 'reviews', 'title' => 'Reviews'], 'layoutPluginName' => 'reviews'];
    $sections = PageSections::collect(product($general, [], ['specifications-section' => [['layout' => 'spec']], 'sections' => [$plugin]]));
    is_same('[PS1] ★ the description and the specifications first, the page sections in the list\'s order by their numbers, the plugins\' last', keys_of($sections), ['description', 'specifications', '11', '12', '13', 'reviews']);

    $sections = PageSections::collect(product([$general[2], $general[0], $general[1]]));
    is_same('[PS1] ★ drag order is page order: the list dragged to Returns, Delivery, Warranty shows them so', keys_of($sections), ['description', '13', '11', '12']);

    $sections = PageSections::collect(product($general, [product_row(5, 0, 'Story', '<p>Made here.</p>'), product_row(4, 0, 'Care', '<p>Hand wash.</p>')]));
    is_same('[PS1] ★ the product\'s sections of their own follow the page sections, in the order of its rows', keys_of($sections), ['description', '11', '12', '13', 'own-5', 'own-4']);

    // [PS2] A product's section that replaces a page section.
    $sections = PageSections::collect(product($general, [product_row(1, 12, '', '<p>Three years.</p>')]));
    is_same('[PS2] ★ a replacing section keeps the page section\'s place; its body is the product\'s, its title the page section\'s when it gives none', [keys_of($sections), $byKey($sections)['12']['body'], $byKey($sections)['12']['title'], $byKey($sections)['12']['source']], [['description', '11', '12', '13'], '<p>Three years.</p>', 'Warranty', 'product']);

    $sections = PageSections::collect(product($general, [product_row(6, 0, 'Story', '<p>Made here.</p>'), product_row(2, 11, 'Our delivery', '<p>Same day.</p>')]));
    is_same('[PS2] a replacing row after a row of its own still stands in the page section\'s place, with its own title', [keys_of($sections), $byKey($sections)['11']['title']], [['description', '11', '12', '13', 'own-6'], 'Our delivery']);

    $sections = PageSections::collect(product($general, [product_row(3, 13, 'Our returns', '<p>  </p><p>&nbsp;</p>')]));
    is_same('[PS2] ★ an empty body, or an editor\'s empty paragraphs, shows the page section\'s own body: it never hides the section', [keys_of($sections), $byKey($sections)['13']['body'], $byKey($sections)['13']['title']], [['description', '11', '12', '13'], '<p>Thirty days.</p>', 'Our returns']);

    $sections = PageSections::collect(product($general, [product_row(3, 13, 'Ours', '<p>Our own text.</p>', hidden: true)]));
    is_same('[PS2] ★ the switch Hide this section on this product hides it, whatever the row\'s texts say', keys_of($sections), ['description', '11', '12']);

    $sections = PageSections::collect(product($general, [product_row(7, 99, 'Sizes here', '<p>One size.</p>')]));
    is_same('[PS2] a row that replaces a page section the product does not show adds nothing', keys_of($sections), ['description', '11', '12', '13']);

    // [PS3] The languages: an English page of a shop whose default language is Greek.
    $warranty = page_section(14, 'Warranty', '<p>Two years.</p>', defaultTitle: 'Εγγύηση', defaultBody: '<p>Δύο χρόνια.</p>');
    $sections = PageSections::collect(product([$warranty], [product_row(15, 14, '', '', defaultTitle: 'Εγγύηση 3 ετών', defaultBody: '<p>Τρία χρόνια.</p>')]));
    is_same('[PS3] ★ a Greek title and body of the product\'s never hide the page section\'s English ones on an English page', [$byKey($sections)['14']['title'], $byKey($sections)['14']['body'], $byKey($sections)['14']['source']], ['Warranty', '<p>Two years.</p>', 'general']);

    $sections = PageSections::collect(product([$warranty], [product_row(15, 14, 'Our warranty', '<p>Three years.</p>', defaultTitle: 'Εγγύηση 3 ετών')]));
    is_same('[PS3] the product\'s in the page\'s language comes first', [$byKey($sections)['14']['title'], $byKey($sections)['14']['body']], ['Our warranty', '<p>Three years.</p>']);

    $greekOnly = page_section(16, '', '', defaultTitle: 'Εγγύηση', defaultBody: '<p>Δύο χρόνια.</p>');
    $sections = PageSections::collect(product([$greekOnly], [product_row(17, 16, '', '', defaultTitle: 'Εγγύηση 3 ετών', defaultBody: '<p>Τρία χρόνια.</p>')]));
    is_same('[PS3] with nothing in the page\'s language, the product\'s in the default language comes before the page section\'s', [$byKey($sections)['16']['title'], $byKey($sections)['16']['body']], ['Εγγύηση 3 ετών', '<p>Τρία χρόνια.</p>']);

    MultilingualHelper::$fallsBack = false;
    fresh_request();
    $sections = PageSections::collect(product([$greekOnly, page_section(18, '', '<p>Only English.</p>', defaultTitle: 'Μόνο')], [product_row(19, 0, '', '', defaultTitle: 'Δική του', defaultBody: '<p>Δικό του.</p>')]));
    is_same('[PS3] ★ with the Options leaving a missing translation empty, no body of the default language stands: such a section is not shown, while a title still falls back', [keys_of($sections), $byKey($sections)['18']['title'] ?? null], [['description', '18'], 'Μόνο']);
    MultilingualHelper::$fallsBack = true;

    // [PS4] The content plugins.
    $prepared = static fn (): array => array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 1);
    fresh_request();
    $sections = PageSections::collect(product(
        $general,
        [product_row(7, 13, '', '<p>Write to {emailcloak shop@example.com}.</p>'), product_row(8, 0, 'Video', '<p>{loadmoduleid 5}</p>')],
        ['sections' => [$plugin]],
        "First line\nSecond line {loadmoduleid 5}",
    ));
    is_same('[PS4] ★ the description and the shown sections\' bodies run the content plugins, each once, in the context com_alfa.item', [
        array_unique(array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 0)),
        array_unique(array_column(\Joomla\CMS\HTML\HTMLHelper::$calls, 2)),
        $prepared(),
    ], [
        ['content.prepare'],
        ['com_alfa.item'],
        ["First line<br />\nSecond line {loadmoduleid 5}", '<p>Two days.</p>', '<p>Two years.</p>', '<p>Write to {emailcloak shop@example.com}.</p>', '<p>{loadmoduleid 5}</p>'],
    ]);
    is_same('[PS4] the description\'s line breaks are drawn before a plugin puts its markup in', $byKey($sections)['description']['body'], "First line<br />\nSecond line <div class=\"module-5\">\n</div>");
    is_same('[PS4] what the plugins write is what a section shows', [$byKey($sections)['13']['body'], $byKey($sections)['own-8']['body']], ['<p>Write to <a class="cloaked">shop@example.com</a>.</p>', '<p><div class="module-5">' . "\n" . '</div></p>']);
    is_same('[PS4] the page section a product\'s section replaces is never prepared, nor what a plugin draws', [\in_array('<p>Thirty days.</p>', $prepared(), true), array_filter($prepared(), static fn (string $text): bool => str_contains($text, 'data-layout'))], [false, []]);

    $calls = \count(\Joomla\CMS\HTML\HTMLHelper::$calls);
    $again = PageSections::collect(product(
        $general,
        [product_row(7, 13, '', '<p>Write to {emailcloak shop@example.com}.</p>'), product_row(8, 0, 'Video', '<p>{loadmoduleid 5}</p>')],
        ['sections' => [$plugin]],
        "First line\nSecond line {loadmoduleid 5}",
    ));
    is_same('[PS4] ★ collected again in the same request, no text is prepared again, and the sections are the same', [\count(\Joomla\CMS\HTML\HTMLHelper::$calls) - $calls, $again], [0, $sections]);

    $sections = PageSections::collect(product($general, [product_row(9, 11, '', '<p>{nothing}</p>'), product_row(10, 0, 'Empty', '{nothing}')]));
    is_same('[PS4] a text the plugins empty leaves no section', [isset($byKey($sections)['own-10']), isset($byKey($sections)['11'])], [false, false]);

    // [PS5] The variables.
    $block = '<div data-layout="tokens.ashipping"></div>';
    fresh_request(['{aproduct weight}' => '<span>Weight: 0.6 kg</span>', '{aproduct sku show=value}' => 'JMP-12']);
    $shipping = page_section(21, 'How we ship', '<p>We pack it with care.</p><p>{aproduct weight}</p><p>{aproduct width}</p><p>Code {aproduct sku show=value}, MPN {aproduct mpn show=value}.</p>');
    $sections = PageSections::collect(product([$shipping]));
    is_same('[PS5] ★ a variable with nothing to show prints nothing and the line it leaves empty goes; the words around the others stay', $byKey($sections)['21']['body'] ?? null, '<p>We pack it with care.</p><p><span>Weight: 0.6 kg</span></p><p>Code JMP-12, MPN .</p>');

    fresh_request();
    $sections = PageSections::collect(product([page_section(22, 'Size', '<p>{aproduct width}</p><p>{aproduct height}</p>')]));
    is_same('[PS5] ★ a section its variables leave empty is not shown, its title neither', keys_of($sections), ['description']);

    fresh_request(['{ashipping}' => $block, '{aproduct weight}' => '<span>Weight: 0.6 kg</span>']);
    $alone = page_section(23, '', '<p>{ashipping}</p>');
    $item = product([$alone, page_section(24, '', '<p>{aproduct weight}</p>')]);
    $sections = PageSections::collect($item);
    is_same('[PS5] ★ one variable alone and no title: titled with the variable\'s name, {ashipping} the block\'s heading, {aproduct weight} the detail\'s; {ashipping} alone in its paragraph takes the paragraph\'s place', [
        [$byKey($sections)['23']['title'] ?? null, $byKey($sections)['23']['body'] ?? null],
        $byKey($sections)['24']['title'] ?? null,
    ], [['COM_ALFA_ITEM_SHIPMENT_METHODS', $block], 'COM_ALFA_VARIABLE_DETAIL_WEIGHT']);
    is_same('[PS5] ★ a section that shows {ashipping} takes the shipping block out of the buy form; the payment block stays there', [PageSections::holds($item, TextTokens::SHIPPING), PageSections::holds($item, TextTokens::PAYMENT)], [true, false]);

    $names = product([page_section(25, 'Shipping', '<p>We ship with {ashipping show=label}.</p><p>{ashipping 2}</p>')]);
    is_same('[PS5] {ashipping show=label} or {ashipping 2} leaves the block in the buy form', PageSections::holds($names, TextTokens::SHIPPING), false);

    is_same('[PS5] ★ a product\'s section that replaces it with a body of its own, or hides it, gives the block back to the buy form; one with an empty body keeps it', [
        PageSections::holds(product([$alone], [product_row(26, 23, '', '<p>Collect it from the shop.</p>')]), TextTokens::SHIPPING),
        PageSections::holds(product([$alone], [product_row(26, 23, '', '', hidden: true)]), TextTokens::SHIPPING),
        PageSections::holds(product([$alone], [product_row(26, 23, 'Delivery', '')]), TextTokens::SHIPPING),
    ], [false, false, true]);
    is_same('[PS5] with no such section applying to the product, both blocks stay in the buy form', [PageSections::holds(product($general), TextTokens::SHIPPING), PageSections::holds(product($general), TextTokens::PAYMENT)], [false, false]);

    // [PS6] The keys.
    is_same('[PS6] a key is lower-case letters, digits and hyphens', [PageSectionRecords::key('  Warranty & Returns!  '), PageSectionRecords::key('--a--b--'), PageSectionRecords::key('Ünïcode')], ['warranty-returns', 'a-b', 'n-code']);
    is_same('[PS6] at most 64 characters, never ending on a hyphen', [\strlen(PageSectionRecords::key(str_repeat('ab-', 40))), \strlen(PageSectionRecords::key(str_repeat('abc-', 20))), str_ends_with(PageSectionRecords::key(str_repeat('abc-', 20)), '-')], [64, 63, false]);
    is_same('[PS6] the page\'s own keys are reserved', [PageSectionRecords::reserved('description'), PageSectionRecords::reserved('specifications'), PageSectionRecords::reserved('own-12'), PageSectionRecords::reserved('own-story'), PageSectionRecords::reserved('warranty')], [true, true, true, false, false]);

    // [PS7] The short description.
    $prepare = strpos($view, '$this->item->short_desc = ContentPrepare::text(');
    $meta = strpos($view, 'AlfaHelper::metaDescription(text: (string) ($this->item->short_desc');
    $document = strpos($view, '$this->_prepareDocument();');
    is_same('[PS7] ★ the product view prepares the short description with the same helper, after the meta description was taken from it as written', [$prepare !== false, $meta !== false, $document !== false && $document < $prepare], [true, true, true]);

    fresh_request();
    $short = ContentPrepare::text('<p>Ships today. {loadmoduleid 5}</p>');
    ContentPrepare::text('<p>Ships today. {loadmoduleid 5}</p>');
    is_same('[PS7] a short description is prepared once in a request, in the context com_alfa.item', [\count(\Joomla\CMS\HTML\HTMLHelper::$calls), \Joomla\CMS\HTML\HTMLHelper::$calls[0][2] ?? null, $short], [1, 'com_alfa.item', '<p>Ships today. <div class="module-5">' . "\n" . '</div></p>']);

    // [PS8] The placement.
    is_same('[PS8] ★ the placements: the sections under the product first, the default, then the six places of an informational field, each a slot, then Not shown automatically, no slot', [
        array_map(static fn (PageSectionPlacement $placement): string => $placement->value, PageSectionPlacement::cases()),
        array_map(static fn (PageSectionPlacement $placement): ?string => $placement->surface()?->value, PageSectionPlacement::cases()),
        PageSectionPlacement::of('')->value,
        PageSectionPlacement::tryOf('sideways'),
    ], [
        ['sections', 'title', 'price', 'short-description', 'full-description', 'near-add-to-cart', 'specifications', 'manual'],
        [null, 'title', 'price', 'short-description', 'full-description', 'near-add-to-cart', 'specifications', null],
        'sections',
        null,
    ]);

    fresh_request();
    $places = [
        page_section(41, 'By the title', '<p>At the title.</p>', placement: 'title'),
        page_section(42, 'By the price', '<p>At the price.</p>', placement: 'price'),
        page_section(43, 'By the short text', '<p>At the short text.</p>', placement: 'short-description'),
        page_section(44, 'In the text', '<p>In the description.</p>', placement: 'full-description'),
        page_section(45, 'By the cart', '<p>At add to cart.</p>', placement: 'near-add-to-cart'),
        page_section(46, 'In the box', '<p>In the buy box.</p>', placement: 'specifications'),
        page_section(47, 'Under it', '<p>Under the product.</p>'),
    ];
    $item = product($places, [], ['price' => [['layout' => 'price.note']]]);
    is_same('[PS8] ★ a section placed elsewhere is not among the sections under the product; the default one is', keys_of(PageSections::collect($item)), ['description', '47']);
    is_same('[PS8] ★ each placed section is in its place\'s slot, with its title and its content, and in no other', array_map(
        static fn (array $sections): array => array_map(static fn (array $section): array => [$section['key'], $section['title'], $section['body']], $sections),
        PageSections::placed($item),
    ), [
        'title' => [['41', 'By the title', '<p>At the title.</p>']],
        'price' => [['42', 'By the price', '<p>At the price.</p>']],
        'short-description' => [['43', 'By the short text', '<p>At the short text.</p>']],
        'full-description' => [['44', 'In the text', '<p>In the description.</p>']],
        'near-add-to-cart' => [['45', 'By the cart', '<p>At add to cart.</p>']],
        'specifications' => [['46', 'In the box', '<p>In the buy box.</p>']],
    ]);

    PageSections::contribute($item);
    is_same('[PS8] ★ the product view\'s step draws each as a block in its slot, after what the slot held', [
        $item->surfaces instanceof SurfaceMap,
        array_column($item->surfaces[ItemSurface::Price->value] ?? [], 'layout'),
        ($item->surfaces[ItemSurface::Price->value][1]['layoutData']['section']['key'] ?? null),
        array_column($item->surfaces[ItemSurface::Title->value] ?? [], 'layout'),
    ], [true, ['price.note', 'item.section_block'], '42', ['item.section_block']]);
    is_same('[PS8] a section placed in the description is drawn inside the description section, after the product\'s text', $byKey(PageSections::collect($item))['description']['body'], 'The text.<div data-slot="full-description"></div>');

    $two = product([page_section(51, 'First', '<p>One.</p>', placement: 'price'), page_section(52, 'Second', '<p>Two.</p>', placement: 'price')]);
    is_same('[PS8] the sections placed at one place keep the list\'s order there', array_column(PageSections::placed($two)['price'] ?? [], 'key'), ['51', '52']);

    $item = product($places, [product_row(61, 42, 'Our price note', '<p>Ours.</p>'), product_row(62, 41, '', '', hidden: true), product_row(63, 0, 'Story', '<p>Made here.</p>')]);
    $placed = PageSections::placed($item);
    is_same('[PS8] ★ a product\'s section that replaces a placed section is drawn at its place in its stead; hidden, it is drawn nowhere; one of its own stays under the product', [
        [$placed['price'][0]['key'] ?? null, $placed['price'][0]['title'] ?? null, $placed['price'][0]['body'] ?? null, $placed['price'][0]['source'] ?? null],
        isset($placed['title']),
        keys_of(PageSections::collect($item)),
    ], [['42', 'Our price note', '<p>Ours.</p>', 'product'], false, ['description', '47', 'own-63']]);

    $paymentBlock = '<div data-layout="tokens.apayment"></div>';
    fresh_request(['{apayment}' => $paymentBlock]);
    $item = product([page_section(71, '', '<p>{apayment}</p>', placement: 'price')]);
    $placed = PageSections::placed($item);
    is_same('[PS8] ★ {apayment} placed under the price draws the block there, titled as the block, and the buy form draws none', [
        $placed['price'][0]['body'] ?? null,
        $placed['price'][0]['title'] ?? null,
        PageSections::holds($item, TextTokens::PAYMENT),
        keys_of(PageSections::collect($item)),
    ], [$paymentBlock, 'COM_ALFA_ITEM_PAYMENT_METHODS', true, ['description']]);
    fresh_request();
    is_same('[PS8] a placed section whose variables show nothing adds no block', PageSections::placed(product([page_section(72, '', '<p>{apayment}</p>', placement: 'price')])), []);

    $contribute = strpos($view, 'PageSections::contribute($this->item);');
    // The payment and shipping methods are collected in one call for both kinds (MethodSurfaces).
    $shippingMethods = strpos($view, 'MethodSurfaces::collect(');
    $display = strpos($view, 'parent::display($tpl);');
    is_same('[PS8] ★ the product view adds the blocks once the payment and shipment methods are collected, before the page is drawn', [$contribute !== false, $shippingMethods !== false && $shippingMethods < $contribute, $display !== false && $contribute < $display], [true, true, true]);

    // [PS9] The dates and the access level.
    $now = '2026-12-01 10:00:00';
    $dated = [
        page_section(81, 'Always', '<p>A.</p>'),
        page_section(82, 'Later', '<p>B.</p>', up: '2026-12-01 10:10:00'),
        page_section(83, 'Ended', '<p>C.</p>', down: '2026-12-01 09:00:00'),
        page_section(84, 'Now', '<p>D.</p>', up: '2026-12-01 09:00:00', down: '2026-12-01 10:20:00'),
        page_section(85, 'Members', '<p>E.</p>', access: 2),
        page_section(86, 'Elsewhere', '<p>F.</p>', categories: [30]),
    ];
    $shown = static fn (array $levels, string $at, array $categories = [7]): array => array_column(PageSectionRecords::shownOf(sections: $dated, categoryIds: $categories, levels: $levels, now: $at), 'id');

    is_same('[PS9] ★ within its dates a section is shown; before its start or after its end it is not', $shown([1, 5], $now), [81, 84]);
    is_same('[PS9] its start and its end are moments it is shown at', [$shown([1, 5], '2026-12-01 10:10:00'), $shown([1, 5], '2026-12-01 10:20:00')], [[81, 82, 84], [81, 82, 84]]);
    is_same('[PS9] ★ the same read asked after a section\'s end leaves it out, and after a start shows it', [$shown([1, 5], '2026-12-01 10:20:01'), $shown([1, 5], '2026-12-01 10:09:59')], [[81, 82], [81, 84]]);
    is_same('[PS9] ★ a visitor whose levels include the section\'s is shown it; one whose levels do not, from the same read, is not', [$shown([1, 2], $now), $shown([1, 5], $now)], [[81, 84, 85], [81, 84]]);
    is_same('[PS9] a section limited to a category is shown on the products of that category only', [$shown([1, 5], $now, [7]), $shown([1, 5], $now, [30])], [[81, 84], [81, 84, 86]]);

    $next = static fn (array $sections, array $levels, string $at): ?string => PageSectionRecords::nextChangeOf(sections: $sections, categoryIds: [7], levels: $levels, now: $at);
    is_same('[PS9] ★ the next moment a section the visitor can be shown begins or ends: the earliest start after now or end at or after now', [
        $next($dated, [1, 5], $now),
        $next($dated, [1, 5], '2026-12-01 10:10:00'),
        $next($dated, [1, 5], '2026-12-01 10:20:01'),
    ], ['2026-12-01 10:10:00', '2026-12-01 10:20:00', null]);
    is_same('[PS9] a section the visitor may not see, or of other categories, names no moment for the visitor\'s page', [
        $next([page_section(91, 'M', '<p>M.</p>', access: 2, up: '2026-12-01 10:05:00')], [1, 5], $now),
        $next([page_section(91, 'M', '<p>M.</p>', access: 2, up: '2026-12-01 10:05:00')], [1, 2], $now),
        $next([page_section(92, 'O', '<p>O.</p>', up: '2026-12-01 10:05:00', categories: [30])], [1, 5], $now),
    ], [null, '2026-12-01 10:05:00', null]);

    // [PS10] The reach.
    $reaches = static fn (array $section, array $categories): bool => CategoryScope::sections()->reaches(record: $section, categoryIds: $categories);
    $clothes = page_section(101, 'Sizes', '<p>S.</p>', categories: [3]);
    $clothesOnly = page_section(102, 'Sizes', '<p>S.</p>', categories: [3], withSubcategories: false);
    is_same('[PS10] ★ Clothes with the subcategories reaches a jumper only in Clothes > Knitwear, and Clothes > Knitwear > Chunky; without them only the products of Clothes itself', [
        $reaches($clothes, [7]), $reaches($clothes, [8]), $reaches($clothes, [3]), $reaches($clothes, [30]),
        $reaches($clothesOnly, [7]), $reaches($clothesOnly, [3]),
    ], [true, true, true, false, false, true]);
    $exceptGifts = page_section(103, 'Delivery', '<p>D.</p>', excluded: [20]);
    is_same('[PS10] ★ a section of no category reaches every product; Except Gift cards keeps out a product of Gift cards and of Gift cards > Digital, whatever its other categories', [
        $reaches($exceptGifts, [30]), $reaches($exceptGifts, [20]), $reaches($exceptGifts, [21]), $reaches($exceptGifts, [30, 21]),
        $reaches(page_section(104, 'All', '<p>A.</p>'), [21]),
    ], [true, false, false, false, true]);
    is_same('[PS10] the except wins over the categories, with or without the subcategories, and a tree that loops ends where it loops', [
        $reaches(page_section(105, 'X', '<p>X.</p>', categories: [3], excluded: [7]), [8]),
        $reaches(page_section(106, 'X', '<p>X.</p>', categories: [3], withSubcategories: false, excluded: [20]), [3, 21]),
        $reaches(page_section(107, 'X', '<p>X.</p>', categories: [41]), [40]),
    ], [false, false, true]);
    is_same('[PS10] the categories a section meets: its own, those above them, and with the subcategories those below them', [
        CategoryScope::lineage(categoryIds: [7], withSubcategories: false),
        CategoryScope::lineage(categoryIds: [7], withSubcategories: true),
    ], [[7, 3], [7, 3, 8]]);

    // [PS11] A product's own section's variables (the owner's 9 Dec: the Variables panel under each row's editor puts
    // them there): its body runs the content plugins as a page section's does, so each prints the product's own.
    fresh_request(['{aproduct sku show=value}' => 'JMP-12', '{afield 3}' => '<dl><dt>Knit gauge</dt><dd>7</dd></dl>']);
    $sections = PageSections::collect(product([], [product_row(31, 0, 'Care', '<p>Code {aproduct sku show=value}.</p><p>{afield 3}</p>')]));
    is_same('[PS11] ★ a product\'s own section prints its variables with the product\'s own data, through the content plugins of the product page', [
        $byKey($sections)['own-31']['body'] ?? null,
        \in_array(['content.prepare', '<p>Code {aproduct sku show=value}.</p><p>{afield 3}</p>', ContentPrepare::CONTEXT], \Joomla\CMS\HTML\HTMLHelper::$calls, true),
    ], ['<p>Code JMP-12.</p><p><dl><dt>Knit gauge</dt><dd>7</dd></dl></p>', true]);

    // [PS12] The methods block, once on a page.
    $described = product([], [], [], '<p>Pay as you like:</p><p>{apayment}</p>');
    is_same('[PS12] ★ a description that holds {apayment} may hold the payment block; the shipping block not', [
        PageSections::holds($described, TextTokens::PAYMENT), PageSections::holds($described, TextTokens::SHIPPING),
    ], [true, false]);
    is_same('[PS12] ★ a section of the product\'s own drawn by itself may hold it too, while it has a title to be shown', [
        PageSections::holds(product([], [product_row(41, 0, 'Delivery', '<p>{ashipping}</p>')]), TextTokens::SHIPPING),
        PageSections::holds(product([], [product_row(42, 0, '', '<p>{ashipping}</p>')]), TextTokens::SHIPPING),
        PageSections::holds(product([], [product_row(43, 0, 'Delivery', '<p>{ashipping show=label}</p>')]), TextTokens::SHIPPING),
    ], [true, false, false]);
    $page = product();
    $other = product();
    is_same('[PS12] ★ the block is the page\'s the first time it is drawn and no second time, per product and per kind', [
        PageSections::drawsBlock($page, TextTokens::PAYMENT),
        PageSections::drawsBlock($page, TextTokens::PAYMENT),
        PageSections::drawsBlock($page, TextTokens::SHIPPING),
        PageSections::drawsBlock($other, TextTokens::PAYMENT),
    ], [true, false, true, true]);
    $early = product();
    $before = PageSections::holds($early, TextTokens::PAYMENT);
    PageSections::drawsBlock($early, TextTokens::PAYMENT);
    is_same('[PS12] ★ once a text drew it, it is held', [$before, PageSections::holds($early, TextTokens::PAYMENT)], [false, true]);
    // The site's part of the component: beside this suite in the repository, the component's site folder on a site.
    $siteRoot = is_dir(\dirname(__DIR__, 2) . '/site/src') ? \dirname(__DIR__, 2) . '/site' : $docroot . '/components/com_alfa';
    $blockLayout = (string) file_get_contents($siteRoot . '/layouts/item/methods.php');
    $variables = (string) file_get_contents($siteRoot . '/src/Service/Content/TextVariables.php');
    $siteFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($siteRoot . '/src', FilesystemIterator::SKIP_DOTS));
    $askers = [];

    foreach ($siteFiles as $file) {
        if ($file->getExtension() === 'php' && preg_match("/new (?:Payments|Shipments)ItemViewEvent\\(|new \\\$spec\\['event'\\]\\('onItemView'/", (string) file_get_contents($file->getPathname())) === 1) {
            $askers[] = basename($file->getPathname());
        }
    }

    sort($askers);
    is_same('[PS12] ★ the block\'s layout asks before it draws, a code that prints it where it was drawn prints nothing, and the methods\' plugins are asked once, in the view\'s one collection, never by a text', [
        (bool) preg_match('/if \(!PageSections::drawsBlock\(\$item, \$kind === \'shipment\' \? TextTokens::SHIPPING : TextTokens::PAYMENT\)\) \{\s*return;\s*\}/', $blockLayout),
        (bool) preg_match('/\$box = Layout::render\(\'item\.methods\', \[\'item\' => \$page, \'kind\' => \$kind, \'heading\' => false\]\);\s*if \(\$box === \'\'\) \{\s*return \'\';/', $variables),
        $askers,
    ], [true, true, ['MethodSurfaces.php']]);

    // [PS13] The buy box's blocks, placed once the page is drawn.
    $place = static fn (string $variable): string => PageSections::boxPlace($variable);
    $asked = [];
    // As the layout item.methods draws it: once a page (drawsBlock()), a frame naming the kind.
    $frames = static function (object $item) use (&$asked): \Closure {
        return static function (string $variable) use ($item, &$asked): string {
            $asked[] = $variable;

            return PageSections::drawsBlock($item, $variable) ? '<div class="frame ' . $variable . '"></div>' : '';
        };
    };
    // A text's print, as TextVariables makes it: the layout draws the block once, then it is signed.
    $print = static fn (object $item, string $variable): string => PageSections::drawsBlock($item, $variable)
        ? PageSections::signed(item: $item, variable: $variable, block: '<div class="frame ' . $variable . ' text"></div>')
        : '';
    $printed = product();
    $out = '<form>' . $place(TextTokens::PAYMENT) . $place(TextTokens::SHIPPING) . '</form><section>' . $print($printed, TextTokens::PAYMENT) . '</section>';
    $settled = PageSections::settle(output: $out, item: $printed, block: $frames($printed));
    is_same('[PS13] ★ a text the page printed keeps the block it drew and the buy box\'s place takes nothing; the other kind\'s place takes its block; the marks go', [
        $settled, $asked,
    ], ['<form><div class="frame ashipping"></div></form><section><div class="frame apayment text"></div></section>', [TextTokens::SHIPPING]]);
    is_same('[PS13] ★ once settled, a later text prints no block the page has, and a print is no longer signed', [
        $print($printed, TextTokens::PAYMENT), PageSections::signed(item: $printed, variable: TextTokens::PAYMENT, block: '<div></div>'),
    ], ['', '<div></div>']);
    $asked = [];
    $raw = product(description: '<p>{apayment}</p>');
    $unprinted = product();
    $print($unprinted, TextTokens::PAYMENT);
    $commented = product();
    $twice = product();
    is_same('[PS13] ★ the description printed as written, a text that drew the block and was not printed, or one inside an HTML comment leaves the block to the buy box; a second place takes nothing', [
        PageSections::settle(output: $place(TextTokens::PAYMENT) . '<p>{apayment}</p>', item: $raw, block: $frames($raw)),
        PageSections::settle(output: '<form>' . $place(TextTokens::PAYMENT) . '</form>', item: $unprinted, block: $frames($unprinted)),
        PageSections::settle(output: $place(TextTokens::PAYMENT) . '<!-- ' . $print($commented, TextTokens::PAYMENT) . ' -->', item: $commented, block: $frames($commented)),
        PageSections::settle(output: $place(TextTokens::PAYMENT) . '<hr>' . $place(TextTokens::PAYMENT), item: $twice, block: $frames($twice)),
        $asked,
    ], [
        '<div class="frame apayment"></div><p>{apayment}</p>',
        '<form><div class="frame apayment"></div></form>',
        '<div class="frame apayment"></div><!-- <div class="frame apayment text"></div> -->',
        '<div class="frame apayment"></div><hr>',
        [TextTokens::PAYMENT, TextTokens::PAYMENT, TextTokens::PAYMENT, TextTokens::PAYMENT],
    ]);
    $hidden = '<p>Pay as you like.</p><!-- <p>{apayment}</p> --><p>{ashipping show=label}</p>';
    is_same('[PS13] ★ a code inside an HTML comment is left as typed, read nowhere and holds no block', [
        TextTokens::replace(text: $hidden, names: [TextTokens::PAYMENT, TextTokens::SHIPPING], draw: static fn (): string => '<b>drawn</b>'),
        TextTokens::of(text: $hidden, names: [TextTokens::PAYMENT]),
        PageSections::holds(product(description: $hidden), TextTokens::PAYMENT),
        PageSections::holds(product(description: '<p>{apayment}</p><!-- note -->'), TextTokens::PAYMENT),
    ], ['<p>Pay as you like.</p><!-- <p>{apayment}</p> --><p><b>drawn</b></p>', [], false, true]);
    $itemPage = (string) file_get_contents($siteRoot . '/tmpl/item/default.php');
    $display = (string) preg_replace('/\s+/', ' ', $view);
    is_same('[PS13] the template prints the two places and asks nothing; the view settles its whole output, once; its reload draws the sections when a text of theirs may hold a block', [
        substr_count($itemPage, '<?php echo PageSections::boxPlace(TextTokens::PAYMENT); ?>'),
        substr_count($itemPage, '<?php echo PageSections::boxPlace(TextTokens::SHIPPING); ?>'),
        str_contains($itemPage, 'PageSections::holds('),
        str_contains($display, 'ob_start(); try { parent::display($tpl); } finally { $output = (string) ob_get_clean(); }'),
        substr_count($view, 'echo PageSections::settle('),
        str_contains($display, "if (RequestScalar::cmd(\$input, 'tmpl', '') !== '' && !PageSections::holds(\$this->item, TextTokens::PAYMENT) && !PageSections::holds(\$this->item, TextTokens::SHIPPING)) { \$this->sectionsMode = ''; } elseif (\\in_array(\$sectionsMode, ['stacked', 'tabs', 'accordion'], true)) { \$this->sectionsMode = \$sectionsMode; }"),
    ], [1, 1, false, true, 1, true]);

    // The counts as the checks left them (read through a function: is_same() writes them).
    [$passed, $failed] = tally();
    echo ($failed > 0 ? "  {$failed} FAILED, " : '  ') . "{$passed}/" . ($passed + $failed) . " passed\n";

    exit($failed > 0 ? 1 : 0);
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

    /** Draws a mark naming the layout, and what decides a block's body. */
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

            return '<div data-layout="' . $layout . '"></div>';
        }
    }

    final class ItemFieldsHelper
    {
        public static function find(object $item, int $id): ?object
        {
            foreach ((array) ($item->fields ?? []) as $field) {
                if ((int) $field->id === $id) {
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

        /** @var array<string, string> What each variable draws, by the token as typed; one not given draws nothing. */
        public static array $drawn = [];

        public static function _(string $key, mixed ...$arguments): string
        {
            $text = (string) ($arguments[0] ?? '');
            self::$calls[] = [$key, $text, (string) ($arguments[2] ?? '')];

            // Alfa sync's onContentPrepare: the variables drawn as the arm says, by the engine's own replace.
            $text = \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::replace(
                text: $text,
                names: \Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens::NAMES,
                draw: static fn (\Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken $token): string => self::$drawn[$token->typed] ?? '',
                isBlock: static fn (\Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken $token): bool => \in_array($token->name, ['apayment', 'ashipping'], true) && $token->show() === '',
            );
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

namespace Alfa\Component\Alfa\Administrator\Helper {
    /** Whether a content text missing in the page's language shows the default language's (the shop's Options). */
    final class MultilingualHelper
    {
        public static bool $fallsBack = true;

        public static function contentTextFallsBack(): bool
        {
            return self::$fallsBack;
        }
    }
}
