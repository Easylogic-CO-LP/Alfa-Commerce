# plg_editors-xtd_alfafields

The editor button **Product field**. It opens a modal that lists the shop's specification fields (the informational
item fields), with their names and keys, a search box and pages. Choosing a field puts its token where the editor's
cursor is. The content plugin `plg_content_alfafields` then shows that token as a product's values of the field.

Which product the token names follows the text the editor writes:

| Text | The token | The modal |
|-|-|-|
| A product's own texts (`option=com_alfa&view=item`) | `{alfafield colour}`: the page's product. | A column with this product's saved values of each field. |
| A section's body (Product data > Sections, `option=com_alfa&view=pagesection`) | `{alfafield colour}`: the product of each page the section is drawn on. | A button to name one product instead, which then gives `{alfafield colour item=12}`. |
| A category's or a manufacturer's description, a Joomla article | `{alfafield colour item=12}`: the product chosen, by its number. | The products first; then the fields, with a column of the chosen product's values. |

The product is named by its id, which never changes; the modal shows names and SKUs, so nobody needs to remember an id.
A field's key never changes either: it is read only from the field's first save on, so a token keeps working.

It works as Joomla's own Fields button does: this plugin only builds the button, and the modals are screens of the
component in `tmpl=component`, whose rows send the token to the editor through Joomla's `modal-content-select` script.
No script of its own and no markup built in a script.

## Where the button is offered

In the administrator, on the screens whose texts run the content plugins:

| Screen | Texts |
|-|-|
| A product (`option=com_alfa&view=item`) | Its short description, description and sections; its other editors show the button too. |
| A section (Product data > Sections, `option=com_alfa&view=pagesection`) | Its body, shown on the product pages it applies to. |
| A category (`option=com_alfa&view=category`) | Its description, shown on its page. |
| A manufacturer (`option=com_alfa&view=manufacturer`) | Its description, shown on its page. |
| A Joomla article (`option=com_content&view=article`) | The article's text. |

It is offered to a user who may open its modals: Joomla's access to Alfa Commerce (`core.manage`) and Alfa Commerce's
permission to view item fields (`alfa.itemfields.view`), and in a text of no product the permission to view products
(`alfa.items.view`) too, the permissions the modals' own screens ask. An editor that hides buttons by name hides this
one as `alfafields`.

## Files

| File | What it is for |
|-|-|
| `alfafields.xml` | The manifest: group `editors-xtd`, element `alfafields`, the namespace, the files and the languages. |
| `services/provider.php` | The service provider Joomla calls to build the plugin, with its parameters and the application. |
| `src/Extension/Alfafields.php` | The plugin: decides whether the screen and the user get the button, and which modal it opens. |
| `language/en-GB/plg_editors-xtd_alfafields.ini` | The English name, description and button text. |
| `language/en-GB/plg_editors-xtd_alfafields.sys.ini` | The name and description, for the extension lists and the installer. |

The modals are the component's, not this plugin's:

| File | What it is for |
|-|-|
| `administrator/components/com_alfa/src/Helper/EditorModals.php` | The modals' addresses: the editor and the text's screen travel with every step. |
| `administrator/components/com_alfa/tmpl/itemfields/modal.php` | The list of fields; each name is a button carrying `data-content-select` and `data-html` with the token. |
| `administrator/components/com_alfa/src/View/Itemfields/HtmlView.php` | Decides what the token names (`prepareModal()`) and builds it (`fieldToken()`). |
| `administrator/components/com_alfa/src/Model/ItemfieldsModel.php` | Keeps the modal to the informational fields, and reads a product's values for its column (`productValues()`). |
| `administrator/components/com_alfa/tmpl/items/modal.php` | The products, in a text of no product: each name opens the fields for that product. |

## How a click travels

1. Joomla asks every `editors-xtd` plugin for its buttons (`onEditorButtonsSetup`). `button()` answers with a button
   of action `modal` and the address of the first modal for the screen, or with nothing.
2. Pressing the button, Joomla's editor script opens the address in a dialog and puts the editor's id in it.
3. In a text of no product, the dialog shows the products: the list's search finds a product by its name or SKU, and
   choosing one opens the fields for it (`item=12`).
4. The fields are the item fields screen in the layout `modal`: the search, the ordering and the pages are the
   screen's, kept apart from the full screen's by `modal=1`.
5. Clicking a field's name, Joomla's `modal-content-select` script sends the row's `data-html` to the page, and the
   editor puts it where the cursor is and closes the dialog.

## Changing it

- Another screen: add its `option.view` to `Alfafields::SCREENS`, when its texts run the content plugins.
- Another look for a list: override the component's layout in the administrator template,
  `administrator/templates/<template>/html/com_alfa/itemfields/modal.php` or `.../items/modal.php`.
