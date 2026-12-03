<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Card;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\AttentionTile;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Event\Card\CollectCardsEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ChartHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationStore;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerHealth;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The cards Alfa itself places on the store's home screen: what came in today,
 * what is waiting for a human, what it earned, what is running out, the last few
 * orders, the takings hero, and the alert strip. Everything else (the six analysis
 * cards, search terms, per-plugin panels) arrives through the same event from
 * whoever owns that data; the analysis cards from the Analytics plugin.
 *
 * THE HERO DRAWS THROUGH `card.chart`, which any plugin may name, from a DTO that
 * {@see StatsCards} builds and {@see ChartHelper} publishes. Core owns no chart
 * privilege: it places the card exactly as a contributor would.
 *
 * Core has no privileges here. It declares through {@see CollectCardsEvent} like
 * any plugin, names its surface, position and ordering like any plugin, and draws
 * through layouts any plugin may name: `card.metric` for a figure, `card.orders`
 * for a list. There is no built-in card shape to fall back on.
 *
 * Money rule, kept literally: takings are summed PER CURRENCY and the card shows
 * the store's own. Adding 100 EUR to 100 USD is not 200 of anything, so a shop
 * that also sold in another currency is told so instead of being handed a number
 * that means nothing.
 *
 * @since  2.0.0
 */
final class CoreCardProvider
{
    /**
     * @var string Ownership stamp for cards declared here.
     * @since  2.0.0
     */
    public const OWNER_GROUP = 'core';

    /**
     * @var string Ownership stamp for cards declared here.
     * @since  2.0.0
     */
    public const OWNER_NAME = 'com_alfa';

    /**
     * Core's contributor identity, group.element: the reserved owner, never booted as a plugin.
     *
     * @since  2.2.0
     */
    public const ID = self::OWNER_GROUP . '.' . self::OWNER_NAME;

    /**
     * @var int How many rows the latest-orders card lists.
     * @since  2.0.0
     */
    private const LATEST_ROWS = 5;

    /**
     * The most jobs the background-work card lists while they run or wait.
     *
     * @since  2.2.0
     */
    private const ACTIVE_JOBS = 5;

    /**
     * Core's tiles of the attention strip by id, with their places: the money the shop holds or gave away first, then
     * the money in play, then the rest, a hundred apart so a plugin's tile takes a place before, between or after them
     * by its own number ({@see AttentionTile::ordering()}).
     *
     * @var array<string, int>
     *
     * @since  2.3.0
     */
    public const TILES = [
        'unfulfilled' => 100,
        'promo' => 200,
        'unpaid' => 300,
        'gateway' => 400,
        'failed' => 500,
        'refunds' => 600,
        'reconciliation' => 700,
        'bestseller' => 800,
        'outofstock' => 900,
        'prices' => 1000,
        'stock' => 1100,
    ];

    /**
     * @var string The background-work card's title, on the Dashboard and in its refresh by the staff kick.
     * @since  2.2.0
     */
    public const BACKGROUND_TITLE = 'COM_ALFA_DASHCARD_RUNNER_HEALTH';

    /**
     * @var string The background-work card's layout, on the Dashboard and in its refresh by the staff kick.
     * @since  2.2.0
     */
    public const BACKGROUND_LAYOUT = 'card.health';

    /**
     * @var DashboardStatsService|null Built once per request, shared by every chart card.
     * @since  2.0.0
     */
    private ?DashboardStatsService $stats = null;

    /**
     * @var StatsCards|null The card shapes over that same window.
     * @since  2.0.0
     */
    private ?StatsCards $cards = null;

    /**
     * @var array|null The Dashboard's kept figures, read once a request.
     * @since  2.3.0
     */
    private ?array $figures = null;

