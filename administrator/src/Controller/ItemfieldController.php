<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFormPermissions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;

/**
 * Item field form controller class.
 *
 * The field's form also opens in a window over another screen (layout=modal, tmpl=component): a product's "New value"
 * button opens it there, as Joomla's own screens open a record in a modal. Joomla's form controller keeps the window's
 * layout and tmpl on every step that goes back to the form (apply, a refused save, reload); Save and Close end on the
 * window's end page, which tells the screen that opened it ({@see AlfaHelper::modalReturn()}), and so does every
 * refusal, which would otherwise draw the fields list inside the window.
 *
 * @since  2.0.0
 */
class ItemfieldController extends FormController
{
    use HasFormPermissions;

    protected $view_list = 'itemfields';

    /**
     * Open a field to edit. In a window, the address carries the form token of the page that opened it, as Joomla's
     * modal addresses do: checking a record out is a change, and an address without the token is refused.
     *
     * @param string|null $key The name of the primary key of the URL variable.
     * @param string|null $urlVar The name of the URL variable if different from the primary key.
     *
     * @return bool True when the field is checked out to the user and the form opens.
     *
     * @since  2.3.0
     */
    public function edit($key = null, $urlVar = null)
    {
        if ($this->inModal() && !$this->checkToken('get', false)) {
            $this->setMessage(Text::_('JINVALID_TOKEN_NOTICE'), 'warning');
            $this->setRedirect($this->getRedirectUrlToList());

            return false;
        }

        return parent::edit($key, $urlVar);
    }

    /**
     * Close the form. In a window, the field checked in, the window's end page tells the screen that opened it.
     *
     * @param string|null $key The name of the primary key of the URL variable.
     *
     * @return bool True when the field was checked in.
     *
     * @since  2.3.0
     */
    public function cancel($key = null)
    {
        $closed = parent::cancel($key);

        if ($closed && $this->inModal()) {
            $this->setRedirect(AlfaHelper::modalReturn(view: $this->view_item, id: RequestScalar::int($this->input, 'id'), fromTask: 'cancel'));
        }

        return $closed;
    }

    /**
     * After Save and Close in a window, the field saved and checked in: the window's end page tells the screen that
     * opened it. Apply stays on the form.
     *
     * @param BaseDatabaseModel $model The field's model.
     * @param array $validData The saved data.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function postSaveHook(BaseDatabaseModel $model, $validData = [])
    {
        if ($this->inModal() && $this->getTask() === 'save') {
            $this->setRedirect(AlfaHelper::modalReturn(view: $this->view_item, id: (int) $model->getState($this->context . '.id'), fromTask: 'save'));
        }
    }

    /**
     * Where Joomla's form controller sends a request it refuses (no permission, a record not held, a bad token) or ends:
     * the fields list, and in a window the window's end page, refused. Close and Save and Close in a window set their
     * own end page after this.
     *
     * @return string The address, routed.
     *
     * @since  2.3.0
     */
    protected function getRedirectUrlToList(): string
    {
        return $this->inModal()
            ? AlfaHelper::modalReturn(view: $this->view_item, id: RequestScalar::int($this->input, 'id'), fromTask: 'refused')
            : parent::getRedirectUrlToList();
    }

    /**
     * Whether the request is the field's form in a window, its layout read as the view reads it.
     *
     * @since  2.3.0
     */
    private function inModal(): bool
    {
        return AlfaHelper::recordLayout(layout: RequestScalar::string($this->input, 'layout')) === 'modal';
    }
}
