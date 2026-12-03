<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\DatabaseInterface;

/**
 * The Discounts controller
 *
 * @since  1.0.0
 */
class DiscountsController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'discounts';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'discounts';

    /**
     * Relations the admin model clears when the key is absent from a PATCH.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [
            'categories',
            'manufacturers',
            'items',
            'places',
            'users',
            'usergroups',
            'excluded_items',
            'excluded_categories',
        ];
    }

    /**
     * The tasks of the discounts and what each asks: the rule's reach read, Discounts: View; Check again, Discounts:
     * Edit, as the form's button asks it.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return ['reach' => ['view'], 'checkReach' => ['edit']] + $this->crudTaskActions();
    }

    /**
     * GET v1/alfa/discounts/:id/reach: the rule's reach, as its form's Reach card shows it: how many published products
     * it reaches now (counted up to DiscountReach::DISPLAY_BOUND, more true past it), its standing (published, where its
     * period stands), and its last check (null when it was never checked): the products of its manufacturers its
     * categories leave out, the products of its scope it never reaches, the rules it stacks with, and when it was made.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function reach()
    {
        [$id, $reach] = $this->requireRule();

        return $this->answer(data: [
            'id' => $id,
            'reached' => $reach->reached(discountId: $id),
            'standing' => $reach->standing(discountId: $id),
            'check' => self::shownCheck(check: $reach->stored(discountId: $id)),
        ]);
    }

    /**
     * POST v1/alfa/discounts/:id/reach: the Reach card's Check again, through the code the card asks
     * (DiscountReach::checkAgain()): 200 with the check when it is done now; 202 Accepted while the rule's background
     * job works on it, with Location (the job, v1/alfa/tasks/{id}) and Retry-After, meta.reach {job_id, percent}; asked
     * again, the job is stepped once more, and the answer is 200 once it is done.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function checkReach()
    {
        [$id, $reach] = $this->requireRule();

        try {
            $answer = $reach->checkAgain(discountId: $id);
        } catch (\RuntimeException $e) {
            \Joomla\CMS\Log\Log::add('Discount #' . $id . ': the reach check could not be done: ' . $e::class . ': ' . ErrorText::of($e), \Joomla\CMS\Log\Log::WARNING, 'com_alfa');

            throw new Save(Text::_('COM_ALFA_DISCOUNT_REACH_FAILED'), 409, $e);
        }

        if ($answer['state'] === 'done') {
            return $this->answer(data: ['id' => $id, 'reached' => $reach->reached(discountId: $id), 'standing' => $reach->standing(discountId: $id), 'check' => self::shownCheck(check: $answer['reach'])]);
        }

        ApiDocument::of($this->app->getDocument())->addMeta('reach', ['state' => 'working', 'job_id' => $answer['job_id'], 'percent' => $answer['percent']]);
        // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx.
        $this->app->setHeader('Location', TaskDocument::path(id: (int) $answer['job_id']), true);
        $this->app->setHeader('Retry-After', (string) max(1, (int) $answer['retry_after']), true);
        $this->app->setHeader('status', '202', true);

        return $this;
    }

    /**
     * A stored check as a read gives it: the screen's address of the products it leaves out is the screen's own.
     *
     * @param array|null $check The check.
     *
     * @since  2.3.0
     */
    private static function shownCheck(?array $check): ?array
    {
        if ($check === null) {
            return null;
        }

        unset($check['outside_url']);

        return $check;
    }

    /**
     * The rule the route names and its reach; 404 when there is no such rule.
     *
     * @return array{0: int, 1: DiscountReach}
     *
     * @throws ResourceNotFound When there is none (404).
     *
     * @since  2.3.0
     */
    private function requireRule(): array
    {
        $id = $this->routeId(name: 'id');
        $reach = new DiscountReach(db: Factory::getContainer()->get(DatabaseInterface::class));

        if ($id <= 0 || $reach->standing(discountId: $id) === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return [$id, $reach];
    }

    /**
     * Discounts list view amended to add filtering of data
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }

    /**
     * A discount is deleted from the trash only, as the administrator's list of discounts deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