    /**
     * Declare the core cards for whichever surface is being built.
     *
     * @param CollectCardsEvent $event The broadcast.
     *
     *
     * @since  2.0.0
     */
    public function onAlfaCollectCards(CollectCardsEvent $event): void
    {
        if ($event->screen() !== CardRegistry::SCREEN_DASHBOARD) {
            return;
        }

        // Each card shows its data only to a user who may view that data's own section.
        $canSeeOrders = static fn (): bool => AlfaHelper::can(section: 'orders', action: 'view');
        $canSeeItems = static fn (): bool => AlfaHelper::can(section: 'items', action: 'view');

        // The money tiles land on the documents list: without documents.view the figure stays
        // and the link goes, rather than offering a page the dispatcher would refuse.
        $documentsUrl = static fn (string $url): string => AlfaHelper::can(section: 'documents', action: 'view') ? $url : '';

        $event->metrics(self::ID, 'orders.today', 'COM_ALFA_DASHCARD_ORDERS_TODAY')
            ->ordering(100)
            ->setLayout('card.metric')
            ->width(25)
            ->subtitle('COM_ALFA_DASHCARD_ORDERS_TODAY_SUB')
            ->icon('receipt')
            ->url(Route::link('administrator', 'index.php?option=com_alfa&view=orders&' . http_build_query(['filter' => ['date_range' => 'today']]), false))
            ->when($canSeeOrders)
            ->setLayoutData(fn (): array => ['value' => $this->tile(name: 'orders_today')]);

        $event->metrics(self::ID, 'orders.awaiting', 'COM_ALFA_DASHCARD_ORDERS_AWAITING')
            ->ordering(200)
            ->setLayout('card.metric')
            ->width(25)
            ->subtitle('COM_ALFA_DASHCARD_ORDERS_AWAITING_SUB')
            ->icon('clock')
            ->url(Route::link('administrator', 'index.php?option=com_alfa&view=orders&' . http_build_query(['filter' => ['id_order_status' => (int) OrderStatusHelper::getInitialId(), 'date_range' => '', 'date_start' => '', 'date_end' => '']]), false))
            ->when($canSeeOrders)
            ->setLayoutData(fn (): array => ['value' => $this->tile(name: 'orders_awaiting')]);

        // TODAY, not a fixed seven days.
        //
        // This tile used to read "Takings, 7 days" while the switcher at the top of the
        // screen said 30: two windows on one dashboard, and the tile ignored the
        // control. Making it FOLLOW the switcher would have been the other fix, but the
        // hero already states the period's takings as its headline figure, so the tile
        // would then have been the same number twice. Today is the reading nothing else
        // gives, and it makes the whole metrics row consistent: four figures about
        // right now, with the period cards below them.
        $event->metrics(self::ID, 'money.takings', 'COM_ALFA_DASHCARD_TAKINGS')
            ->ordering(300)
            ->setLayout('card.metric')
            ->width(25)
            ->subtitle('COM_ALFA_DASHCARD_TAKINGS_SUB')
            ->icon('coins')
            ->url($documentsUrl(Route::link('administrator', 'index.php?option=com_alfa&view=documents&' . http_build_query(['filter' => ['date_range' => 'today']]), false)))
            ->when($canSeeOrders)
            ->setLayoutData(fn (): array => ['value' => $this->takingsTile()]);

        $event->metrics(self::ID, 'stock.low', 'COM_ALFA_DASHCARD_STOCK_LOW')
            ->ordering(400)
            ->setLayout('card.metric')
            ->width(25)
            ->subtitle('COM_ALFA_DASHCARD_STOCK_LOW_SUB')
            ->icon('box')
            ->url(Route::link('administrator', 'index.php?option=com_alfa&view=items&' . http_build_query(['filter' => ['stock' => 'low']]), false))
            ->when($canSeeItems)
            ->setLayoutData(fn (): array => ['value' => $this->tile(name: 'low_stock')]);

        $event->main(self::ID, 'orders.latest', 'COM_ALFA_DASHCARD_LATEST')
            ->ordering(110)
            ->setLayout('card.orders')
            ->icon('list')
            ->url(Route::link('administrator', 'index.php?option=com_alfa&view=orders', false))
            ->width(100)
            ->when($canSeeOrders)
            ->setLayoutData(fn (): array => ['rows' => $this->latestOrders()]);

        // THE TAKINGS HERO IS THE ONE CHART CORE KEEPS. Every other chart card (best
        // sellers, how they paid, where the orders are, the promotions, the week's rhythm,
        // who spends) is placed by the Analytics plugin, which also draws them over any
        // range on its own screen. Core keeps what every shop needs on opening the admin:
        // right-now tiles, the latest orders, the hero, and the alert strip. Ordering 100
        // and 110, well below AdminCard::ORDERING_DEFAULT, so a contributor with no
        // opinion lands after both.
        $event->main(self::ID, 'money.trend', 'COM_ALFA_DASHCARD_TREND')
            ->ordering(100)
            ->setLayout('card.chart')
            ->width(100)
            ->url($documentsUrl(Route::link('administrator', 'index.php?option=com_alfa&view=documents', false)))
            ->when($canSeeOrders)
            ->setLayoutData(fn (): array => $this->trendCard());

        // ON TOP, not at the bottom. Money that did not land and orders nobody has
        // touched are the one thing on this screen that asks to be acted on, and a
        // merchant should not have to scroll past every chart to find out. It renders
        // NOTHING when no tile has anything to act on, so the quiet shop still opens on
        // its figures. Its tiles are every tile declared on this event, core's below and
        // the plugins', each shown to whoever may see it.
        $event->top(self::ID, 'orders.attention', 'COM_ALFA_DASHCARD_ATTENTION')
            // Live: its tiles read the kept figures and the stored checks, one small read each, and a check runs on its
            // own between two runs of the figures, so the strip is never served from the Dashboard's cache, which turns
            // with the figures alone.
            ->live()
            ->ordering(100)
            ->setLayout('card.attention')
            ->width(100)
            ->setLayoutData(static fn (): array => AttentionStrip::rows(tiles: $event->tiles()));

        $this->attentionTiles(event: $event);

        // The background work, in the same strip, to a user who may use Tools: its health notice while it
        // stands, and one line for each job running or waiting, with its progress and a link to its progress page
        // (read at page load). While neither is there its data is empty and the card is not shown.
        $event->top(self::ID, 'runner.health', self::BACKGROUND_TITLE)
            // Live: its job lines change while a job runs, so it is never served from the Dashboard's cache.
            ->live()
            ->ordering(90)
            ->setLayout(self::BACKGROUND_LAYOUT)
            ->width(100)
            ->when(static fn (): bool => (bool) Factory::getApplication()->getIdentity()?->authorise('alfa.tools', 'com_alfa'))
            ->setLayoutData(static fn (): array => self::backgroundWork());
    }

