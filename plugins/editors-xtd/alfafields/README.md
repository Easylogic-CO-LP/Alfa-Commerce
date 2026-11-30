# plg_editors-xtd_alfafields

The editor button **Product field**. It opens a modal that lists the shop's specification fields (the informational
item fields), with their names and keys, a search box and pages. Choosing a field puts `{alfafield key}` where the
editor's cursor is. The content plugin `plg_content_alfafields` then shows that token as the product's values of the
field: on a product's page the page's product, elsewhere the product named with `item=`, for example
`{alfafield colour item=12}`.

It works as Joomla's own Fields button does: this plugin only builds the button, and the modal is a screen of the
component in `tmpl=component`, whose rows send the token to the editor through Joomla's `modal-content-select` script.
No script of its own and no markup built in a script.

## Where the button is offered

In the administrator, on the screens whose texts run the content plugins:

| Screen | Texts |
|-|-|
| A product (`option=com_alfa&view=item`) | Its short description, description and page sections; its other editors show the button too. |
| A page section (`option=com_alfa&view=pagesection`) | Its body, shown on the product pages it applies to: a token without `item=` shows the page's product. |
| A category (`option=com_alfa&view=category`) | Its description, shown on its page; a token there needs `item=`. |
| A manufacturer (`option=com_alfa&view=manufacturer`) | Its description, shown on its page; a token there needs `item=`. |
| A Joomla article (`option=com_content&view=article`) | The article's text; a token there needs `item=`. |

It is offered to a user who may open the modal: Joomla's access to Alfa Commerce (`core.manage`) and Alfa Commerce's
permission to view item fields (`alfa.itemfields.view`), the same permissions the modal's screen asks. An editor that
hides buttons by name hides this one as `alfafields`.

## Files

| File | What it is for |
|-|-|
| `alfafields.xml` | The manifest: group `editors-xtd`, element `alfafields`, the namespace, the files and the languages. |
| `services/provider.php` | The service provider Joomla calls to build the plugin, with its parameters and the application. |
| `src/Extension/Alfafields.php` | The plugin: decides whether the screen and the user get the button, and builds it. |
| `language/en-GB/plg_editors-xtd_alfafields.ini` | The English name, description and button text. |
| `language/en-GB/plg_editors-xtd_alfafields.sys.ini` | The name and description, for the extension lists and the installer. |

The modal is the component's, not this plugin's:

| File | What it is for |
|-|-|
| `administrator/components/com_alfa/tmpl/itemfields/modal.php` | The list of fields; each name is a button carrying `data-content-select` and `data-html="{alfafield key}"`. |
| `administrator/components/com_alfa/src/Model/ItemfieldsModel.php` | Keeps the modal (`layout=modal`, `modal=1`) to the informational fields. |
| `administrator/components/com_alfa/src/View/Itemfields/HtmlView.php` | Draws the modal without a toolbar and without the Informational filter. |

## How a click travels

1. Joomla asks every `editors-xtd` plugin for its buttons (`onEditorButtonsSetup`). `button()` answers with a button
   of action `modal` and the modal's address, or with nothing.
2. Pressing the button, Joomla's editor script opens the address in a dialog and puts the editor's id in it.
3. The modal is the item fields screen in the layout `modal`: the search, the ordering and the pages are the screen's,
   kept apart from the full screen's by `modal=1`.
4. Clicking a field's name, Joomla's `modal-content-select` script sends the row's `data-html` to the page, and the
   editor puts it where the cursor is and closes the dialog.

## Changing it

- Another screen: add its `option.view` to `Alfafields::SCREENS`, when its texts run the content plugins.
- Another look for the list: override the component's layout in the administrator template,
  `administrator/templates/<template>/html/com_alfa/itemfields/modal.php`.
