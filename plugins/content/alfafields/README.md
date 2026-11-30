# plg_content_alfafields

Shows a product's specification values inside a text the shop writes. The token `{alfafield colour}` in a product's
short description, description or page section shows that product's values of the field whose key (machine name) is
`colour`, as the product's specifications list them: `Red, Blue`. The token `{alfafield colour item=12}` shows product
12's values in any text that runs Joomla's content plugins, a Joomla article for example. Only a field shown as a
specification (an informational field) has values to show.

A token prints nothing, and leaves no trace in the text, when:

- the field is not a specification, or the product carries no value of it, or no field has that key;
- the product does not exist, or the visitor cannot open it (unpublished, outside its publish window, or restricted to
  other users or groups);
- it names no product: a token without `item=` outside a product's page;
- it names a product beyond the first 50 products of its text (`Alfafields::PRODUCTS_PER_TEXT`).

Where a product's, category's or manufacturer's text is shown without the content plugins (a list, a module, a search
result, the search index, a page's meta description), Alfa Commerce takes the tokens out instead
(`AlfaHelper::withoutPluginTokens()`, or `AlfaHelper::metaDescription()` for plain words): a token is never shown as
typed. A template override or an extension that shows such a text does the same.

The editor button that inserts a token is the separate plugin `plg_editors-xtd_alfafields`.

## Files

| File | What it is for |
|-|-|
| `alfafields.xml` | The manifest: group `content`, element `alfafields`, the namespace, the files and the languages. |
| `services/provider.php` | The service provider Joomla calls to build the plugin, with its parameters and the application. |
| `src/Extension/Alfafields.php` | The plugin: finds the tokens of a text, asks Alfa Commerce for the values they name, draws each through the layout. |
| `tmpl/default.php` | The layout of one token's values: a `span` with the names joined by a comma. |
| `language/en-GB/plg_content_alfafields.ini` | The English name and description of the plugin. |
| `language/en-GB/plg_content_alfafields.sys.ini` | The same, for the extension lists and the installer. |

## How a text travels

1. Joomla runs the content plugins on a text: Alfa Commerce does it for a product page's short description,
   description and section bodies, in the context `com_alfa.item`; Joomla does it for an article's text.
2. `onContentPrepare()` looks for `{alfafield` in the text (and in its intro and full text when they are apart). A text
   without it costs that one search and nothing else.
3. `replace()` reads every token of the text with `parse()`: the key, and the product of `item=`, else the product of
   the page when the text is a product page's (`pageItemId()`, the product view's own id). It keeps the first 50
   products the text names; the page's product is not counted.
4. It asks Alfa Commerce once for the whole text: `SpecificationValues::of()` answers the page's product from what its
   page already read, and every other product in one read of their values, only those the visitor can open. Every
   value is named by the reader the product's Specifications table uses, so a value reads the same in a text and in
   the table, in whichever language it has a name.
5. Each token is replaced by `draw()`, the layout with the names of its values, or by nothing.

If the values cannot be read, the tokens of the text are removed and the reason is written to the Alfa Commerce
catalogue log (`administrator/logs/com_alfa_catalog.php`): a token is never shown as it was typed.

## Changing how a token looks

Copy `tmpl/default.php` to `templates/<your template>/html/plg_content_alfafields/default.php` and change the copy.
The layout receives `$displayData` with `field` (the key), `itemId` (the product) and `values` (the names, never
empty). Keep it on one line with nothing printed around it: a token usually stands inside a sentence.

## Changing how many products a text may name

`Alfafields::PRODUCTS_PER_TEXT` is a display limit: what one text shows, not what a page can read. A text that names
more products than that is a listing, which the catalogue and its modules show better.
