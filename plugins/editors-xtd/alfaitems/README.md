# plg_editors-xtd_alfaitems

The editor button **Alfa product**. It opens the shop's products in a modal, with a search by name or SKU, the list's
filters and pages, and a button that leads to the categories. Choosing a product puts `{alfaitem 12}` where the
editor's cursor is; choosing a category puts `{alfacategory 5}`. The content plugin `plg_content_alfaitems` then shows
the product's card, or the category's first products with a link to the category, as the shop's lists draw them.

A product or a category is named by its id, which never changes; the modals show names (and SKUs), so nobody has to
remember an id. `{alfaitem sku=AB-12}` is the form to type by hand, for a product known by its SKU.

It works as Joomla's own buttons do: this plugin only builds the button, and the modals are screens of the component
in `tmpl=component`, whose rows send the token to the editor through Joomla's `modal-content-select` script. No script
of its own and no markup built in a script.

## Where the button is offered

On every editor of the administrator: any text that runs the content plugins shows the tokens (a Joomla article, a
module that prepares its content, a product's, a category's or a manufacturer's text, a page section's body). It is
offered to a user who may open its modal: Joomla's access to Alfa Commerce (`core.manage`) and Alfa Commerce's
permission to view products (`alfa.items.view`), the permission the modal's own screen asks. The link to the
categories shows to a user who may view them (`alfa.categories.view`). An editor that hides buttons by name hides this
one as `alfaitems`.

## Files

| File | What it is for |
|-|-|
| `alfaitems.xml` | The manifest: group `editors-xtd`, element `alfaitems`, the namespace, the files and the languages. |
| `services/provider.php` | The service provider Joomla calls to build the plugin, with its parameters and the application. |
| `src/Extension/Alfaitems.php` | The plugin: decides whether the user gets the button, and builds it. |
| `language/en-GB/plg_editors-xtd_alfaitems.ini` | The English name, description and button text. |
| `language/en-GB/plg_editors-xtd_alfaitems.sys.ini` | The name and description, for the extension lists and the installer. |

The modals are the component's, not this plugin's:

| File | What it is for |
|-|-|
| `administrator/components/com_alfa/src/Helper/EditorModals.php` | The modals' addresses: the editor travels with every step. |
| `administrator/components/com_alfa/tmpl/items/modal.php` | The products; each name carries `data-content-select` and `data-html="{alfaitem ID}"`. |
| `administrator/components/com_alfa/tmpl/categories/modal.php` | The categories; each name carries `data-html="{alfacategory ID}"`. |

## How a click travels

1. Joomla asks every `editors-xtd` plugin for its buttons (`onEditorButtonsSetup`). `button()` answers with a button
   of action `modal` and the products modal's address, or with nothing.
2. Pressing the button, Joomla's editor script opens the address in a dialog and puts the editor's id in it.
3. The products are the products screen in the layout `modal`: the search (by name or SKU), the filters, the ordering
   and the pages are the screen's, kept apart from the full screen's by `modal=1`. Choose a category instead opens the
   categories screen in its layout `modal`, and Choose a product instead goes back.
4. Clicking a name, Joomla's `modal-content-select` script sends the row's `data-html` to the page, and the editor puts
   it where the cursor is and closes the dialog.

## Changing it

- Another look for a list: override the component's layout in the administrator template,
  `administrator/templates/<template>/html/com_alfa/items/modal.php` or `.../categories/modal.php`.