    /**
     * The background-work card's data, the one source of the card on the Dashboard and of its refresh by the staff kick
     * (TasksController::backgroundCard()): the health notice's sentence while it stands, and the jobs running
     * or waiting. Empty while neither is there.
     *
     * @return array{text?: string, url?: string, jobs?: list<array{text: string, url: string}>}
     *
     * @since  2.2.0
     */
    public static function backgroundWork(): array
    {
        $health = [];

        if (NotificationHelper::isOpen(dedupKey: RunnerHealth::KEY)) {
            $waiting = RunnerHealth::waiting();
            $lastRun = RunnerHealth::lastRun();
            $at = static fn (string $utc): string => HTMLHelper::_('date', $utc, Text::_('DATE_FORMAT_LC5'));

            // The notice's own sentence, its three values given, the times in the reader's zone.
            $health = $waiting['count'] === 0 ? [] : [
                'text' => Text::sprintf('COM_ALFA_NOTIFY_RUNNER_HEALTH_MSG', $at($waiting['since']), $waiting['count'], $at($lastRun['at'] ?? $waiting['since'])),
                'url' => Route::link('administrator', RunnerHealth::URL, false),
            ];
        }

        $jobs = self::activeJobs();

        return $health === [] && $jobs === [] ? [] : $health + ['jobs' => $jobs];
    }

