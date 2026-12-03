/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The action of the Alfa Commerce editor button (EditorButtons::ACTION), on the page of the editor. Before the window
 * opens it keeps, for that editor, the words selected in the editor, so a link the window makes is prefilled with them,
 * and clears what an earlier opening of the window chose (the ticked categories). Then it opens the window exactly as
 * Joomla's own modal action does, which also puts what the window sends where the editor's cursor is.
 *
 * What it keeps is read by the window (editor-window.js) from the browser's session storage, under
 * "alfa-editor-window:" and the editor's id.
 */
import { JoomlaEditorButton } from 'editor-api';

JoomlaEditorButton.registerAction('alfacommerce', (editor, options) => {
    let selection = '';

    try {
        selection = String(editor.getSelection() || '');
    } catch (error) {
        selection = '';
    }

    try {
        window.sessionStorage.setItem('alfa-editor-window:' + editor.getId(), JSON.stringify({ selection: selection.trim() }));
    } catch (error) {
        // A browser that keeps nothing: the window's links start from the name instead.
    }

    return JoomlaEditorButton.getActionHandler('modal')(editor, options);
});
