<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use DomainException;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * The actions of the Background screen's Outgoing notifications tab: a consumer's changes given up put back in the
 * queue or discarded, one change tried again now, a consumer paused or resumed, and finished deliveries deleted. Each a
 * POST with the form token, by staff holding alfa.tools.
 *
 * @since  2.3.0
 */
class OutboundController extends BaseController
{
    /**
     * Where every action returns to: the outgoing notifications screen.
     *
     * @since  2.3.0
     */
    private const PAGE = 'index.php?option=com_alfa&view=outbound';

    /**
     * Delete the finished deliveries checked in the list: taken, discarded, or of a plugin that takes none; a row in
     * any other state is kept and the message says so.
     *
     * @throws NotAllowed When the user may not use Tools.
     *
     * @since  2.3.0
     */
    public function delete(): void
    {
        $page = $this->page();

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken('post', false)) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN_NOTICE'), 'error');

            return;
        }

        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = array_map('intval', (array) $this->input->post->get('cid', [], 'array'));

        try {
            $result = OutboundConsumers::deleteFinished(ids: $ids);
        } catch (Throwable $e) {
            Log::add('Background (delete) on deliveries stopped with ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
            $this->setRedirect($page, Text::_('COM_ALFA_TASKS_ACTION_ERROR'), 'error');

            return;
        }

        $message = Text::plural('COM_ALFA_OUTBOUND_DELETED', $result['deleted']);

        if ($result['kept'] > 0) {
            $message .= ' ' . Text::plural('COM_ALFA_OUTBOUND_DELETE_KEPT', $result['kept']);
        }

        $this->setRedirect($page, $message, $result['kept'] > 0 ? 'warning' : 'success');
    }

    /**
     * Put the consumer's changes given up back in the queue, a batch at a time: the message says how many were put
     * back and whether more remain for the next Retry.
     *
     * @since  2.3.0
     */
    public function retry(): void
    {
        $this->act(call: static function (int $id): string {
            $result = OutboundConsumers::retryDead(id: $id);
            $message = Text::plural('COM_ALFA_OUTBOUND_RETRIED', $result['back']);

            if ($result['overtaken'] > 0) {
                $message .= ' ' . Text::plural('COM_ALFA_OUTBOUND_OVERTAKEN', $result['overtaken']);
            }

            return $result['more']
                ? $message . ' ' . Text::sprintf('COM_ALFA_OUTBOUND_RETRY_MORE', OutboundConsumers::RETRY_BATCH)
                : $message;
        });
    }

    /**
     * Try one change again now, from its row in the list or in a webhook's Deliveries tab (which posts its webhook_id,
     * and is answered in its own frame): a change given up is put back in the queue, one waiting out a backoff is made
     * due now ({@see OutboundConsumers::retryRow()}).
     *
     * @since  2.3.0
     */
    public function retryRow(): void
    {
        $frame = RequestScalar::int($this->input->post, 'webhook_id');

        $this->act(
            call: static function (int $rowId): array {
                $outcome = OutboundConsumers::retryRow(rowId: $rowId)['outcome'];

                return [Text::sprintf(match ($outcome) {
                    OutboundConsumers::ROW_BACK => 'COM_ALFA_OUTBOUND_ROW_BACK',
                    OutboundConsumers::ROW_OVERTAKEN => 'COM_ALFA_OUTBOUND_ROW_OVERTAKEN',
                    OutboundConsumers::ROW_DUE => 'COM_ALFA_OUTBOUND_ROW_DUE',
                    default => 'COM_ALFA_OUTBOUND_ROW_NOT_WAITING',
                }, $rowId), $outcome === OutboundConsumers::ROW_NOT_WAITING ? 'warning' : 'success'];
            },
            field: 'row',
            page: $frame > 0 ? Route::_('index.php?option=com_alfa&view=webhookdeliveries&tmpl=component&modal=1&webhook_id=' . $frame, false) : null,
            gone: 'COM_ALFA_OUTBOUND_ROW_GONE',
        );
    }

    /**
     * Discard the consumer's changes given up.
     *
     * @since  2.3.0
     */
    public function discard(): void
    {
        $this->act(call: static fn (int $id): string => Text::plural('COM_ALFA_OUTBOUND_DISCARDED', OutboundConsumers::discardDead(id: $id)));
    }

    /**
     * Pause the consumer.
     *
     * @since  2.3.0
     */
    public function pause(): void
    {
        $this->act(call: static function (int $id): string {
            OutboundConsumers::setDelivering(id: $id, delivering: false);

            return Text::_('COM_ALFA_OUTBOUND_PAUSED_DONE');
        });
    }

    /**
     * Resume the consumer.
     *
     * @since  2.3.0
     */
    public function resume(): void
    {
        $this->act(call: static function (int $id): string {
            OutboundConsumers::setDelivering(id: $id, delivering: true);

            return Text::_('COM_ALFA_OUTBOUND_RESUMED_DONE');
        });
    }

    /**
     * One action: the token and the permission checked, the id read, the outcome said on the Background screen (or
     * on the page given).
     *
     * @param callable(int): (string|array{0: string, 1: string}) $call The action, given the id: the message, or the
     *                                                                  message and its type.
     * @param string $field The posted field that names the id: the consumer's, or a delivery row's.
     * @param string|null $page Where the outcome is said; null for the Background screen.
     * @param string $gone What is said when the record named no longer exists.
     *
     * @since  2.3.0
     */
    private function act(callable $call, string $field = 'id', ?string $page = null, string $gone = 'COM_ALFA_OUTBOUND_GONE'): void
    {
        $page ??= $this->page();

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken('post', false)) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN_NOTICE'), 'error');

            return;
        }

        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $id = RequestScalar::int($this->input->post, $field);

        try {
            [$message, $type] = (array) $call($id) + [1 => 'success'];
            $this->setRedirect($page, $message, $type);
        } catch (DomainException) {
            $this->setRedirect($page, Text::_($gone), 'warning');
        } catch (Throwable $e) {
            Log::add('Background (' . $this->getTask() . ') on ' . ($field === 'row' ? 'delivery row' : 'consumer') . ' #' . $id . ' stopped with ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
            $this->setRedirect($page, Text::_('COM_ALFA_TASKS_ACTION_ERROR'), 'error');
        }
    }

    /**
     * The screen an action returns to, with the page the screen was opened from when the action's form carried it
     * on, so the screen's way back stays.
     *
     * @since  2.3.0
     */
    private function page(): string
    {
        $return = AlfaHelper::returnAddress($this->input);

        return Route::_(self::PAGE . ($return === '' ? '' : '&return=' . rawurlencode(base64_encode($return))), false);
    }
}