    /**
     * The jobs running or waiting, as the Dashboard's background-work card lists them: the job's label and how
     * far it is ("Recreate thumbnails: 640 of 1500 (42%)", or what its state means while its total is not known), and
     * its progress page on the Background screen, running first. The Dashboard's Update all, while any of its checks
     * waits or runs, is one entry ("Updating the Dashboard: 2 of 5") leading to the Dashboard, where each tile shows its
     * own; its checks are not listed again one by one. A failed read lists none, logged.
     *
     * @return list<array{text: string, url: string}>
     *
     * @since  2.2.0
     */
    private static function activeJobs(): array
    {
        try {
            $rows = TaskStaff::activeJobs(limit: self::ACTIVE_JOBS);
            $update = (new DashboardFiguresStore())->update();
        } catch (Throwable $e) {
            Tasks::log(entry: 'Dashboard: the jobs could not be read: ' . $e::class . ': ' . ErrorText::of($e), priority: Log::ERROR);

            return [];
        }

        $jobs = $update === null ? [] : [[
            'text' => Text::sprintf('COM_ALFA_DASHCARD_RUNNER_UPDATE', $update['done'], $update['total']),
            'url' => Route::link('administrator', AttentionStrip::PAGE, false),
        ]];

        foreach ($rows as $row) {
            if ($update !== null && \in_array((int) $row['id'], $update['jobs'], true)) {
                continue;
            }

            $jobs[] = [
                // A job its extension cannot run says why it waits, in place of a start it will not keep.
                'text' => Text::sprintf('COM_ALFA_DASHCARD_RUNNER_JOB', $row['labelText'], (string) ($row['waits'] ?? '') !== '' ? $row['waits'] : $row['progressText']),
                'url' => Route::link('administrator', 'index.php?option=com_alfa&view=tasks&job=' . (int) $row['id'], false),
            ];
        }

        return $jobs;
    }

    /**
     * The stats service over the period this viewer chose, built once and shared, so
     * every card on the screen resolves the same window rather than each its own.
     *
     *
     * @since  2.0.0
     */
    private function stats(): DashboardStatsService
    {
        return $this->stats ??= new DashboardStatsService(DashboardPeriod::days());
    }

    /**
     * The same readings, shaped for `card.chart`.
     *
     *
     * @since  2.0.0
     */
    private function cards(): StatsCards
    {
        return $this->cards ??= new StatsCards($this->stats());
    }

    /**
     * Core's tiles of the attention strip, declared as a plugin declares its own ({@see AttentionTile}): each finding the
     * Dashboard's figures keep, read from the figures, and the three stored checks, each read from its own result. Their
     * places are TILES: the money the shop holds or gave away first, then the money in play, then the rest.
     *
     * @param CollectCardsEvent $event The broadcast.
     *
     * @since  2.3.0
     */
    private function attentionTiles(CollectCardsEvent $event): void
    {
        $canSeeOrders = static fn (): bool => AlfaHelper::can(section: 'orders', action: 'view');
        $canSeeItems = static fn (): bool => $canSeeOrders() && AlfaHelper::can(section: 'items', action: 'view');
        // Each tile shows its data to a user who may view that data's own section: the out-of-stock and best-seller
        // findings are catalogue data, the promotion finding cart-rule data; the price check and the stock check open
        // pages that answer to core.admin alone.
        $canAdmin = static fn (): bool => (bool) Factory::getApplication()->getIdentity()?->authorise('core.admin', 'com_alfa');
        $gates = [
            'bestseller' => $canSeeItems,
            'outofstock' => $canSeeItems,
            'promo' => static fn (): bool => $canSeeOrders() && AlfaHelper::can(section: 'cartrules', action: 'view'),
            'prices' => $canAdmin,
            'stock' => $canAdmin,
        ];
        $figures = new DashboardFiguresStore();
        $checks = ['prices' => new PriceAuditStore(), 'stock' => new StockAuditStore(), 'reconciliation' => new ReconciliationStore()];

        foreach (self::TILES as $id => $ordering) {
            $event->attention(self::ID, $id)
                ->reads($checks[$id] ?? $figures)
                ->ordering($ordering)
                ->when($gates[$id] ?? $canSeeOrders)
                ->shows(isset($checks[$id])
                    ? fn (AttentionTile $tile, array $status) => $this->checkTile(tile: $tile, id: $id, status: $status)
                    : fn (AttentionTile $tile, array $status) => $this->figureTile(tile: $tile, id: $id, status: $status));
        }
    }

