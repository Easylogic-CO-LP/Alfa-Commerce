<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Joomla\CMS\Factory;

/**
 * Display Component Controller
 *
 * @since  1.0.0
 */
class DisplayController extends \Joomla\CMS\MVC\Controller\BaseController
{
    /**
     * Method to display a view.
     *
     * @param bool $cachable If true, the view output will be cached.
     * @param bool $urlparams An array of safe URL parameters and their variable types, for valid values see {@link InputFilter::clean()}.
     *
     * @return \Joomla\CMS\MVC\Controller\BaseController This object to support chaining.
     *
     * @since  1.0.0
     */
    public function display($cachable = false, $urlparams = false)
    {
        $view = RequestScalar::cmd($this->input, 'view', 'manufacturers');
        $view = $view == 'featured' ? 'manufacturers' : $view;
        $this->input->set('view', $view);

        parent::display($cachable, $urlparams);

        return $this;
    }
}
