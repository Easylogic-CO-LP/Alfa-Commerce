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
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAuditActions;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use RuntimeException;

/**
 * The audited inventory actions of the inventory audit page.
 *
 * - reconcile:   sets a product's stock figures (and its combinations') to what its stock
 *                records say, and so offers its units that were kept from sale until then for
 *                sale again. The stock records are not changed.
 * - writeOff:    sets the stock held on a stock identity kept only for order history (the
 *                product itself of a product with combinations, an archived combination, any
 *                stock identity of an archived product) to zero, as adjustments carrying the
 *                operator's reason.
 * - resolveLine: records the stock identity an order line's stock moves against when the
 *                product or combination it was sold as no longer exists, or records that a line
 *                sold on the product itself keeps moving the product's own stock; or records a
 *                correction that takes the place of the line's resolution while no stock has
 *                moved for it yet, the earlier one kept. The order line itself is never changed.
 * - prioritise:  serves an order first: its open reservations come before every other one on
 *                the stock records they stand on, with the operator's reason, and the order's
 *                stock movements still owed are tried at once. Nothing else moves stock.
 *
 * Each is an explicit operator action: a POST with the form token, by a Super User, recorded
 * under that user through the inventory service. Each runs through InventoryAuditActions, which
 * the REST API calls as well, and shows what it answers; nothing repairs, writes stock off, maps
 * an order line or serves an order out of turn on its own.
 *
 * @since  2.0.0
 */
class InventoryauditController extends BaseController
{
    /**
     * Where every audited action returns to.
     *
     * @var string
     *
     * @since  2.0.0
     */
    private const AUDIT_PAGE = 'index.php?option=com_alfa&view=inventoryaudit';

    /**
     * Repair one product's stock figures from its stock records ({@see InventoryAuditActions::repair()}): the operator
     * is told how many figures were corrected and how many units are offered for sale again.
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.0.0
     */
    public function reconcile(): void
    {
        $operator = $this->operator();
        $this->setRedirect(url: Route::_(url: self::AUDIT_PAGE, xhtml: false));
        $this->say(operator: $operator, call: fn (InventoryAuditActions $actions): array => $actions->repair(itemId: (int) RequestScalar::int($this->input->post, 'id')));
    }

    /**
     * Repair the stock figures of every product a section of the audit lists, or of the products ticked
     * ({@see InventoryAuditActions::repairAll()}). A run stopped at a refusal names the product it stopped at and how
     * many were done; a whole section, and more products than the request itself repairs, are repaired in the
     * background, and the operator is sent to the Background screen, which follows the job and shows its result.
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.3.0
     */
    public function reconcileAll(): void
    {
        $operator = $this->operator();
        $this->setRedirect(url: Route::_(url: self::AUDIT_PAGE, xhtml: false));
        $done = $this->say(
            operator: $operator,
            call: fn (InventoryAuditActions $actions): array => $actions->repairAll(
                section: (string) RequestScalar::cmd($this->input->post, 'section'),
                itemIds: array_values(array_map('intval', (array) $this->input->post->get('id', [], 'array'))),
            ),
            refused: 'warning',
            type: static fn (array $done): string => $done['stopped'] ? 'warning' : 'message',
        );

        if ($done !== null && $done['job'] !== null) {
            $this->setRedirect(url: Route::_(url: TaskStaff::progressPage(id: $done['job'], from: self::AUDIT_PAGE), xhtml: false), msg: $this->message, type: $this->messageType);
        }
    }

    /**
     * Write off the stock held on one stock identity kept only for order history, named by the posted product and
     * combination (0 for the product itself), with the reason as typed ({@see InventoryAuditActions::writeOff()}).
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.0.0
     */
    public function writeOff(): void
    {
        $operator = $this->operator();
        $this->setRedirect(url: Route::_(url: self::AUDIT_PAGE, xhtml: false));
        $this->say(operator: $operator, call: fn (InventoryAuditActions $actions): array => $actions->writeOff(
            itemId: (int) RequestScalar::int($this->input->post, 'id'),
            combinationId: (int) RequestScalar::int($this->input->post, 'combination_id'),
            reason: (string) RequestScalar::read($this->input->post, 'reason', '', 'raw'),
        ));
    }

    /**
     * Record the stock identity one order line's stock moves against, or a correction of it
     * ({@see InventoryAuditActions::resolveLine()}); the order's stock movements it queued again are tried at once, and
     * what is not applied is a warning.
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.0.0
     */
    public function resolveLine(): void
    {
        $operator = $this->operator();
        $this->setRedirect(url: Route::_(url: self::AUDIT_PAGE, xhtml: false));
        $this->say(
            operator: $operator,
            call: fn (InventoryAuditActions $actions): array => $actions->resolveLine(
                lineId: (int) RequestScalar::int($this->input->post, 'line_id'),
                action: (string) RequestScalar::cmd($this->input->post, 'action'),
                combinationId: (int) RequestScalar::int($this->input->post, 'combination_id'),
                reason: (string) RequestScalar::read($this->input->post, 'reason', '', 'raw'),
                supersedes: (int) RequestScalar::int($this->input->post, 'supersedes'),
            ),
            type: static fn (array $done): string => $done['applied'] < $done['queued'] ? 'warning' : 'message',
        );
    }

