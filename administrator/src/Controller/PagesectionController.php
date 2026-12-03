<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFailedCopyRedirect;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFormPermissions;
use Alfa\Component\Alfa\Administrator\Field\SectionreachField;
use Alfa\Component\Alfa\Administrator\Field\SectionvariablesField;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Throwable;

/**
 * Page section controller class: one of the shop's page sections, edited.
 *
 * @since  2.3.0
 */
class PagesectionController extends FormController
{
    use HasFormPermissions;
    use HasFailedCopyRedirect;

    protected $view_list = 'pagesections';

    /**
     * The parts of the section's form that follow its categories, drawn again for the categories the form holds now,
     * before anything is saved: the fields of the Variables panel (the layout pagesection.variables_fields) and the
     * products the section reaches (the layout pagesection.reach). Answers JSON {fields, reach}, the two as markup.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function variables(): void
    {
        $this->app->setHeader('Content-Type', 'application/json', true);

        if (strtoupper($this->input->getMethod()) !== 'POST' || !Session::checkToken('post')) {
            echo new JsonResponse(null, Text::_('JINVALID_TOKEN_NOTICE'), true);
            $this->app->close();
        }

        if (!AlfaHelper::can(section: 'pagesections', action: 'edit') && !AlfaHelper::can(section: 'pagesections', action: 'create')) {
            echo new JsonResponse(null, Text::_('JERROR_ALERTNOAUTHOR'), true);
            $this->app->close();
        }

        $form = (array) $this->input->post->get('jform', [], 'array');
        $categories = array_map('intval', (array) ($form['categories'] ?? []));
        $withSubcategories = (string) ($form['with_subcategories'] ?? '1') !== '0';
        $options = ['component' => 'com_alfa', 'client' => 1];

        try {
            echo new JsonResponse([
                'fields' => LayoutHelper::render('pagesection.variables_fields', SectionvariablesField::fieldsData(categories: $categories, withSubcategories: $withSubcategories), null, $options),
                'reach' => LayoutHelper::render('pagesection.reach', SectionreachField::reachData(
                    id: RequestScalar::int($this->input->post, 'id'),
                    categories: $categories,
                    withSubcategories: $withSubcategories,
                    excluded: array_map('intval', (array) ($form['excluded_categories'] ?? [])),
                ), null, $options),
            ]);
        } catch (Throwable $e) {
            Log::add('Page section: the variables and the reach could not be drawn again: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED'), true);
        }

        $this->app->close();
    }
}