    /**
     * A finding of the figures, dressed: what kind of trouble it is, a number, a sentence that says what the number
     * means, and a verb that goes where it can be dealt with. Nothing when the figures keep no such finding for the
     * viewer's period: the tile is then not drawn, a dashboard that reports daily that everything is fine being one
     * nobody reads.
     *
     * The SERVICE decides what is true; this decides how it reads. Severity is a presentation judgement ("money taken
     * and nothing shipped" is a different colour from "five products are out of stock"), so it lives here and not in
     * the query.
     *
     * @param AttentionTile $tile The tile.
     * @param string $id The finding's key.
     * @param array $status The figures' status (DashboardFiguresStore::status()).
     *
     * @since  2.3.0
     */
    private function figureTile(AttentionTile $tile, string $id, array $status): void
    {
        $figures = (array) ($status['summary']['figures'] ?? []);
        $days = $this->stats()->days();
        $finding = null;

        // The findings as the Dashboard's job kept them for the viewer's period, and those of no period.
        foreach ([...(array) ($figures['any'] ?? []), ...(array) ($figures['periods'][$days]['signals'] ?? [])] as $signal) {
            if (($signal['key'] ?? '') === $id) {
                $finding = $signal;

                break;
            }
        }

        if ($finding === null) {
            return;
        }

        $extra = (array) ($finding['extra'] ?? []);
        $count = (int) ($finding['count'] ?? 0);
        $money = $this->cards()->money((float) ($finding['money'] ?? 0.0));

        // WHERE A TILE LANDS IS THE LIST, ALREADY NARROWED TO THE FINDING: the same predicate the figure was counted
        // with, as that list's own filter, so what the merchant reads here is what they see there. Only the keys named
        // travel: the request replaces the list's remembered filters, so a stale status or search left behind last week
        // cannot shrink the landing.
        $window = 'past_' . $days . 'days';
        // The money on a tile is the shop currency's; orders in other currencies are counted, and said so.
        $others = static fn (int $n): string => $n > 0 ? ' ' . Text::plural('COM_ALFA_DASHCARD_ATTENTION_OTHERS', $n) : '';
        // An order that names no currency is counted, has no value to add, and is said to have none.
        $noCurrency = static fn (int $n): string => $n > 0 ? ' ' . Text::plural('COM_ALFA_DASHCARD_ATTENTION_NO_CURRENCY', $n) : '';
        // The best seller and the promotion open an edit screen; a viewer who may see the data but not edit it keeps the
        // tile without the link. They open through the edit task, which checks the record out and clears a post kept
        // for another record.
        $canEditItems = AlfaHelper::can(section: 'items', action: 'edit');
        $canEditCartrules = AlfaHelper::can(section: 'cartrules', action: 'edit');

        // The weight is the service's own ranking tier, as a colour: red for money the shop holds or gave away, amber
        // for money in play, blue for housekeeping nobody has paid for yet.
        match ($id) {
            // Money in, nothing out. Red on any shop.
            'unfulfilled' => $tile->severity('danger')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_UNFULFILLED'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_UNFULFILLED', $money, (int) ($extra['hours'] ?? 0)) . $others((int) ($extra['others'] ?? 0)) . $noCurrency((int) ($extra['noCurrency'] ?? 0)))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ORDERS'), self::list(view: 'orders', filter: ['payment' => 'paid', 'fulfilment' => 'unshipped', 'waiting' => 'untouched_48', 'date_range' => '', 'date_start' => '', 'date_end' => ''])),
            // Still winnable, which is why the value is stated and not just the count.
            'unpaid' => $tile->severity('warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_UNPAID'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_UNPAID', $money, (int) ($extra['hours'] ?? 0)) . $others((int) ($extra['others'] ?? 0)) . $noCurrency((int) ($extra['noCurrency'] ?? 0)))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ORDERS'), self::list(view: 'orders', filter: ['payment' => 'unpaid', 'waiting' => 'placed_48', 'date_range' => $window])),
            // The finding a bare failure count cannot make: they have a culprit, and the list opens on that method's
            // failed attempts.
            'gateway' => $tile->severity('warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_GATEWAY'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_GATEWAY', (int) ($extra['total'] ?? 0), (string) ($extra['gateway'] ?? ''), (int) ($extra['share'] ?? 0)))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_PAYMENTS'), self::list(view: 'orders', filter: ['payment' => 'failed', 'date_range' => $window] + ((int) ($extra['method_id'] ?? 0) > 0 ? ['id_payment_method' => (int) $extra['method_id']] : []))),
            'failed' => $tile->severity('warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_FAILED'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_FAILED', $money, $days))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ORDERS'), self::list(view: 'orders', filter: ['payment' => 'failed', 'date_range' => $window])),
            // The cross-reference: what sells, against what is left of it.
            'bestseller' => $tile->severity('info')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_BESTSELLER'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_BESTSELLER', NotificationText::readParameter($extra['name'] ?? ''), $money)
                    . ((int) ($extra['more'] ?? 0) > 0 ? ' ' . Text::plural('COM_ALFA_DASHCARD_ATTENTION_BESTSELLER_MORE', (int) $extra['more']) : ''))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ITEM'), $canEditItems ? Route::link('administrator', AlfaHelper::withReturn('index.php?option=com_alfa&task=item.edit&id=' . (int) ($extra['id'] ?? 0)), false) : ''),
            'outofstock' => $tile->severity('info')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_OUTOFSTOCK'))
                ->figure(StatsCards::count($count))
                ->sentence(Text::_('COM_ALFA_DASHCARD_ATTENTION_OUTOFSTOCK'))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ITEMS'), self::list(view: 'items', filter: ['stock' => 'out', 'state' => 1])),
            // A rule that gave away at least as much as it brought in.
            'promo' => $tile->severity('danger')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_PROMO'))
                ->figure($money)
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_PROMO', (string) ($extra['name'] ?? ''), $this->cards()->money((float) ($extra['revenue'] ?? 0.0)), $count)
                    . ((int) ($extra['more'] ?? 0) > 0 ? ' ' . Text::plural('COM_ALFA_DASHCARD_ATTENTION_PROMO_MORE', (int) $extra['more']) : ''))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_CARTRULE'), $canEditCartrules ? Route::link('administrator', AlfaHelper::withReturn('index.php?option=com_alfa&task=cartrule.edit&id=' . (int) ($extra['id'] ?? 0)), false) : ''),
            'refunds' => $tile->severity('warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_REFUNDS'))
                ->figure('+' . StatsCards::count($count) . '%')
                ->sentence(Text::sprintf('COM_ALFA_DASHCARD_ATTENTION_REFUNDS', $money, $this->cards()->money((float) ($extra['previous'] ?? 0.0)), $days))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_DOCUMENTS'), self::list(view: 'orders', filter: ['payment' => 'refunded', 'date_range' => $window])),
            default => $tile,
        };
    }

    /**
     * A stored check's tile, read from its result as its job last kept it: there only when it has something to act on
     * (the store's attention(): a kept result with a finding, or a last run that failed). The findings are the figure
     * (none when a failed run is all there is to tell) and the largest kinds the lines, each leading to its own place;
     * the check's page is the verb. Where the check stands is the line every tile has under its lines.
     *
     * @param AttentionTile $tile The tile.
     * @param string $id prices, stock or reconciliation.
     * @param array $status The check's status (StoredResult::status()).
     *
     * @since  2.3.0
     */
    private function checkTile(AttentionTile $tile, string $id, array $status): void
    {
        $store = match ($id) {
            'prices' => PriceAuditStore::class,
            'stock' => StockAuditStore::class,
            default => ReconciliationStore::class,
        };
        $attention = $store::attention(status: $status);
        $counts = $attention['counts'];

        if ($counts === [] && $attention['failure'] === '') {
            return;
        }

        $failed = ($status['state'] ?? '') === StoredResult::STATE_FAILED;
        $count = (int) array_sum($counts);
        $tile->figure($count > 0 ? StatsCards::count($count) : '');

        if ($id === 'prices') {
            $summary = (array) ($status['summary'] ?? []);
            $tile->severity($failed ? 'danger' : 'warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_PRICES'))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_PRICES'), Route::link('administrator', 'index.php?option=com_alfa&view=priceaudit', false));

            foreach ($this->priceLines(counts: $counts, building: (bool) ($summary['index']['building'] ?? false), share: (string) ($summary['options']['large_share'] ?? PriceAudit::LARGE_SHARE_DEFAULT)) as $line) {
                $tile->line($line['text'], $line['url']);
            }

            return;
        }

        if ($id === 'stock') {
            $tile->severity($failed ? 'danger' : 'warning')
                ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_STOCK'))
                ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_STOCK'), Route::link('administrator', 'index.php?option=com_alfa&view=inventoryaudit', false));

            foreach ($this->stockLines(counts: $counts) as $line) {
                $tile->line($line['text'], $line['url']);
            }

            return;
        }

        // The orders' reconciliation check: its kinds lead to the orders list with that filter on.
        $tile->severity($failed || isset($counts[ReconciliationStore::SECTION_NEEDS]) ? 'danger' : 'warning')
            ->kind(Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_RECONCILIATION'))
            ->link(Text::_('COM_ALFA_DASHCARD_ATTENTION_GO_ORDERS'), self::list(view: 'orders', filter: [(isset($counts[ReconciliationStore::SECTION_OVERPAID]) && !isset($counts[ReconciliationStore::SECTION_NEEDS]) ? 'overpaid' : 'reconciliation') => 1, 'date_range' => '', 'date_start' => '', 'date_end' => '']));

        foreach ($this->reconciliationLines(counts: $counts) as $line) {
            $tile->line($line['text'], $line['url']);
        }
    }

    /**
     * A list's address with its filter on, routed: where a tile and its lines land.
     *
     * @param string $view The list.
     * @param array $filter The filter, the keys named only.
     *
     * @since  2.3.0
     */
    private static function list(string $view, array $filter): string
    {
        return Route::link('administrator', 'index.php?option=com_alfa&view=' . $view . '&' . http_build_query(['filter' => $filter]), false);
    }

    /**
     * The Prices tile's lines: one short phrase a kind of finding with its count, the largest first, each leading to
     * that section of the price check (its anchor on the page). A check never run has no tile, so no line for it.
     *
     * @param array<string, int> $counts The kinds of finding and their counts.
     * @param bool $building Whether the price index was being built when the check ran.
     * @param string $share The share above which a price change is large, as the check was run with.
     *
     * @return list<array{text: string, url: string}>
     *
     * @since  2.3.0
     */
    private function priceLines(array $counts, bool $building, string $share): array
    {
        $page = Route::link('administrator', 'index.php?option=com_alfa&view=priceaudit', false);
        $lines = [];

        foreach (self::largestFirst(counts: $counts) as $key => $count) {
            $lines[] = [
                'text' => NotificationText::readParameter(PriceAudit::sentenceOf(counts: [(string) $key => (int) $count], building: $building, share: $share)),
                'url' => $page . '#price-audit-' . (string) $key,
            ];
        }

        return $lines;
    }

    /**
     * The Stock tile's lines: one a category of inconsistency with its count, the largest first, each leading to that
     * section of the stock check. A check never run has no tile, so no line for it.
     *
     * @param array<string, int> $counts The categories of inconsistency and their counts.
     *
     * @return list<array{text: string, url: string}>
     *
     * @since  2.3.0
     */
    private function stockLines(array $counts): array
    {
        $page = Route::link('administrator', 'index.php?option=com_alfa&view=inventoryaudit', false);
        $lines = [];

        foreach (self::largestFirst(counts: $counts) as $category => $count) {
            $lines[] = [
                'text' => NotificationText::readParameter(StockAuditStore::sentence(counts: [(string) $category => (int) $count])),
                'url' => $page . '&section=' . (string) $category . '#inventory-audit-section-' . (string) $category,
            ];
        }

        return $lines;
    }

    /**
     * The Reconciliation tile's lines: one a kind (the orders that need reconciliation, the overpaid ones) with its
     * count, the largest first, each leading to the orders list with that filter on.
     *
     * @param array<string, int> $counts The kinds and their counts.
     *
     * @return list<array{text: string, url: string}>
     *
     * @since  2.3.0
     */
    private function reconciliationLines(array $counts): array
    {
        $lines = [];

        foreach (self::largestFirst(counts: $counts) as $section => $count) {
            $lines[] = [
                'text' => NotificationText::readParameter(ReconciliationStore::sentence(counts: [(string) $section => (int) $count])),
                'url' => self::list(view: 'orders', filter: [($section === ReconciliationStore::SECTION_NEEDS ? 'reconciliation' : 'overpaid') => 1, 'date_range' => '', 'date_start' => '', 'date_end' => '']),
            ];
        }

        return $lines;
    }

    /**
     * Kinds of finding by their counts, the largest first (in their own order where two are equal).
     *
     * @param array<string, int> $counts The kinds and their counts.
     *
     * @return array<string, int>
     *
     * @since  2.3.0
     */
    private static function largestFirst(array $counts): array
    {
        arsort($counts, SORT_NUMERIC);

        return $counts;
    }

    /**
     * @since  2.0.0
     */
    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * The Dashboard's figures as its job last kept them (DashboardFiguresStore), read once a request; empty before the
     * job first ran.
     *
     * @since  2.3.0
     */
    private function figures(): array
    {
        return $this->figures ??= (new DashboardFiguresStore())->figures() ?? [];
    }

    /**
     * A tile's figure as kept: a count, grouped as the screen prints numbers; a dash before the figures were first
     * computed.
     *
     * @param string $name orders_today, orders_awaiting or low_stock.
     *
     * @since  2.3.0
     */
    private function tile(string $name): string
    {
        $value = $this->figures()['tiles'][$name] ?? null;

        return $value === null ? '-' : StatsCards::count((int) $value);
    }

    /**
     * Today's settled takings as kept, in the store's own currency, with a note when other currencies also sold; a
     * dash before the figures were first computed.
     *
     * Money rule, kept literally: takings are summed PER CURRENCY and the tile shows the store's own, so a shop that
     * also sold in another currency is told so instead of being handed a number that means nothing.
     *
     * @since  2.3.0
     */
    private function takingsTile(): string
    {
        $takings = $this->figures()['tiles']['takings_today'] ?? null;

        if (!\is_array($takings)) {
            return '-';
        }

        $money = Money::of((float) ($takings['amount'] ?? 0.0), Currency::getDefault())->format();
        $others = (int) ($takings['others'] ?? 0);

        return $others === 0 ? $money : $money . ' ' . Text::plural('COM_ALFA_DASHCARD_TAKINGS_OTHER_CURRENCIES', $others);
    }

    /**
     * The takings hero over the viewer's period, from the takings kept for it; no card before the figures were first
     * computed.
     *
     * @since  2.3.0
     */
    private function trendCard(): array
    {
        $money = $this->figures()['periods'][$this->stats()->days()]['money'] ?? null;

        return \is_array($money) && isset($money['labels']) ? $this->cards()->trendOf(money: $money) : [];
    }

    /**
     * The last few orders, already shaped for the layout that lists them.
     *
     *
     * @since  2.0.0
     */
    private function latestOrders(): array
    {
        $db = $this->db();

        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('o.id'),
                $db->quoteName('o.reference'),
                $db->quoteName('o.created'),
                // The order's own customer snapshot: guests have a name here too.
                $db->quoteName('o.customer_name', 'customer'),
                $db->quoteName('s.color'),
                $db->quoteName('s.bg_color'),
            ])
            ->from($db->quoteName('#__alfa_orders', 'o'))
            ->join('LEFT', $db->quoteName('#__alfa_orders_statuses', 's'), 's.id = o.id_order_status')
            ->where($db->quoteName('o.state') . ' <> -2')
            ->order($db->quoteName('o.id') . ' DESC')
            ->setLimit(self::LATEST_ROWS);

        // The status name lives in the per-language auxiliary tables, so it comes
        // through the same join every other list uses, never a raw column read.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         's',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_orders_statuses',
            langPrimaryColumn: 'id_orderstatus',
            fields:            ['name'],
        );

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $out = [];

        // The card is shown with orders.view; a row opens the order's edit screen, so its link
        // is offered only with orders.edit.
        $canEditOrders = AlfaHelper::can(section: 'orders', action: 'edit');

        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'number' => (string) ($row->reference ?: ('#' . (int) $row->id)),
                'customer' => (string) ($row->customer ?: Text::_('COM_ALFA_DASHCARD_GUEST')),
                'created' => (string) $row->created,
                'status' => (string) ($row->name ?? ''),
                'color' => (string) ($row->color ?? ''),
                'bg_color' => (string) ($row->bg_color ?? ''),
                'url' => $canEditOrders ? Route::link('administrator', AlfaHelper::withReturn('index.php?option=com_alfa&task=order.edit&id=' . (int) $row->id), false) : '',
            ];
        }

        return $out;
    }
}
