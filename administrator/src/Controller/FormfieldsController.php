<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\AnswersListTasks;
use Alfa\Component\Alfa\Administrator\Controller\Traits\UnlocksRows;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * Items list controller class.
 *
 * @since  1.0.0
 */
class FormfieldsController extends AdminController
{
    use AnswersListTasks;
    use UnlocksRows;

    /**
     * Set where a field shows in ONE section, straight from the list.
     *
     * The three sections are the question a merchant actually asks of this
     * screen ("is the phone asked at checkout?"), so it is answered where the
     * fields are listed instead of inside each editor. One click moves one
     * section one step: hidden -> optional -> required -> hidden.
     *
     *
     * @since  2.0.0
     */
    public function setVisibility(): void
    {
        $this->checkToken('get');

        if (!AlfaHelper::can(section: 'formfields', action: 'edit.state', user: $this->app->getIdentity())) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_('index.php?option=com_alfa&view=formfields' . $this->getRedirectToListAppend(), false));

            return;
        }

        $id = RequestScalar::int($this->input, 'id');
        $section = RequestScalar::cmd($this->input, 'section');
        $level = RequestScalar::int($this->input, 'level');

        try {
            $model = $this->getModel();
            $applied = $model->setVisibility(id: $id, section: $section, level: $level);
            $this->setMessage($model->visibilitySentence(id: $id, section: $section, level: $applied));
        } catch (RefusedException $e) {
            $this->setMessage($e->refusal->markup(), 'error');
        } catch (Throwable $e) {
            Log::add('Form field #' . $id . ': its visibility could not be set: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            $this->setMessage(Text::_('COM_ALFA_FORMFIELD_VISIBILITY_FAILED'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_alfa&view=formfields' . $this->getRedirectToListAppend(), false));
    }

    /**
     * Proxy for getModel.
     *
     * @param string $name Optional. Model name
     * @param string $prefix Optional. Class prefix
     * @param array $config Optional. Configuration array for model
     *
     * @return object The Model
     *
     * @since  1.0.0
     */
    public function getModel($name = 'Formfield', $prefix = 'Administrator', $config = ['ignore_request' => true]): object
    {
        return parent::getModel($name, $prefix, $config);
    }
}
