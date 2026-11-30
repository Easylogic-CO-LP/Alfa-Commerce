# plg_content_alfaitems

Shows the shop's products inside a text the shop writes, each as the shop's lists draw it, with its price, its stock
line and its add to cart button. In any text that runs Joomla's content plugins (a Joomla article, a product's or a
category's text, a module that prepares its content):

| Token | Shows |
|-|-|
| `{alfaitem 12}` | The card of product 12. |
| `{alfaitem sku=AB-12}` | The card of the product whose SKU is AB-12 (in quotes when it holds a space: `sku="AB 12"`). |
| `{alfacategory 5}` | The first products of category 5, in the order its page lists them, as a grid of cards, then a link to the category. |

A product is named by its id, which never changes; the editor button `plg_editors-xtd_alfaitems` (Alfa product) puts
the token in with the id of the product or category chosen from a list of names.

A token prints nothing, and leaves no trace in the text, when:

- the product cannot be seen by the visitor: unpublished, outside its publish window, restricted to other users or
  groups, or out of stock while the shop hides such products (as the shop's lists decide it);
- the category cannot be opened by the visitor (unpublished, restricted, or under an unpublished category), or lists no
  product to them;
- it names nothing, or says something else (`{alfaitem}`, `{alfacategory sku=1}`);
- it names a product beyond the first 24 products of its text (`Alfaitems::PRODUCTS_PER_TEXT`) or a category beyond the
  first 4 categories (`Alfaitems::CATEGORIES_PER_TEXT`).

A paragraph that holds a token alone gives way to it: a card is a block, which a paragraph cannot hold. Only a page of
the site draws cards: in the search index (`com_finder.indexer`), a feed or the administrator the tokens are taken out.
Where a product's, category's or manufacturer's text is shown without the content plugins (a list, a module, a search
result), Alfa Commerce takes the tokens out too (`AlfaHelper::withoutPluginTokens()`).

## Options

| Option | What it does |
|-|-|
| Products of a category | How many of a category's first products `{alfacategory}` shows, 1 to 24, 8 when not set. |

## Files

| File | What it is for |
|-|-|
| `alfaitems.xml` | The manifest: group `content`, element `alfaitems`, the namespace, the files, the languages, the option. |
| `services/provider.php` | The service provider Joomla calls to build the plugin, with its parameters and the application. |
| `src/Extension/Alfaitems.php` | The plugin: finds the tokens of a text, asks Alfa Commerce for their cards, draws each through a layout. |
| `tmpl/item.php` | One product's card, in the listing's grid. |
| `tmpl/category.php` | A category's cards, in the listing's grid, and the link to the category. |
| `language/en-GB/plg_content_alfaitems.ini` | The English name, description, option and link text. |
| `language/en-GB/plg_content_alfaitems.sys.ini` | The name and description, for the extension lists and the installer. |

## How a text travels

1. Joomla runs the content plugins on a text; `onContentPrepare()` looks for `{alfaitem` and `{alfacategory` in it
   (and in its intro and full text when they are apart). A text without them costs those two searches and nothing else.
2. `replace()` reads every token with `parse()`: a product by its number or its SKU, or a category by its number. It
   keeps the products and the categories within the display limits, in the order the text first names them.
3. It asks Alfa Commerce once for the whole text: `ProductCards::of()` reads, one read per kind, the products of the
   SKUs, the categories the visitor may open, the categories' first products in their own order (one statement for every
   category, `ItemsModel::firstOfCategories()`), and the cards of every product named in one read of the shop's
   listing, which prices them, reads their pictures and fields and keeps to what the visitor may see. A product or a
   category read once is not read again in the request.
4. The cards are the listing's own (`components/com_alfa/tmpl/items/default_item.php`, or a template's override of
   it), drawn from each product's own levels, its default category's and the Options. A change of variant on a card
   draws it again from the same levels.
5. Each token is replaced by its layout, or by nothing. The page gets the cards' styles and, while the shop sells
   online, the scripts of the buy form, only when a card is drawn.

If the cards cannot be read, the tokens of the text are removed and the reason is written to the Alfa Commerce
catalogue log (`administrator/logs/com_alfa_catalog.php`): a token is never shown as it was typed.

## Changing how the cards look

- The card itself is the shop's: override `html/com_alfa/items/default_item.php` in the template, and the lists, the
  related products and the texts all show the change.
- The wrapper of a token: copy `tmpl/item.php` or `tmpl/category.php` to
  `templates/<your template>/html/plg_content_alfaitems/` and change the copy. `item.php` receives `$displayData` with
  `itemId` and `card` (HTML); `category.php` with `categoryId`, `name`, `link` (not escaped) and `cards` (HTML, never
  empty).
- The styles: the cards sit under the root `.alfa-products`, where the shop's list and product styles apply as they do
  in the shop's pages (`media/com_alfa/css/site/list.css`, `item.css`, `general.css`). Every rule weighs nothing
  (`:where()`), so a template's own rule wins.
