<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Registration;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Model\RegistrationModel;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

/**
 * Registration view for com_alfa.
 *
 * @since  1.0.1
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The page's class on the wrapper.
     * @since  2.3.0
     */
    protected string $pageClass = 'registration';

    /**
     * @var \Joomla\CMS\Form\Form
     */
    protected $form;

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $params;

    /**
     * @inheritDoc
     *
     * @param string|null $tpl Template name.
     *
     * @return void
     *
     * @throws Exception
     */
    public function display($tpl = null)
    {
        $app = WebApp::of(Factory::getApplication());

        $this->params = PageParams::of($app);

        // Alternative main layout: only the default is swappable; explicit request
        // layouts (the "complete" redirect target) always win.
        if ($this->getLayout() === 'default' && ($layout = $this->params->get('registration_layout'))) {
            $this->setLayout($layout);
        }

        if ($this->getLayout() === 'complete') {
            $this->pageClass = 'registration-complete';
        }

        $model = Models::of($this->getModel(), RegistrationModel::class);

        $savedData = $app->getUserState('com_alfa.registration.data', []);

        // What a refused registration typed re-fills this one page (the one that shows the refusal), then is cleared.
        // The page is this visitor's own at the address every visitor opens to register: never stored in Joomla's page
        // cache.
        if (!empty($savedData)) {
            $app->setUserState('com_alfa.registration.data', null);
            PageCache::excludeResponse();
        }

        $this->form = $model->getForm($savedData, !empty($savedData));

        if (!$this->form) {
            throw new Exception($model->getError(), 500);
        }

        // Check for errors.
        if (count($errors = $model->getErrors())) {
            throw new Exception(implode("\n", $errors));
        }

        $this->setDocumentTitle(Text::_('COM_ALFA_REGISTRATION_PAGE_TITLE'));

        parent::display($tpl);
    }
}
