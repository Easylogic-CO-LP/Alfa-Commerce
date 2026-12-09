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
use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrialVisitor;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountTrial;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Shipment controller class.
 *
 * @since  1.0.0
 */
class DiscountController extends FormController
{
    use HasFormPermissions;
    use HasFailedCopyRedirect;
    use JsonRefusalTrait;

    protected $view_list = 'discounts';

    /**
     * The reach check of a saved rule, asked for by the form's Reach button (Check again), as JSON. The estimate decides
     * (DiscountReach::estimate()): within the threshold the check is done now and the answer is {state: done, html};
     * above it the rule's job is queued, due now, and stepped here the way the Background screen steps a job (one tick
     * on it), the answer {state: working, percent, retry_after} until it ends, then {state: done, html} from the stored
     * check. A POST with the form token, by a user who may edit discounts.
     *
     * @since  2.3.0
     */
    public function reach(): void
    {
        $this->requireToken('post', postOnly: true);
        $this->requirePermission(AlfaHelper::can(section: 'discounts', action: 'edit'));

        $this->app->setHeader('Content-Type', 'application/json', true);

        $id = RequestScalar::int($this->input->post, 'id');
        $reach = new DiscountReach(db: Factory::getContainer()->get(DatabaseInterface::class));
        $counts = static fn (array $result): string => LayoutHelper::render(
            'discount.reach_counts',
            ['reach' => $result],
            null,
            ['component' => 'com_alfa', 'client' => 1],
        );

        try {
            // Done now, or its job stepped once and answered as it stands (DiscountReach::checkAgain(), the code the
            // REST API's reach route asks too).
            $answer = $reach->checkAgain(discountId: $id);

            echo new JsonResponse($answer['state'] === 'done'
                ? ['state' => 'done', 'html' => $counts($answer['reach'])]
                : ['state' => 'working', 'percent' => $answer['percent'], 'retry_after' => $answer['retry_after']]);
            $this->app->close();
        } catch (Throwable $e) {
            Log::add('Discount #' . $id . ': the reach check could not be done: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_DISCOUNT_REACH_FAILED'), true);
            $this->app->close();
        }
    }

    /**
     * Try on a product: whether the saved rule lowers one product's price now, for a visitor who is not logged in or a
     * customer of one user group, and if not, why (DiscountTrial). The rule is the saved one (id); the product
     * (jform[trial_item]), the visitor (jform[trial_visitor], a user group, 0 for one not logged in) and the language
     * (jform[trial_language], el_gr; the shop's default when none is posted) are the trial's own and never saved. A
     * POST with the form token, by a user who may edit discounts. Answers JSON {trial}, the answer as markup (the
     * layout discount.trial).
     *
     *
     * @since  2.3.0
     */
    public function trial(): void
    {
        $this->requireToken('post', postOnly: true);
        $this->requirePermission(AlfaHelper::can(section: 'discounts', action: 'edit'));

        $this->app->setHeader('Content-Type', 'application/json', true);

        $id = RequestScalar::int($this->input->post, 'id');
        $posted = (array) $this->input->post->get('jform', [], 'array');
        $itemId = (int) ($posted['trial_item'] ?? 0);
        $groupId = (int) ($posted['trial_visitor'] ?? 0);

        if ($itemId <= 0) {
            echo new JsonResponse(null, Text::_('COM_ALFA_DISCOUNT_TRIAL_PICK_PRODUCT'), true);
            $this->app->close();
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $visitor = SectionTrialVisitor::of(db: $db, groupId: $groupId);

            if ($visitor === null) {
                echo new JsonResponse(null, Text::_('COM_ALFA_PAGESECTION_TRIAL_NO_GROUP'), true);
                $this->app->close();
            }

            $visitorName = $groupId > 0
                ? (string) $db->setQuery($db->getQuery(true)->select($db->quoteName('title'))->from($db->quoteName('#__usergroups'))->where($db->quoteName('id') . ' = ' . $groupId))->loadResult()
                : Text::_('COM_ALFA_PAGESECTION_TRIAL_GUEST');

            echo new JsonResponse([
                'trial' => LayoutHelper::render(
                    'discount.trial',
                    DiscountTrial::run(db: $db, discountId: $id, itemId: $itemId, visitor: $visitor, visitorName: $visitorName, language: SectionTrial::language(posted: (string) ($posted['trial_language'] ?? ''))),
                    null,
                    ['component' => 'com_alfa', 'client' => 1],
                ),
            ]);
        } catch (Throwable $e) {
            Log::add('Discount #' . $id . ': Try on a product could not answer: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_DISCOUNT_TRIAL_FAILED'), true);
        }

        $this->app->close();
    }

    /**
     * A product row's variant cell (AJAX) for the product picked in it: the cell DiscountVariantField draws for that
     * product under the row's control (jform[items][items<n>] or jform[excluded_items][excluded_items<n>]), answered as
     * JSON {html}. A GET carrying the form token, for staff who may add or edit discounts (the form is either); a bad
     * token or a missing permission answers 403, a control of any other shape 400.
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  2.3.0
     */
    public function variantCell(): void
    {
        $this->requireToken('get');

        $user = $this->app->getIdentity();

        $this->requirePermission(AlfaHelper::can(section: 'discounts', action: 'create', user: $user) || AlfaHelper::can(section: 'discounts', action: 'edit', user: $user));

        try {
            $control = (string) $this->input->getString('control', '');

            if (!preg_match('/^jform\[(items|excluded_items)\]\[\1\d+\]$/', $control)) {
                throw new RuntimeException(Text::_('JGLOBAL_VALIDATION_FORM_FAILED'), 400);
            }

            // The row's own form, bound to the product picked: its variant cell is drawn as the list draws it.
            $row = new Form('com_alfa.discount_item', ['control' => $control]);
            $row->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/discount_item.xml');
            $row->bind(['item_id' => RequestScalar::int($this->input, 'item_id')]);

            echo new JsonResponse(['html' => $row->getInput('combination_id')]);
        } catch (Throwable $e) {
            $this->app->setHeader('status', (int) $e->getCode() === 400 ? '400' : '500', true);
            echo new JsonResponse($e);
        }

        $this->app->close();
    }
}
