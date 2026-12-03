<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\WebServices\Alfa\Extension;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiListActions;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Access\Exception\AuthenticationFailed;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Event\Application\AfterApiRouteEvent;
use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Event\ErrorEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\ApiRouter;
use Joomla\Event\SubscriberInterface;
use Joomla\Router\Route;
use Throwable;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Web Services adapter for com_alfa.
 *
 * @since  1.0.0
 */
final class Alfa extends CMSPlugin implements SubscriberInterface
{
    /**
     * Returns an array of events this subscriber will listen to.
     *
     *
     * @since  1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeApiRoute' => 'onBeforeApiRoute',
            'onAfterApiRoute' => 'onAfterApiRoute',
            'onError' => 'onError',
        ];
    }

    /**
     * Registers the com_alfa API routes.
     *
     * Retired routes (models superseded, endpoints returned 500 since the
     * entity refactors): itemsprices (prices are part of the items payload),
     * customs (superseded by itemfields), coupons (superseded by cartrules),
     * settings (component params; use core v1/config/com_alfa).
     *
     * @param BeforeApiRouteEvent $event The route registration event.
     *
     *
     * @since  1.0.0
     */
    public function onBeforeApiRoute(BeforeApiRouteEvent $event): void
    {
        $router = $event->getRouter();

        // Catalog
        $this->resource($router, 'items');
        $this->resource($router, 'categories');
        $this->resource($router, 'manufacturers');
        $this->resource($router, 'labels');
        $this->resource($router, 'pagesections');
        $this->resource($router, 'itemfields');

        // Customers
        $this->resource($router, 'users');
        $this->resource($router, 'usergroups');

        // Commerce configuration. A payment or shipment METHOD is a
        // configuration object, which is why it is named as one: the money
        // and parcel rows an order books live under v1/alfa/orders/:id.
        $this->resource($router, 'currencies');
        $this->resource($router, 'taxes');
        $this->resource($router, 'discounts');
        $this->resource($router, 'cartrules');
        $this->resource($router, 'places');
        $this->resource($router, 'shipmentmethods');
        $this->resource($router, 'paymentmethods');

        // Checkout / registration form definitions
        $this->resource($router, 'formfields');
        $this->resource($router, 'formfieldgroups');

        // Orders
        $this->resource($router, 'orders');
        $this->resource($router, 'orderstatuses');

        // Inventory
        $this->resource($router, 'locations');

        // Webhooks (System > Webhooks): the addresses the shop posts its changes to. A webhook's secret is answered
        // once, by the create and by the route that makes a new one; no read or list carries it.
        $this->resource($router, 'webhooks');

        $defaults = ['component' => 'com_alfa', 'public' => false];

        // Read-only routes. Movements are an append-only ledger (corrections
        // are opposite entries, never edits) and documents are legally
        // immutable once issued; neither may ever gain write routes. A
        // movement has no singular model, so it is a list and nothing else;
        // a document reads as an item too, and voiding one is the only
        // correction it accepts. Document types are a semantics registry:
        // readable list + item, no writes.
        $router->addRoutes([
            // Order operations: verbs on sub-resources, never a fat PATCH of
            // the order. Each one delegates to the service that owns the
            // invariant (stock reconcile, the payment ledger's row lock and
            // money caps, the shipment ledger's parcel quantities) and answers
            // with the fully updated order.
            // Rules carry NO outer parentheses. Route::buildRegexAndVarList()
            // wraps each rule in its own capture group, so '(\d+)' compiles to
            // '((\d+))' (two groups for one variable) and Router's positional
            // read ($matches[$i + 1]) then hands the SECOND variable the first
            // one's value. With '(\d+)' on both, /orders/5/lines/7 resolved
            // lineId to 5 and silently edited the wrong line.
            // An order's payments and shipments read as lists of their own, the order read's values, under the order's
            // view permission.
            new Route(['GET'], 'v1/alfa/orders/:id/payments', 'orderpayments.displayList', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/orders/:id/shipments', 'ordershipments.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/lines', 'orderops.addLine', ['id' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/orders/:id/lines/:lineId', 'orderops.updateLine', ['id' => '\d+', 'lineId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/orders/:id/lines/:lineId', 'orderops.removeLine', ['id' => '\d+', 'lineId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/payments', 'orderops.addPayment', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/shipments', 'orderops.addShipment', ['id' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/orders/:id/shipments/:shipmentId', 'orderops.updateShipment', ['id' => '\d+', 'shipmentId' => '\d+'], $defaults),

            // The order screen's changes and removals, with its rules: a payment's method, reference and note; a
            // payment that moved no money removed; a parcel removed, its lines released.
            new Route(['PATCH'], 'v1/alfa/orders/:id/payments/:paymentId', 'orderops.updatePayment', ['id' => '\d+', 'paymentId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/orders/:id/payments/:paymentId', 'orderops.removePayment', ['id' => '\d+', 'paymentId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/orders/:id/shipments/:shipmentId', 'orderops.removeShipment', ['id' => '\d+', 'shipmentId' => '\d+'], $defaults),

            // Money verbs. A refund is never a status write: it flips the
            // original under compare-and-set, writes the linked audit row,
            // returns store credit and compensates if the row is refused.
            new Route(['POST'], 'v1/alfa/orders/:id/payments/:paymentId/refund', 'orderops.refundPayment', ['id' => '\d+', 'paymentId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/payments/:paymentId/settle', 'orderops.settlePayment', ['id' => '\d+', 'paymentId' => '\d+'], $defaults),

            // Card disputes: a dispute recorded by hand on a payment, then its acts. Each goes through the dispute
            // model to the disputes ledger, with the order screen's rules, and answers the whole order.
            new Route(['POST'], 'v1/alfa/orders/:id/payments/:paymentId/disputes', 'orderops.recordDispute', ['id' => '\d+', 'paymentId' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/orders/:id/disputes/:disputeId', 'orderops.changeDispute', ['id' => '\d+', 'disputeId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/disputes/:disputeId/evidence', 'orderops.disputeEvidence', ['id' => '\d+', 'disputeId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/disputes/:disputeId/close', 'orderops.closeDispute', ['id' => '\d+', 'disputeId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/disputes/:disputeId/reopen', 'orderops.reopenDispute', ['id' => '\d+', 'disputeId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/disputes/:disputeId/reconcile', 'orderops.reconcileDispute', ['id' => '\d+', 'disputeId' => '\d+'], $defaults),

            // Coupons on a placed order, with the order screen's rules: a code added (or put in place of one the order
            // holds), a coupon removed. Each answers the whole order, its coupons block included.
            new Route(['POST'], 'v1/alfa/orders/:id/coupons', 'orderops.addCoupon', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/orders/:id/coupons/:couponId', 'orderops.removeCoupon', ['id' => '\d+', 'couponId' => '\d+'], $defaults),

            // The order screen's buttons, each run by the code the button runs: Pay from credit; Issue Document; the
            // correction modal's preview and Issue; the payment and shipment plugins' actions, listed and run.
            new Route(['POST'], 'v1/alfa/orders/:id/credit-payments', 'orderops.payFromCredit', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/documents', 'orderops.issueDocument', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/orders/:id/correction', 'orderops.correction', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/correction', 'orderops.issueCorrection', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/orders/:id/actions', 'orderops.actions', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/payments/:paymentId/actions/:actionId', 'orderops.runPaymentAction', ['id' => '\d+', 'paymentId' => '\d+', 'actionId' => '[A-Za-z0-9_.-]+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/shipments/:shipmentId/actions/:actionId', 'orderops.runShipmentAction', ['id' => '\d+', 'shipmentId' => '\d+', 'actionId' => '[A-Za-z0-9_.-]+'], $defaults),

            // A customer's Credit tab and User Info tab: the account's balance and history, an entry added or deducted;
            // the saved addresses, listed, added, changed and deleted.
            new Route(['GET'], 'v1/alfa/users/:id/credit', 'users.credit', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/users/:id/credit/add', 'users.addCredit', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/users/:id/credit/deduct', 'users.deductCredit', ['id' => '\d+'], $defaults),
            // A credit account by the Joomla user id it is kept under, the deleted customer's kept for the books included.
            new Route(['GET'], 'v1/alfa/credit-accounts/:id', 'users.creditAccount', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/users/:id/addresses', 'users.addresses', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/users/:id/addresses', 'users.addAddress', ['id' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/users/:id/addresses/:addressId', 'users.updateAddress', ['id' => '\d+', 'addressId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/users/:id/addresses/:addressId', 'users.deleteAddress', ['id' => '\d+', 'addressId' => '\d+'], $defaults),

            // Status transition. Deliberately NOT a PATCH of id_order_status:
            // the fat path always force()s, so it reinstates cancelled orders
            // with no client opt-in.
            new Route(['POST'], 'v1/alfa/orders/:id/status', 'orderops.changeStatus', ['id' => '\d+'], $defaults),

            // The prices and stock of many units in one request, each unit written and answered on its own.
            new Route(['PATCH'], 'v1/alfa/items/units', 'items.units', [], $defaults),

            // Storefront catalogue (the SITE models' view of a product): only
            // published, in-window, access-allowed items, priced and variant
            // resolved; the list leaves out a product hidden while it has no
            // salable stock. READ ONLY by design; back-office editing is v1/alfa/items.
            new Route(['GET'], 'v1/alfa/catalog/items', 'catalogitems.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/catalog/items/:id', 'catalogitems.displayItem', ['id' => '\d+'], $defaults),

            new Route(['GET'], 'v1/alfa/inventorymovements', 'inventorymovements.displayList', [], $defaults),

            // Stock set or corrected: a command over the stock records, never a movement written by hand (the ledger
            // records what the command did). Its task is edit, the stock editors' permission; the records read only.
            new Route(['POST'], 'v1/alfa/inventory/adjustments', 'inventoryadjustments.edit', [], $defaults),
            new Route(['GET'], 'v1/alfa/inventory/stock', 'inventorystock.displayList', [], $defaults),

            // A product's combinations, each written through the one way a combination is written: the task of every
            // write is edit (the product's edit permission), of every read displayList or displayItem.
            new Route(['GET'], 'v1/alfa/items/:id/combinations', 'combinations.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/combinations', 'combinations.edit', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/combinations/:combinationId', 'combinations.displayItem', ['id' => '\d+', 'combinationId' => '\d+'], $defaults),
            new Route(['PATCH', 'DELETE'], 'v1/alfa/items/:id/combinations/:combinationId', 'combinations.edit', ['id' => '\d+', 'combinationId' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/combinations', 'combinations.displayList', [], $defaults),

            // An item field's values, and a product's options and specifications, each written through the one way they
            // are written: the task of every write is edit (the field's or the product's edit permission).
            new Route(['GET'], 'v1/alfa/itemfields/:id/values', 'itemfieldvalues.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/itemfields/:id/values', 'itemfieldvalues.edit', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/itemfields/:id/values/:valueId', 'itemfieldvalues.displayItem', ['id' => '\d+', 'valueId' => '\d+'], $defaults),
            new Route(['PATCH', 'DELETE'], 'v1/alfa/itemfields/:id/values/:valueId', 'itemfieldvalues.edit', ['id' => '\d+', 'valueId' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/options', 'itemoptions.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/options', 'itemoptions.edit', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/options/:valueId', 'itemoptions.displayItem', ['id' => '\d+', 'valueId' => '\d+'], $defaults),
            new Route(['PATCH', 'DELETE'], 'v1/alfa/items/:id/options/:valueId', 'itemoptions.edit', ['id' => '\d+', 'valueId' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/informational', 'itemoptions.displayList', ['id' => '\d+'], ['part' => 'informational'] + $defaults),
            new Route(['PUT'], 'v1/alfa/items/:id/informational', 'itemoptions.edit', ['id' => '\d+'], ['part' => 'informational'] + $defaults),

            // The light list of stock and prices: one row a product without combinations or a combination, published or
            // not, with its selling price, pages by key. READ ONLY.
            new Route(['GET'], 'v1/alfa/stockprices', 'stockprices.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/documents', 'documents.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/documents/:id', 'documents.displayItem', ['id' => '\d+'], $defaults),

            // Rendered output: the thing the customer actually receives.
            new Route(['GET'], 'v1/alfa/documents/:id/pdf', 'documents.pdf', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/documents/:id/html', 'documents.html', ['id' => '\d+'], $defaults),

            // The ONLY legitimate correction to an immutable document. Not a
            // DELETE: the row and its drawn number both stay.
            new Route(['POST'], 'v1/alfa/documents/:id/void', 'documents.void', ['id' => '\d+'], $defaults),

            // Void & Replace: the replacement previewed (with buyer edits in the query), and the replacement issued.
            new Route(['GET'], 'v1/alfa/documents/:id/replacement', 'documents.replacement', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/documents/:id/replace', 'documents.replace', ['id' => '\d+'], $defaults),
            // Document types, as their screen keeps them: edited, published or unpublished (state) and deleted, never
            // made by hand (a provider registers them: Sync providers, the list's button).
            new Route(['GET'], 'v1/alfa/documenttypes', 'documenttypes.displayList', [], $defaults),
            new Route(['POST'], 'v1/alfa/documenttypes/sync', 'documenttypes.sync', [], $defaults),
            new Route(['GET'], 'v1/alfa/documenttypes/:id', 'documenttypes.displayItem', ['id' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/documenttypes/:id', 'documenttypes.edit', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/documenttypes/:id', 'documenttypes.delete', ['id' => '\d+'], $defaults),

            // Document series, as their screen keeps them: listed, made, edited, published or unpublished (state) and
            // deleted, by the screen's list and the series form's model.
            new Route(['GET'], 'v1/alfa/documentseries', 'series.displayList', [], $defaults),
            new Route(['POST'], 'v1/alfa/documentseries', 'series.add', [], $defaults),
            new Route(['GET'], 'v1/alfa/documentseries/:id', 'series.displayItem', ['id' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/documentseries/:id', 'series.edit', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/documentseries/:id', 'series.delete', ['id' => '\d+'], $defaults),

            // Tasks: what a save left to the shop's background work, and that work. A task is read by its creator or
            // with the permission of its work, and one the caller may not read answers 404, so its existence is never
            // revealed. The list is Tools' only. Process is the one route whose purpose is the long work: a 2-second
            // tick on that job, then 200, or 202 with Location and Retry-After while it still waits.
            new Route(['GET'], 'v1/alfa/tasks', 'tasks.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/tasks/:id', 'tasks.displayItem', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/tasks/:id/process', 'tasks.process', ['id' => '\d+'], $defaults),
            // The Background screen's actions on one task, and the list's Delete of a finished one.
            new Route(['POST'], 'v1/alfa/tasks/:id/resend', 'tasks.resend', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/tasks/:id/run-again', 'tasks.runAgain', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/tasks/:id/resolve', 'tasks.resolve', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/tasks/:id/retry', 'tasks.retry', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/tasks/:id/cancel', 'tasks.cancel', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/tasks/:id', 'tasks.delete', ['id' => '\d+'], $defaults),

            // Outgoing notifications (Use Maintenance Tools, as the screen): who is told of the shop's changes, webhooks
            // and the extensions that tell other systems, with the card's Retry, Discard, Pause and Resume; and every
            // change owed or sent, with Try again now and the Delete of a finished one.
            new Route(['GET'], 'v1/alfa/outbound/consumers', 'outboundconsumers.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/outbound/consumers/:id', 'outboundconsumers.displayItem', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/outbound/consumers/:id/retry', 'outboundconsumers.retry', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/outbound/consumers/:id/discard', 'outboundconsumers.discard', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/outbound/consumers/:id/pause', 'outboundconsumers.pause', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/outbound/consumers/:id/resume', 'outboundconsumers.resume', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/outbound/deliveries', 'outbounddeliveries.displayList', [], $defaults),
            new Route(['GET'], 'v1/alfa/outbound/deliveries/:id', 'outbounddeliveries.displayItem', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/outbound/deliveries/:id/retry', 'outbounddeliveries.trynow', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/outbound/deliveries/:id', 'outbounddeliveries.delete', ['id' => '\d+'], $defaults),

            // The tools of the Tools screen and the Background toolbar, core's and the extensions' (Use Maintenance Tools):
            // listed as their cards show them, run as their buttons run them, a single tool at once, a chunked one by
            // its plan and its steps.
            new Route(['GET'], 'v1/alfa/tools', 'tools.displayList', [], $defaults),
            new Route(['POST'], 'v1/alfa/tools/run', 'tools.run', [], $defaults),
            new Route(['POST'], 'v1/alfa/tools/plan', 'tools.plan', [], $defaults),
            new Route(['POST'], 'v1/alfa/tools/chunk', 'tools.chunk', [], $defaults),

            // The price check (Super User): where it stands, a section's findings, and Check again.
            new Route(['GET'], 'v1/alfa/priceaudit', 'priceaudit.displayItem', [], $defaults),
            new Route(['GET'], 'v1/alfa/priceaudit/findings', 'priceaudit.findings', [], $defaults),
            new Route(['POST'], 'v1/alfa/priceaudit/recheck', 'priceaudit.recheck', [], $defaults),

            // The stock check (Super User, as its page): where it stands, a section's findings, Check again, and the
            // page's audited actions: Repair figures of one product, of a section or of the products named, Write off,
            // Resolve an order line's stock identity and Serve an order first.
            new Route(['GET'], 'v1/alfa/inventoryaudit', 'inventoryaudit.displayItem', [], $defaults),
            new Route(['GET'], 'v1/alfa/inventoryaudit/findings', 'inventoryaudit.findings', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/recheck', 'inventoryaudit.recheck', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/repair', 'inventoryaudit.repair', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/repair-all', 'inventoryaudit.repairAll', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/write-off', 'inventoryaudit.writeOff', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/resolve-line', 'inventoryaudit.resolveLine', [], $defaults),
            new Route(['POST'], 'v1/alfa/inventoryaudit/serve-first', 'inventoryaudit.serveFirst', [], $defaults),

            // Tools > Media (Use Maintenance Tools): the media rows and the untracked files, deleted one by one or all of
            // a kind.
            new Route(['GET'], 'v1/alfa/media', 'media.displayList', [], $defaults),
            new Route(['DELETE'], 'v1/alfa/media/:id', 'media.delete', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/media/untracked', 'media.untracked', [], $defaults),
            new Route(['POST'], 'v1/alfa/media/untracked/delete', 'media.deleteFiles', [], $defaults),
            new Route(['POST'], 'v1/alfa/media/clean', 'media.clean', [], $defaults),

            // The Dashboard, as it reads for its viewer: its figures, checks and tiles, Update all, and Check again on a
            // tile, named by its key, its extension and its name, as core.com_alfa:prices.
            new Route(['GET'], 'v1/alfa/dashboard', 'dashboard.displayItem', [], $defaults),
            new Route(['POST'], 'v1/alfa/dashboard/update', 'dashboard.update', [], $defaults),
            new Route(['POST'], 'v1/alfa/dashboard/tiles/:tile/recheck', 'dashboard.recheck', ['tile' => '[A-Za-z0-9_.\-]+:[A-Za-z0-9_.\-]+'], $defaults),

            // Tools > Extensions (Use Maintenance Tools, and what each action asks beside it): Alfa's extensions as the
            // screen lists them, Clear Data, Remove extension only, Remove extension and its data, and Try loading again.
            new Route(['GET'], 'v1/alfa/extensions', 'extensions.displayList', [], $defaults),
            new Route(['POST'], 'v1/alfa/extensions/clear', 'extensions.clear', [], $defaults),
            new Route(['POST'], 'v1/alfa/extensions/remove', 'extensions.remove', [], $defaults),
            new Route(['POST'], 'v1/alfa/extensions/remove-data', 'extensions.removeData', [], $defaults),
            new Route(['POST'], 'v1/alfa/extensions/:id/retry-load', 'extensions.retryLoad', ['id' => '\d+'], $defaults),

            // The checkout fields list's chips (Form fields: Change State): where a field shows in one section, hidden,
            // optional or required, through the model the chip runs.
            new Route(['POST'], 'v1/alfa/formfields/:id/visibility', 'formfields.visibility', ['id' => '\d+'], $defaults),

            // A webhook's screen actions, each through the save or the service the screen uses, with its permission:
            // New secret (the answer carries the secret, once) and stopping the secret it replaced while that still
            // signs, both Webhooks: Edit, as the save they are; the test, Webhooks: Edit, as the list's Send test.
            new Route(['POST'], 'v1/alfa/webhooks/:id/secret', 'webhooks.secret', ['id' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/webhooks/:id/secret/previous', 'webhooks.endoverlap', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/webhooks/:id/test', 'webhooks.test', ['id' => '\d+'], $defaults),

            // A webhook's deliveries, the changes the shop owes or owed its address: read as its Deliveries tab reads
            // them (Webhooks: View), acted on as Outgoing notifications acts on them (Use Maintenance Tools): Try again
            // now on one change, Retry and Discard on the changes given up, Delete on a finished one.
            new Route(['GET'], 'v1/alfa/webhooks/:id/deliveries', 'webhookdeliveries.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/webhooks/:id/deliveries/retry', 'webhookdeliveries.retry', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/webhooks/:id/deliveries/discard', 'webhookdeliveries.discard', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/webhooks/:id/deliveries/:deliveryId', 'webhookdeliveries.displayItem', ['id' => '\d+', 'deliveryId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/webhooks/:id/deliveries/:deliveryId', 'webhookdeliveries.delete', ['id' => '\d+', 'deliveryId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/webhooks/:id/deliveries/:deliveryId/retry', 'webhookdeliveries.trynow', ['id' => '\d+', 'deliveryId' => '\d+'], $defaults),


            // The product form's Save as Copy (Products: Create) and the variants grid's Generate (Products: Edit).
            new Route(['POST'], 'v1/alfa/items/:id/copy', 'items.copy', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/combinations/generate', 'combinations.generate', ['id' => '\d+'], $defaults),

            // A product's downloadable files, as its Downloads tab keeps them: read (Products: View), Upload, a change of
            // a file's title, variant, limits or state, Replace and Delete (Products: Edit).
            new Route(['GET'], 'v1/alfa/items/:id/downloads', 'itemdownloads.displayList', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/downloads', 'itemdownloads.upload', ['id' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/downloads/:downloadId', 'itemdownloads.displayItem', ['id' => '\d+', 'downloadId' => '\d+'], $defaults),
            new Route(['PATCH'], 'v1/alfa/items/:id/downloads/:downloadId', 'itemdownloads.change', ['id' => '\d+', 'downloadId' => '\d+'], $defaults),
            new Route(['DELETE'], 'v1/alfa/items/:id/downloads/:downloadId', 'itemdownloads.remove', ['id' => '\d+', 'downloadId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/downloads/:downloadId/file', 'itemdownloads.replace', ['id' => '\d+', 'downloadId' => '\d+'], $defaults),

            // A product's item fields as its screen acts on them: a field's visibility rule for the product (its
            // Visibility popup), and the actions the field's plugin offers and runs (its action buttons).
            new Route(['GET'], 'v1/alfa/items/:id/fields/:fieldId/visibility', 'productfields.visibility', ['id' => '\d+', 'fieldId' => '\d+'], $defaults),
            new Route(['PUT'], 'v1/alfa/items/:id/fields/:fieldId/visibility', 'productfields.saveVisibility', ['id' => '\d+', 'fieldId' => '\d+'], $defaults),
            new Route(['GET'], 'v1/alfa/items/:id/fields/:fieldId/actions', 'productfields.actions', ['id' => '\d+', 'fieldId' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/:id/fields/:fieldId/actions/:actionId', 'productfields.act', ['id' => '\d+', 'fieldId' => '\d+', 'actionId' => '[A-Za-z0-9_.-]+'], $defaults),

            // The prices editor's live preview of a row, nothing written: a saved product's (Products: Edit), one not
            // saved yet as its form holds it (Products: Create).
            new Route(['POST'], 'v1/alfa/items/:id/prices/preview', 'itemprices.preview', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/items/prices/preview', 'itemprices.previewNew', [], $defaults),

            // A discount's reach, as its form's Reach card: read (Discounts: View), and Check again (Discounts: Edit),
            // 202 with the job's address while its background job works on it.
            new Route(['GET'], 'v1/alfa/discounts/:id/reach', 'discounts.reach', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/discounts/:id/reach', 'discounts.checkReach', ['id' => '\d+'], $defaults),
        ]);

        // The Change status of the document types' and the document series' lists, whose routes are written above.
        $this->listStatus(router: $router, path: 'documenttypes', controller: 'documenttypes');
        $this->listStatus(router: $router, path: 'documentseries', controller: 'series');

        $this->smallParityRoutes(router: $router, defaults: $defaults);

        // The routes an alfa plugin adds, under v1/alfa/ext/<element>/, after every core route: the plugin the
        // address names declares them on a router of its own (onAlfaBeforeApiRoute) and core puts the ones that keep
        // its rules here. No core route is ever registered under v1/alfa/ext/.
        ApiRouteRegistrar::registerFor($router);
    }

    /**
     * An extension's route answers in its own format whichever of the formats it takes the request asked for, the
     * API's JSON:API header among them ({@see ApiRouteRegistrar::answerInOwnFormat()}); every other address is left
     * as Joomla routed it.
     *
     * @param AfterApiRouteEvent $event The routed request.
     *
     * @since  2.3.0
     */
    public function onAfterApiRoute(AfterApiRouteEvent $event): void
    {
        $app = $event->getApplication();

        if ($app instanceof ApiApplication) {
            ApiRouteRegistrar::answerInOwnFormat($app);
        }
    }

    /**
     * The administrator's small buttons and pages that are not a resource of their own: an order status's e-mail tools,
     * the order screen's small buttons, the queued checks, the tools and system pages. Each runs the code its button
     * runs, with its permission.
     *
     * @param ApiRouter $router The router.
     * @param array{component: string, public: bool} $defaults The defaults of every core route.
     *
     * @since  2.3.0
     */
    private function smallParityRoutes(ApiRouter $router, array $defaults): void
    {
        $router->addRoutes([
            // An order status's e-mail, as its form's Preview draws it and its Send test sends it (Order Statuses: Edit and
            // Orders: View).
            new Route(['GET'], 'v1/alfa/orderstatuses/:id/email-preview', 'orderstatuses.emailPreview', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orderstatuses/:id/test-email', 'orderstatuses.testEmail', ['id' => '\d+'], $defaults),

            // The order screen's small buttons: Send payment link, the Status e-mail card's Send again (Orders: Edit), a
            // waiting credit note's Pay in (Orders: Edit and Sales Documents: Create).
            new Route(['POST'], 'v1/alfa/orders/:id/payment-link', 'orderscreen.paymentLink', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/status-email', 'orderscreen.statusEmail', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/documents/:documentId/pay-in', 'orderscreen.payIn', ['id' => '\d+', 'documentId' => '\d+'], $defaults),

            // The order line popup's Preview, a dry run of a line's add or change (Orders: Edit).
            new Route(['POST'], 'v1/alfa/orders/:id/lines/preview', 'orderops.previewNewLine', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/orders/:id/lines/:lineId/preview', 'orderops.previewLine', ['id' => '\d+', 'lineId' => '\d+'], $defaults),

            // The background checks asked for now, each answered 202 with its task: the orders list's Recheck
            // reconciliation (Orders: View) and the carts list's Purge (Carts: Delete).
            new Route(['POST'], 'v1/alfa/orders/reconciliation', 'checks.reconciliation', [], $defaults),
            new Route(['POST'], 'v1/alfa/carts/purge', 'checks.purgeCarts', [], $defaults),

            // The Countries/Regions screen's Load regions, one country at a time (Places: Create).
            new Route(['POST'], 'v1/alfa/places/:id/regions', 'places.loadRegions', ['id' => '\d+'], $defaults),

            // The Reservations screen's list (Inventory Movements: View).
            new Route(['GET'], 'v1/alfa/inventory/reservations', 'reservations.displayList', [], $defaults),

            // The Tools page's own buttons (Use Maintenance Tools): a new web-cron address, the integrity Recheck, the
            // download store's Check again and Export package.
            new Route(['POST'], 'v1/alfa/runner/cron-key', 'maintenance.cronKey', [], $defaults),
            new Route(['POST'], 'v1/alfa/integrity/recheck', 'maintenance.recheckIntegrity', [], $defaults),
            new Route(['POST'], 'v1/alfa/downloads/protection/check', 'maintenance.checkDownloadStore', [], $defaults),
            new Route(['GET'], 'v1/alfa/package', 'maintenance.exportPackage', [], $defaults),

            // The bell: its notifications (Notifications: View), Mark read and Dismiss (and Mark read and dismiss).
            new Route(['GET'], 'v1/alfa/notifications', 'notifications.displayList', [], $defaults),
            new Route(['POST'], 'v1/alfa/notifications/:id/read', 'notifications.markRead', ['id' => '\d+'], $defaults),
            new Route(['POST'], 'v1/alfa/notifications/:id/dismiss', 'notifications.dismiss', ['id' => '\d+'], $defaults),

            // The setup checklist: read (entry to Alfa Commerce), Check again, and a step ignored, shown again or fixed
            // (Super User).
            new Route(['GET'], 'v1/alfa/setup', 'setup.checklist', [], $defaults),
            new Route(['POST'], 'v1/alfa/setup/check', 'checks.setupChecklist', [], $defaults),
            new Route(['POST'], 'v1/alfa/setup/ignore', 'setup.ignore', [], $defaults),
            new Route(['POST'], 'v1/alfa/setup/show-again', 'setup.showAgain', [], $defaults),
            new Route(['POST'], 'v1/alfa/setup/provision', 'setup.provision', [], $defaults),

            // A payment method's checkup: Check connection (Payment Methods: Edit).
            new Route(['POST'], 'v1/alfa/paymentmethods/:id/checkup', 'paymentcheckup.check', ['id' => '\d+'], $defaults),

            // Tools > Security > API routes: every endpoint and who may call it (Use Maintenance Tools).
            new Route(['GET'], 'v1/alfa/api-routes', 'maintenance.apiRoutes', [], $defaults),

            // Tools > Reset to default: what it would change, and the reset (Use Maintenance Tools and Configure).
            new Route(['GET'], 'v1/alfa/reset-defaults', 'maintenance.resetPreview', [], $defaults),
            new Route(['POST'], 'v1/alfa/reset-defaults', 'maintenance.resetDefaults', [], $defaults),

            // The Options' Permissions tab, read (core.admin): Joomla's PATCH v1/config/com_alfa writes it.
            new Route(['GET'], 'v1/alfa/permissions', 'permissions.rules', [], $defaults),
        ]);
    }

    /**
     * A resource's routes: Joomla's CRUD routes, and the buttons its list has (ApiListActions): POST
     * v1/alfa/<resource>/batch for a Batch, its model declaring batch commands, in the shape the Batch dialog posts it
     * ({"cid": [...], "batch": {...}}), run by that model's batch commands with the list's permission (Edit); Joomla's
     * web services have no batch of their own. POST v1/alfa/<resource>/checkin for a Check-in, its records carrying an
     * edit lock, {"cid": [...]}, released by the model's checkin() with the list's permission (Edit). And the list's
     * Change status when it has one ({@see self::listStatus()}).
     *
     * @param ApiRouter $router The router.
     * @param string $resource The resource (items, categories, ...).
     *
     * @since  2.3.0
     */
    private function resource(ApiRouter $router, string $resource): void
    {
        $router->createCRUDRoutes('v1/alfa/' . $resource, $resource, ['component' => 'com_alfa']);

        if (ApiListActions::batches(resource: $resource)) {
            $router->addRoute(new Route(['POST'], 'v1/alfa/' . $resource . '/batch', $resource . '.batch', [], ['component' => 'com_alfa', 'public' => false]));
        }

        if (ApiListActions::checksIn(resource: $resource)) {
            $router->addRoute(new Route(['POST'], 'v1/alfa/' . $resource . '/checkin', $resource . '.checkin', [], ['component' => 'com_alfa', 'public' => false]));
        }

        $this->listStatus(router: $router, path: $resource, controller: $resource);
    }

    /**
     * A list's Change status over REST, for a resource whose list has one (ApiListActions): POST v1/alfa/<path>/state,
     * the states its buttons set ({"cid": [...], "state": 0}), and on a list that has Feature and Unfeature POST
     * v1/alfa/<path>/featured ({"cid": [...], "featured": 1}), each run by the model those buttons run, with the
     * permission they ask (Change State).
     *
     * @param ApiRouter $router The router.
     * @param string $path The resource's address below v1/alfa (items, documentseries, ...).
     * @param string $controller Its controller (items, series, ...).
     *
     * @since  2.3.0
     */
    private function listStatus(ApiRouter $router, string $path, string $controller): void
    {
        $defaults = ['component' => 'com_alfa', 'public' => false];

        if (ApiListActions::states(resource: $controller) !== []) {
            $router->addRoute(new Route(['POST'], 'v1/alfa/' . $path . '/state', $controller . '.changeState', [], $defaults));
        }

        if (ApiListActions::features(resource: $controller)) {
            $router->addRoute(new Route(['POST'], 'v1/alfa/' . $path . '/featured', $controller . '.changeFeatured', [], $defaults));
        }
    }

    /**
     * The errors of an address an extension adds. Joomla's token sign-in throws its AuthenticationFailed without
     * a code: the JSON:API renderer maps it to 401 by its class, the plain JSON renderer answers 500, so it is given the
     * code 401 here. On a route that answers plain JSON (an integrator's dialect), every error core raises (401, 403,
     * 404, 413, 500, 503) is written in the one shape the route's own refusals and the maintenance answer use,
     * {"errors":[{"code":403,"title":"..."}]}, never Joomla's {"error":true,...} and never a trace; an error that
     * carries no HTTP code answers 500 with Joomla's general sentence, its class and message written to
     * com_alfa_api.php first (the request ends here, before Joomla's own handler would log it).
     *
     * @param ErrorEvent $event The application's error.
     *
     * @since  2.3.0
     */
    public function onError(ErrorEvent $event): void
    {
        $app = $event->getApplication();

        if (!$app instanceof ApiApplication) {
            return;
        }

        try {
            $path = trim((string) Factory::getContainer()->get(ApiRouter::class)->getRoutePath(), '/') . '/';
        } catch (Throwable) {
            return;
        }

        if (!str_starts_with($path, ApiRouteRegistrar::PREFIX)) {
            return;
        }

        $error = $event->getError();

        if ($error instanceof AuthenticationFailed && (int) $error->getCode() === 0) {
            $error = new AuthenticationFailed($error->getMessage() !== '' ? $error->getMessage() : 'Forbidden', 401, $error);
            $event->setError($error);
        }

        if ($app->getInput()->getWord('format') !== 'json') {
            return;
        }

        $code = (int) $error->getCode();
        $http = $code >= 400 && $code <= 599;

        // The request ends here, before Joomla's exception handler would log it: an error ExtController did not log
        // itself (no HTTP code, or a 5xx raised outside the extension's handler) is logged now, its class and message.
        if (!$http || ($code >= 500 && !$error instanceof Save)) {
            AlfaLog::register();
            Log::add('An extension\'s address (' . rtrim($path, '/') . ') failed outside its handler: ' . $error::class . ': ' . ErrorText::of($error), Log::ERROR, ApiRouteRegistrar::LOG);
        }

        [$code, $title] = $http ? [$code, ErrorText::of($error)] : [500, Text::_('JERROR_AN_ERROR_HAS_OCCURRED')];
        $body = (string) json_encode(['errors' => [['code' => $code, 'title' => $title]]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        $app->setHeader('status', (string) $code, true);
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Content-Length', (string) \strlen($body), true);
        $app->sendHeaders();

        echo $body;

        $app->close();
    }
}
