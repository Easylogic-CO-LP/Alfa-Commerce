/**
 * THE EDITOR WINDOW'S OUTPUT: WHAT INSERT PUTS IN THE TEXT, AS THE WINDOW'S SCRIPT WRITES IT.
 *
 * The Alfa Commerce editor window (media/js/admin/editor-window.js) writes every choice into "Will put in the text:",
 * and Insert puts exactly that. Its composing functions are pure; this runs them in Node, from the shipped source, with
 * nothing of a browser but an empty window and document:
 *
 *   [EW1] a link is plain HTML, every part escaped: the address (& as &amp;), the words, the title (quotes, < >, &);
 *         a title only when one is given; a new tab as target="_blank" rel="noopener"; nothing without words.
 *   [EW2] a product's link and a category's link carry the plain addresses the SEF plugin rewrites: view=item with
 *         its category, view=items with category_id, all the products with none.
 *   [EW3] a card, a variant's card, and a product's parts in the variable's order, with variant= and link=0; nothing
 *         with no part ticked.
 *   [EW4] categories, several ticked: cards {acategory 31,32} in the order ticked, subcategories of several in one
 *         list; Picture and Number of products only on the cards; products, path and link take the first.
 *   [EW5] the Filters part: the variable's words (manufacturer=3,7 field5=12,13 ...) and the address's keys
 *         (filter[manufacturer][]=3 ...) exactly as the category's page reads them, with count=, order= and link=0,
 *         and for all the products {acategory all show=products ...}.
 *   [EW6] the filters read from the part: ticked boxes and prices of 0 or more, in the part's order; an empty or a
 *         negative price, an unticked or a disabled box left out.
 *   [EW7] manufacturers: cards {amanufacturer 3,5} in the order ticked, Logo and Name unticked logo=0 and name=0,
 *         nothing with neither; Its products of the first ticked with the Filters part's words (on_sale=1 field5=12),
 *         count=, order= and link=0, as a category's products write them; a link to the manufacturer's page,
 *         view=manufacturer&id=3, with no filter, its words, title and new tab as every link's.
 *
 *   node tests/content/editor-window-output.test.mjs        (from the repository, or from the site's com_alfa folder
 *                                                             with the path to the media script as the argument)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const here = dirname(fileURLToPath(import.meta.url));
const source = process.argv[2] || resolve(here, '../../media/js/admin/editor-window.js');
const sandbox = { window: {}, document: { querySelector: () => null } };
vm.runInNewContext(readFileSync(source, 'utf8'), sandbox, { filename: source });
const w = sandbox.window.AlfaEditorWindow;
let pass = 0;
let fail = 0;

const check = (what, got, want) => {
    if (JSON.stringify(got) === JSON.stringify(want)) {
        pass++;
        console.log('  ok   ' + what);

        return;
    }

    fail++;
    console.log('  FAIL ' + what + '\n    got  ' + JSON.stringify(got) + '\n    want ' + JSON.stringify(want));
};

console.log("The editor window's output\n" + '='.repeat(70));

// [EW1] A link.
const product = 'index.php?option=com_alfa&view=item&id=12&category_id=3';
check('[EW1] the address escaped, the words as typed', w.link(product, 'Brembo pads', '', false),
    '<a href="index.php?option=com_alfa&amp;view=item&amp;id=12&amp;category_id=3">Brembo pads</a>');
check('[EW1] the words escaped: < > & and quotes', w.link(product, 'Pads <b>"best"</b> & \'more\'', '', false),
    '<a href="index.php?option=com_alfa&amp;view=item&amp;id=12&amp;category_id=3">Pads &lt;b&gt;&quot;best&quot;&lt;/b&gt; &amp; &#039;more&#039;</a>');
check('[EW1] a title, escaped, only when given; spaces around trimmed', [
    w.link(product, 'Pads', ' Front "axle" & <rear> ', false),
    w.link(product, 'Pads', '   ', false),
], [
    '<a href="index.php?option=com_alfa&amp;view=item&amp;id=12&amp;category_id=3" title="Front &quot;axle&quot; &amp; &lt;rear&gt;">Pads</a>',
    '<a href="index.php?option=com_alfa&amp;view=item&amp;id=12&amp;category_id=3">Pads</a>',
]);
check('[EW1] a new tab: target="_blank" rel="noopener", after the title', w.link(product, 'Pads', 'Front', true),
    '<a href="index.php?option=com_alfa&amp;view=item&amp;id=12&amp;category_id=3" title="Front" target="_blank" rel="noopener">Pads</a>');
check('[EW1] no words, or no address: nothing', [w.link(product, '  ', 'x', true), w.link('', 'Pads', '', false)], ['', '']);
check('[EW1] an attribute cannot be closed from the address', w.link('index.php?x="><script>', 'a', '', false),
    '<a href="index.php?x=&quot;&gt;&lt;script&gt;">a</a>');

// [EW2] The addresses.
check('[EW2] a category\'s page, and all the products', [w.categoryAddress(31), w.categoryAddress('all')],
    ['index.php?option=com_alfa&view=items&category_id=31', 'index.php?option=com_alfa&view=items']);
check('[EW2] a category\'s link in the text', w.link(w.categoryAddress(31), 'Pads', '', false),
    '<a href="index.php?option=com_alfa&amp;view=items&amp;category_id=31">Pads</a>');

// [EW3] Cards and parts.
check('[EW3] a card, a variant\'s card', [w.card(12), w.card(12, '17'), w.card(12, '')], ['{aitem 12}', '{aitem 12 variant=17}', '{aitem 12}']);
check('[EW3] parts in the variable\'s order, whatever the order ticked', w.parts(12, ['sku', 'name', 'image'], '', true), '{aitem 12 show=image,name,sku}');
check('[EW3] a combination and no links to the product', w.parts(12, ['name', 'image'], '17', false), '{aitem 12 show=image,name variant=17 link=0}');
check('[EW3] every part', w.parts(12, ['cart', 'price', 'sku', 'name', 'image'], '', true), '{aitem 12 show=image,name,sku,price,cart}');
check('[EW3] no part ticked, or an unknown one only: nothing', [w.parts(12, [], '', true), w.parts(12, ['colour'], '', true)], ['', '']);

// [EW4] Categories.
check('[EW4] one card; several in the order ticked', [w.categoryVariable([31], 'card'), w.categoryVariable([33, 31, 32], 'card')],
    ['{acategory 31}', '{acategory 33,31,32}']);
check('[EW4] Picture and Number of products on the cards and the subcategories', [
    w.categoryVariable([31, 32], 'card', { image: true, count: true }),
    w.categoryVariable([30, 40], 'children', { image: true }),
    w.categoryVariable([30, 40], 'children'),
], ['{acategory 31,32 image=1 count=1}', '{acategory 30,40 show=children image=1}', '{acategory 30,40 show=children}']);
check('[EW4] products, path and link take the first ticked; Picture and Number are not theirs', [
    w.categoryVariable([31, 32], 'products', { image: true, count: true }),
    w.categoryVariable([31, 32], 'path', { image: true }),
], ['{acategory 31 show=products}', '{acategory 31 show=path}']);
check('[EW4] nothing ticked: nothing', w.categoryVariable([], 'card'), '');

// [EW5] The Filters part.
const filters = [
    { name: 'manufacturer', param: 'filter[manufacturer][]', value: '3' },
    { name: 'manufacturer', param: 'filter[manufacturer][]', value: '7' },
    { name: 'price_min', param: 'filter[price_min]', value: '10' },
    { name: 'price_max', param: 'filter[price_max]', value: '50' },
    { name: 'on_sale', param: 'filter[on_sale]', value: '1' },
    { name: 'new', param: 'filter[new]', value: '1' },
    { name: 'featured', param: 'filter[featured]', value: '1' },
    { name: 'field5', param: 'filter[fields][5][]', value: '12' },
    { name: 'field5', param: 'filter[fields][5][]', value: '13' },
];
check('[EW5] the products filtered, with how many and the sort, in the variable\'s words',
    w.categoryVariable([31], 'products', { filters, number: 4, order: 'price' }),
    '{acategory 31 show=products manufacturer=3,7 price_min=10 price_max=50 on_sale=1 new=1 featured=1 field5=12,13 count=4 order=price}');
check('[EW5] the owner\'s example', w.categoryVariable([31], 'products', { filters: [filters[0], filters[3]], number: 4, order: 'price' }),
    '{acategory 31 show=products manufacturer=3 price_max=50 count=4 order=price}');
check('[EW5] all the products', w.categoryVariable(['all'], 'products', { filters: [filters[4]], number: 8 }),
    '{acategory all show=products on_sale=1 count=8}');
check('[EW5] no link to the page after the products: link=0; the link is the products\' alone', [
    w.categoryVariable([31], 'products', { number: 4, order: 'price', link: false }),
    w.categoryVariable([31], 'products', { link: true }),
    w.categoryVariable([31, 32], 'card', { link: false }),
], ['{acategory 31 show=products count=4 order=price link=0}', '{acategory 31 show=products}', '{acategory 31,32}']);
check('[EW5] the link\'s address with the keys the category\'s page reads, and the sort',
    w.categoryAddress(31, filters, 'pf.final_price ASC'),
    'index.php?option=com_alfa&view=items&category_id=31&filter[manufacturer][]=3&filter[manufacturer][]=7&filter[price_min]=10'
    + '&filter[price_max]=50&filter[on_sale]=1&filter[new]=1&filter[featured]=1&filter[fields][5][]=12&filter[fields][5][]=13'
    + '&list[fullordering]=pf.final_price%20ASC');
check('[EW5] a link to all the products, filtered', w.categoryAddress('all', [filters[4]]), 'index.php?option=com_alfa&view=items&filter[on_sale]=1');

// [EW6] Reading the part.
const input = (attributes) => ({
    type: attributes.type || 'checkbox', checked: Boolean(attributes.checked), value: attributes.value, disabled: Boolean(attributes.disabled),
    getAttribute: (name) => ({ 'data-ew-filter': attributes.name, 'data-ew-param': attributes.param })[name],
});
const box = { querySelectorAll: () => [
    input({ name: 'manufacturer', param: 'filter[manufacturer][]', value: '3', checked: true }),
    input({ name: 'manufacturer', param: 'filter[manufacturer][]', value: '7' }),
    input({ name: 'price_min', param: 'filter[price_min]', value: '', type: 'number' }),
    input({ name: 'price_max', param: 'filter[price_max]', value: ' 49.5 ', type: 'number' }),
    input({ name: 'price_min', param: 'filter[price_min]', value: '-2', type: 'number' }),
    input({ name: 'new', param: 'filter[new]', value: '1', checked: true, disabled: true }),
    input({ name: 'field5', param: 'filter[fields][5][]', value: '12', checked: true }),
] };
check('[EW6] ticked boxes and prices of 0 or more, in the part\'s order', w.readFilters(box), [
    { name: 'manufacturer', param: 'filter[manufacturer][]', value: '3' },
    { name: 'price_max', param: 'filter[price_max]', value: '49.5' },
    { name: 'field5', param: 'filter[fields][5][]', value: '12' },
]);
check('[EW6] no part: no filter', w.readFilters(null), []);

// [EW7] Manufacturers.
check('[EW7] one card; several in the order ticked', [w.manufacturerVariable([3], 'card'), w.manufacturerVariable(['9', '3', '5'], 'card')],
    ['{amanufacturer 3}', '{amanufacturer 9,3,5}']);
check('[EW7] Logo or Name unticked: logo=0, name=0; both ticked write neither; neither ticked: nothing', [
    w.manufacturerVariable([3, 5], 'card', { logo: false, name: true }),
    w.manufacturerVariable([3], 'card', { logo: true, name: false }),
    w.manufacturerVariable([3], 'card', { logo: true, name: true }),
    w.manufacturerVariable([3], 'card', { logo: false, name: false }),
], ['{amanufacturer 3,5 logo=0}', '{amanufacturer 3 name=0}', '{amanufacturer 3}', '']);
check('[EW7] Its products take the first ticked; Logo and Name are not theirs', [
    w.manufacturerVariable([3, 5], 'products', { logo: false, name: false }),
    w.manufacturerVariable(['3'], 'products'),
], ['{amanufacturer 3 show=products}', '{amanufacturer 3 show=products}']);
const makerFilters = [
    { name: 'price_min', param: 'filter[price_min]', value: '10' },
    { name: 'price_max', param: 'filter[price_max]', value: '50' },
    { name: 'on_sale', param: 'filter[on_sale]', value: '1' },
    { name: 'new', param: 'filter[new]', value: '1' },
    { name: 'featured', param: 'filter[featured]', value: '1' },
    { name: 'field5', param: 'filter[fields][5][]', value: '12' },
    { name: 'field5', param: 'filter[fields][5][]', value: '13' },
];
check('[EW7] Its products filtered, with how many, the sort and no link after them, in the variable\'s words',
    w.manufacturerVariable([3], 'products', { filters: makerFilters, number: 4, order: 'price', link: false }),
    '{amanufacturer 3 show=products price_min=10 price_max=50 on_sale=1 new=1 featured=1 field5=12,13 count=4 order=price link=0}');
check('[EW7] the products\' words are a category\'s: the same choices give the same words after the name',
    w.manufacturerVariable([3], 'products', { filters: [makerFilters[2]], number: 8, order: 'newest' }).replace('{amanufacturer 3', ''),
    w.categoryVariable([31], 'products', { filters: [makerFilters[2]], number: 8, order: 'newest' }).replace('{acategory 31', ''));
check('[EW7] nothing ticked: nothing', [w.manufacturerVariable([], 'card'), w.manufacturerVariable([], 'products')], ['', '']);
check('[EW7] a link to the manufacturer\'s page carries its number and no filter', [w.manufacturerAddress(3), w.manufacturerAddress('7')],
    ['index.php?option=com_alfa&view=manufacturer&id=3', 'index.php?option=com_alfa&view=manufacturer&id=7']);
check('[EW7] the link in the text, its words, title and new tab as every link\'s', w.link(w.manufacturerAddress(3), 'Brembo & co', 'Our "brakes"', true),
    '<a href="index.php?option=com_alfa&amp;view=manufacturer&amp;id=3" title="Our &quot;brakes&quot;" target="_blank" rel="noopener">Brembo &amp; co</a>');

console.log("\neditor window output: " + pass + ' passed, ' + fail + ' failed');
process.exit(fail === 0 ? 0 : 1);
