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
use Alfa\Component\Alfa\Administrator\Field\SectionchecksField;
use Alfa\Component\Alfa\Administrator\Field\SectionreachField;
use Alfa\Component\Alfa\Administrator\Field\SectionvariablesField;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\PagesectionModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrialVisitor;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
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
     * The parts of the section's form that follow its categories, its placement and its text, drawn again as the form
     * holds them now, before anything is saved: the fields of the Variables panel (the layout
     * pagesection.variables_fields), the products the section reaches (the layout pagesection.reach) and what the
     * product pages would leave out of it (the layout pagesection.checks, from the posted placement and the editors'
     * texts, jform[body_<language>]). Answers JSON {fields, reach, checks}, the three as markup.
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
                'checks' => LayoutHelper::render('pagesection.checks', SectionchecksField::checksData(
                    placement: (string) ($form['placement'] ?? ''),
                    texts: array_values(array_filter($form, static fn (mixed $value, mixed $name): bool => \is_string($value) && str_starts_with((string) $name, 'body_'), ARRAY_FILTER_USE_BOTH)),
                ), null, $options),
            ]);
        } catch (Throwable $e) {
            Log::add('Page section: the variables, the reach and the checks could not be drawn again: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED'), true);
        }

        $this->app->close();
    }

    /**
     * Try on a product: whether a product's page shows the section as its form holds it, before anything is saved, to
     * a visitor who is not logged in or to a customer of one user group, and why not; and which of the methods its text
     * names the page shows ({@see SectionTrial}). The posted section is filtered as a save filters it (its dates come
     * out in UTC); the product (jform[trial_item]) and the visitor (jform[trial_visitor], a user group, 0 for one not
     * logged in) are the trial's own and never saved. The language is the editor tab's that was open when the trial
     * was opened (trial_language, el_gr), the shop's default when none is posted. Answers JSON {trial}, the answer as
     * markup (the layout pagesection.trial).
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function trial(): void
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

        $posted = (array) $this->input->post->get('jform', [], 'array');
        $itemId = (int) ($posted['trial_item'] ?? 0);
        $groupId = (int) ($posted['trial_visitor'] ?? 0);
        $language = SectionTrial::language(posted: $this->input->post->getString('trial_language', ''));

        if ($itemId <= 0) {
            echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_TRIAL_PICK_PRODUCT'), true);
            $this->app->close();
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $visitor = SectionTrialVisitor::of(db: $db, groupId: $groupId);

            if ($visitor === null) {
                echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_TRIAL_NO_GROUP'), true);
                $this->app->close();
            }

            // The section as a save would read it: the form's filter, then the texts per language it does not declare.
            $model = $this->getModel();
            $form = $model instanceof PagesectionModel ? $model->getForm([], false) : false;

            if (!$form instanceof Form) {
                throw new RuntimeException('The section form could not be loaded.');
            }

            $data = MultilingualHelper::mergeValidatedFormData((array) $form->filter($posted), $posted, $form);
            $visitorName = $groupId > 0
                ? (string) $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__usergroups'))->where($db->quoteName('id') . ' = ' . $groupId))->loadResult()
                : Text::_('COM_ALFA_PAGESECTION_TRIAL_GUEST');

            echo new JsonResponse([
                'trial' => LayoutHelper::render(
                    'pagesection.trial',
                    SectionTrial::run(db: $db, section: SectionTrial::sectionOf(data: $data, language: $language), itemId: $itemId, visitor: $visitor, visitorName: $visitorName, language: $language),
                    null,
                    ['component' => 'com_alfa', 'client' => 1],
                ),
            ]);
        } catch (Throwable $e) {
            Log::add('Page section: Try on a product could not answer: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_TRIAL_FAILED'), true);
        }

        $this->app->close();
    }
}
