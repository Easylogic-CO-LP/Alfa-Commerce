<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Userinfo;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Model\UserinfoModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\Registry\Registry;

/**
 * User-info view: list + add/edit form for the current customer's rows.
 *
 * @since  1.0.1
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The page's class on the wrapper.
     * @since  2.3.0
     */
    protected string $pageClass = 'userinfo';

    /** @var object[] */
    protected $rows = [];

    /** @var \Joomla\CMS\Form\Form */
    protected $form;

    /** @var int Row currently being edited (0 = new). */
    protected $editId = 0;

    /**
     * The page's options: the menu item's, then the component's.
     *
     * @since  2.3.0
     */
    public ?Registry $params = null;

    /**
     * @inheritDoc
     */
    public function display($tpl = null)
    {
        $app = WebApp::of(Factory::getApplication());
        $user = $app->getIdentity();

        if (!$user || $user->guest) {
            $app->enqueueMessage(Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'), 'error');
            $app->redirect(Route::_('index.php?option=com_users&view=login', false));

            return;
        }

        $this->params = PageParams::of($app);

        // Alternative main layout: explicit menu/request layout wins, otherwise the
        // menu-merged params (menu item, then global config) decide.
        if ($this->getLayout() === 'default' && ($layout = $this->params->get('userinfo_layout'))) {
            $this->setLayout($layout);
        }

        $model = Models::of($this->getModel(), UserinfoModel::class);
        $this->rows = $model->getRows();
        $this->form = $model->getForm();
        $this->editId = RequestScalar::int($app->getInput(), 'id', 0);

        $this->setDocumentTitle(Text::_('COM_ALFA_USERINFO_PAGE_TITLE'));

        parent::display($tpl);
    }
}