    /**
     * Serve one order first on the stock records its open reservations stand on, with the reason as typed
     * ({@see InventoryAuditActions::serveFirst()}); its stock movements still owed are tried at once, and what is not
     * applied is a warning.
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.0.0
     */
    public function prioritise(): void
    {
        $operator = $this->operator();
        $this->setRedirect(url: Route::_(url: self::AUDIT_PAGE, xhtml: false));
        $this->say(
            operator: $operator,
            call: fn (InventoryAuditActions $actions): array => $actions->serveFirst(
                orderId: (int) RequestScalar::int($this->input->post, 'order_id'),
                reason: (string) RequestScalar::read($this->input->post, 'reason', '', 'raw'),
            ),
            type: static fn (array $done): string => $done['applied'] < $done['owed'] ? 'warning' : 'message',
        );
    }

    /**
     * Queue the stock check, due now, and go back to the page, which follows the job while it is open
     * ({@see InventoryAuditActions::checkAgain()}). A second ask while one waits joins it, and one while it runs has it
     * check once more from the start when it ends: there is one check at a time. A POST with the form token, by a
     * Super User.
     *
     * @throws NotAllowed Without a POST, the form token or Super User rights.
     *
     * @since  2.3.0
     */
    public function recheck(): void
    {
        $this->operator();
        // Back to the page it was pressed on (its return), the stock check by default.
        $this->setRedirect(url: Route::_(url: AlfaHelper::returnAddress(input: $this->input) ?: self::AUDIT_PAGE, xhtml: false));
        $queued = InventoryAuditActions::checkAgain();

        if ($queued === null) {
            $this->setMessage(text: Text::_('COM_ALFA_STOCK_AUDIT_RECHECK_FAILED'), type: 'error');

            return;
        }

        $this->setMessage(text: Text::_($queued->joined ? 'COM_ALFA_STOCK_AUDIT_RECHECK_JOINED' : 'COM_ALFA_STOCK_AUDIT_RECHECK_QUEUED'), type: 'info');
    }

    /**
     * Run an action and show what it answers: its sentence, or the refusal's (nothing was written then), or the words
     * of a failure. The sentences name products, variants and locations by the names administrators typed, and a
     * message is shown as HTML, so each is escaped and shown as typed.
     *
     * @param User $operator The operator.
     * @param callable(InventoryAuditActions): array $call The action.
     * @param string $refused How a refusal is shown.
     * @param (callable(array): string)|null $type How what it did is shown, a message by default.
     *
     * @return array|null What it did, or null when it was refused or failed.
     *
     * @since  2.3.0
     */
    private function say(User $operator, callable $call, string $refused = 'error', ?callable $type = null): ?array
    {
        try {
            $done = $call(new InventoryAuditActions(userId: (int) $operator->id));
        } catch (RefusedException $e) {
            $this->setMessage(text: self::escape(text: $e->refusal->sentence), type: $refused);

            return null;
        } catch (RuntimeException $e) {
            $this->setMessage(text: self::escape(text: ErrorText::of($e)), type: 'error');

            return null;
        }

        $this->setMessage(text: self::escape(text: $done['message']), type: $type === null ? 'message' : $type($done));

        return $done;
    }

    /**
     * A sentence safe in a message Joomla renders as HTML.
     *
     * @param string $text The sentence.
     *
     * @since  2.3.0
     */
    private static function escape(string $text): string
    {
        return htmlspecialchars(string: $text, flags: ENT_QUOTES, encoding: 'UTF-8');
    }

    /**
     * The operator of an audited action: refused unless the request is a POST carrying the
     * form token and the user is a Super User.
     *
     *
     * @throws NotAllowed 405 for any other method, 403 for a missing token or permission.
     *
     * @since  2.0.0
     */
    private function operator(): User
    {
        if (strtoupper((string) $this->input->getMethod()) !== 'POST') {
            throw new NotAllowed(message: Text::_('JERROR_ALERTNOAUTHOR'), code: 405);
        }

        if (!$this->checkToken(method: 'post', redirect: false)) {
            throw new NotAllowed(message: Text::_('JINVALID_TOKEN_NOTICE'), code: 403);
        }

        $user = $this->app->getIdentity();

        if (!$user instanceof User || !$user->authorise(action: 'core.admin', assetname: 'com_alfa')) {
            throw new NotAllowed(message: Text::_('JERROR_ALERTNOAUTHOR'), code: 403);
        }

        return $user;
    }
}
