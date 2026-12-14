<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\Actionlog\Alfa\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Catalog\CombinationsChangedEvent;
use Alfa\Component\Alfa\Administrator\Event\General\RecordsChangedEvent;
use Alfa\Component\Alfa\Administrator\Event\Orders\OrderActivityEvent;
use Alfa\Component\Alfa\Administrator\Helper\ActionLogHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesState;
use Joomla\CMS\Event\Model\AfterChangeStateEvent;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\BeforeDeleteEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * Who of the staff did what in the shop, in Joomla's User Actions Log: the records of the catalogue and its settings
 * added, saved, deleted, published and unpublished, the orders created, edited and moved to another status, and the
 * payments, refunds and parcels staff record on an order, change and delete.
 *
 * Heard where every screen and the REST API save alike, never at a screen: the records' models save, delete and change
 * state through Joomla's, whose events say it (context com_alfa.<entity>); a product's variant by
 * {@see CombinationsChangedEvent}; what is saved without Joomla's save (a list's quick edit, a batch, the Featured
 * star, a product's options, a field's values, the REST API's units batch) by {@see RecordsChangedEvent}; and an order
 * by its own timeline ({@see OrderActivityEvent}), which every act on it is written on.
 *
 * Staff alone: a person signed in to the administrator or the REST API. A shopper, the background work (which runs as
 * nobody), the console and the installer write nothing. One entry for a record and what was done to it in a request,
 * however many writes it took. An entry names the record and links to it; an order is named by its number, never by its
 * customer. A payment, a refund or a parcel is recorded when a person wrote it ({@see OrderActivityEvent::byHand()}),
 * by its number, its method and its order. What other code of Alfa Commerce records itself is left to it: a payment or
 * shipping plugin's own acts, disputes, a cart taken over and the order placed from it, Clear everything. Joomla
 * records the saving of the Options.
 *
 * @since  3.0.0
 */
final class Alfa extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The records followed, by the name Joomla's contexts give them, and where each has its name: the table, the
     * column of its language table that names the record ('' for a name in the table itself) and the name's column.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     *
     * @since  3.0.0
     */
    private const RECORDS = [
        'item' => ['#__alfa_items', 'id_item', 'name'],
        'category' => ['#__alfa_categories', 'id_category', 'name'],
        'manufacturer' => ['#__alfa_manufacturers', 'id_manufacturer', 'name'],
        'label' => ['#__alfa_labels', 'id_label', 'name'],
        'pagesection' => ['#__alfa_page_sections', 'id_page_section', 'title'],
        'itemfield' => ['#__alfa_item_fields', 'id_item_field', 'name'],
        'discount' => ['#__alfa_discounts', 'id_discount', 'name'],
        'cartrule' => ['#__alfa_cart_rules', 'id_cart_rule', 'name'],
        'tax' => ['#__alfa_taxes', 'id_tax', 'name'],
        'payment' => ['#__alfa_payments', 'id_payment', 'name'],
        'shipment' => ['#__alfa_shipments', 'id_shipment', 'name'],
        'usergroup' => ['#__alfa_usergroups', '', ''],
        'place' => ['#__alfa_places', 'id_place', 'name'],
        'currency' => ['#__alfa_currencies', '', 'name'],
        'location' => ['#__alfa_inventory_locations', '', 'title'],
    ];

    /**
     * The entries of an order's timeline that are an edit of it.
     *
     * @var list<string>
     *
     * @since  3.0.0
     */
    private const ORDER_EDITS = [
        'order.edited', 'order.customer_changed', 'item.added', 'item.edited', 'item.deleted',
    ];

    /**
     * The entries of an order's timeline about a payment or a parcel, by what they say, and the kind of method each is
     * of ({@see self::METHODS}).
     *
     * @var array<string, array{0: string, 1: string}>
     *
     * @since  2.3.0
     */
    private const ORDER_MONEY = [
        'payment.added' => ['PAYMENT_ADDED', 'payment'],
        'payment.edited' => ['PAYMENT_EDITED', 'payment'],
        'payment.deleted' => ['PAYMENT_DELETED', 'payment'],
        'payment.refunded' => ['PAYMENT_REFUNDED', 'payment'],
        'payment.refund_reserved' => ['PAYMENT_REFUND_PENDING', 'payment'],
        'payment.refund_reversed' => ['PAYMENT_REFUND_REVERSED', 'payment'],
        'payment.refund_report_reconciled' => ['PAYMENT_REPORT_RECONCILED', 'payment'],
        'payment.refund_report_dismissed' => ['PAYMENT_REPORT_DISMISSED', 'payment'],
        'shipment.added' => ['SHIPMENT_ADDED', 'shipment'],
        'shipment.edited' => ['SHIPMENT_EDITED', 'shipment'],
        'shipment.deleted' => ['SHIPMENT_DELETED', 'shipment'],
    ];

    /**
     * Where an order keeps the method of a payment or a parcel: its rows, the name they keep and the method's number,
     * which an entry's facts give by the same names.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     *
     * @since  2.3.0
     */
    private const METHODS = [
        'payment' => ['#__alfa_order_payments', 'payment_method', 'id_payment_method'],
        'shipment' => ['#__alfa_order_shipments', 'shipment_method_name', 'id_shipment_method'],
    ];

    /**
     * What was recorded in this request: the record and what was done to it, true, or for a save whether it said the
     * prices changed.
     *
     * @var array<string, bool>
     *
     * @since  3.0.0
     */
    private array $recorded = [];

    /**
     * The names of the records about to be deleted, which nobody can read after.
     *
     * @var array<string, string>
     *
     * @since  3.0.0
     */
    private array $names = [];

    /**
     * The state of the prices of the products about to be saved, their variants' included.
     *
     * @var array<int, array<string, string>>
     *
     * @since  3.0.0
     */
    private array $prices = [];

    /**
     * The events this plugin hears.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentBeforeSave' => 'onContentBeforeSave',
            'onContentAfterSave' => 'onContentAfterSave',
            'onContentBeforeDelete' => 'onContentBeforeDelete',
            'onContentAfterDelete' => 'onContentAfterDelete',
            'onContentChangeState' => 'onContentChangeState',
            CombinationsChangedEvent::NAME => 'onCombinationsChanged',
            RecordsChangedEvent::NAME => 'onRecordsChanged',
            OrderActivityEvent::NAME => 'onOrderActivity',
        ];
    }

    /**
     * A product is about to be saved: the state of its prices, to say after the save whether it changed them.
     *
     * @param BeforeSaveEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onContentBeforeSave(BeforeSaveEvent $event): void
    {
        if ($event->getContext() !== 'com_alfa.item' || $event->getIsNew() || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event): void {
            $id = (int) ($event->getItem()->id ?? 0);
            $this->prices[$id] = $this->pricesOf(itemId: $id);
        });
    }

    /**
     * A record was added or saved.
     *
     * @param AfterSaveEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onContentAfterSave(AfterSaveEvent $event): void
    {
        $entity = self::entityOf(context: $event->getContext());

        if ($entity === null || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event, $entity): void {
            $id = (int) ($event->getItem()->id ?? 0);
            $title = $this->nameIn(entity: $entity, data: (array) $event->getData()) ?: $this->nameOf(entity: $entity, id: $id);

            if ($event->getIsNew()) {
                $this->record(entity: $entity, id: $id, act: 'ADDED', title: $title);
                // What follows in the request is the rest of the same new record.
                $this->recorded[$entity . ':' . $id] = true;

                return;
            }

            $repriced = isset($this->prices[$id]) && $entity === 'item' && $this->pricesOf(itemId: $id) !== $this->prices[$id];
            unset($this->prices[$id]);
            $this->recordSave(entity: $entity, id: $id, repriced: $repriced, title: $title);
        });
    }

    /**
     * A record is about to be deleted: its name, while it can be read.
     *
     * @param BeforeDeleteEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onContentBeforeDelete(BeforeDeleteEvent $event): void
    {
        $entity = self::entityOf(context: $event->getContext());

        if ($entity === null || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event, $entity): void {
            $id = (int) ($event->getItem()->id ?? 0);
            $this->names[$entity . ':' . $id] = $this->nameOf(entity: $entity, id: $id);
        });
    }

    /**
     * A record was deleted.
     *
     * @param AfterDeleteEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onContentAfterDelete(AfterDeleteEvent $event): void
    {
        $entity = self::entityOf(context: $event->getContext(), orders: true);

        if ($entity === null || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event, $entity): void {
            $id = (int) ($event->getItem()->id ?? 0);
            $this->record(entity: $entity, id: $id, act: 'DELETED', title: $this->names[$entity . ':' . $id] ?? '#' . $id);
        });
    }

    /**
     * Records were published, unpublished, archived or moved to the trash; an order, moved to the trash or out of it.
     *
     * @param AfterChangeStateEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onContentChangeState(AfterChangeStateEvent $event): void
    {
        $entity = self::entityOf(context: $event->getContext(), orders: true);
        $act = match ($event->getValue()) {
            1 => $entity === 'order' ? 'RESTORED' : 'PUBLISHED',
            0 => 'UNPUBLISHED',
            2 => 'ARCHIVED',
            -2 => 'TRASHED',
            default => null,
        };

        if ($entity === null || $act === null || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event, $entity, $act): void {
            foreach (array_map('intval', $event->getPks()) as $id) {
                $this->record(entity: $entity, id: $id, act: $act, title: $this->nameOf(entity: $entity, id: $id));
            }
        });
    }

    /**
     * A product's variants were added, saved or removed on their own: the product was saved.
     *
     * @param CombinationsChangedEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onCombinationsChanged(CombinationsChangedEvent $event): void
    {
        if ($this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event): void {
            $this->recordSave(entity: 'item', id: $event->itemId(), repriced: $event->pricesChanged());
        });
    }

    /**
     * Records were saved without Joomla's save.
     *
     * @param RecordsChangedEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onRecordsChanged(RecordsChangedEvent $event): void
    {
        $entity = self::entityOf(context: 'com_alfa.' . $event->entity());

        if ($entity === null || $this->staff() === null) {
            return;
        }

        $this->quietly(work: function () use ($event, $entity): void {
            foreach ($event->ids() as $id) {
                $this->recordSave(entity: $entity, id: $id, repriced: $event->pricesChanged());
            }
        });
    }

    /**
     * Something was written on an order's timeline: the order created, edited or moved to another status by the person
     * signed in. An order placed from a cart taken over has the takeover's own entry.
     *
     * @param OrderActivityEvent $event The event.
     *
     * @since  3.0.0
     */
    public function onOrderActivity(OrderActivityEvent $event): void
    {
        $staff = $this->staff();

        if ($staff === null || $event->actorId() !== (int) $staff->id) {
            return;
        }

        $id = $event->orderId();
        $facts = $event->facts();

        $this->quietly(work: function () use ($event, $staff, $id, $facts): void {
            if ($event->activity() === 'order.created') {
                // The lines and parcels written with the order are not an edit of it.
                $this->recorded['order:' . $id] = true;

                if (empty($facts['taken_over'])) {
                    $this->record(entity: 'order', id: $id, act: 'ADDED', title: '#' . $id);
                }

                return;
            }

            if ($event->activity() === 'order.status_changed') {
                // A payment plugin may move an order in the request of the person who used it: that is its act.
                if (($facts['actor'] ?? '') === 'user:' . (int) $staff->id) {
                    $this->record(
                        entity: 'order',
                        id: $id,
                        act: 'ORDER_STATUS',
                        title: '#' . $id,
                        more: ['from' => $this->statusName(id: (int) ($facts['old_status'] ?? 0)), 'to' => $this->statusName(id: (int) ($facts['new_status'] ?? 0))],
                    );
                }

                return;
            }

            if (isset(self::ORDER_MONEY[$event->activity()])) {
                if ($event->byHand()) {
                    $this->record(
                        entity: 'order',
                        id: $id,
                        act: self::ORDER_MONEY[$event->activity()][0],
                        title: '#' . $id,
                        more: ['number' => (string) $event->entityId(), 'method' => $this->methodOf(event: $event)],
                    );
                }

                return;
            }

            if (\in_array($event->activity(), self::ORDER_EDITS, true)) {
                $this->recordSave(entity: 'order', id: $id, repriced: false, title: '#' . $id);
            }
        });
    }

    /**
     * Who acts, when it is somebody of the staff: signed in to the administrator or the REST API. Null for a shopper,
     * the background work, the console, and while an extension is installed or updated.
     *
     * @since  3.0.0
     */
    private function staff(): ?User
    {
        $app = $this->getApplication();

        if ($app === null || (!$app->isClient('administrator') && !$app->isClient('api'))) {
            return null;
        }

        if (\in_array($app->getInput()->getCmd('option'), ['com_installer', 'com_joomlaupdate'], true)) {
            return null;
        }

        $user = $app->getIdentity();

        return $user !== null && (int) $user->id > 0 ? $user : null;
    }

    /**
     * The kind of record a context of Joomla's events names, null for one not followed.
     *
     * @param string $context The context, com_alfa.item.
     * @param bool $orders Whether an order is followed here: what is saved of one is told by its timeline.
     *
     * @since  3.0.0
     */
    private static function entityOf(string $context, bool $orders = false): ?string
    {
        if (!str_starts_with($context, 'com_alfa.')) {
            return null;
        }

        $entity = substr($context, \strlen('com_alfa.'));

        return isset(self::RECORDS[$entity]) || ($orders && $entity === 'order') ? $entity : null;
    }

    /**
     * Record a save, once a request for a record; a later write of the request that changed the prices is recorded too,
     * when the save before it did not say so.
     *
     * @param string $entity The kind of record.
     * @param int $id The record.
     * @param bool $repriced Whether the save changed its prices.
     * @param string|null $title Its name; read when null.
     *
     * @since  3.0.0
     */
    private function recordSave(string $entity, int $id, bool $repriced, ?string $title = null): void
    {
        $said = $this->recorded[$entity . ':' . $id] ?? null;

        if ($said === true || ($said === false && !$repriced)) {
            return;
        }

        $this->recorded[$entity . ':' . $id] = $repriced;
        $this->record(entity: $entity, id: $id, act: $repriced ? 'UPDATED_PRICES' : 'UPDATED', title: $title ?? $this->nameOf(entity: $entity, id: $id));
    }

    /**
     * Write an entry, once a request for a record and what was done to it, after the commit of the write it records:
     * never for one rolled back, and never able to end its transaction.
     *
     * @param string $entity The kind of record.
     * @param int $id The record.
     * @param string $act What was done, as the language key ends.
     * @param string $title The record's name.
     * @param array<string, string> $more The sentence's other facts.
     *
     * @since  3.0.0
     */
    private function record(string $entity, int $id, string $act, string $title, array $more = []): void
    {
        $staff = $this->staff();
        $key = $entity . ':' . $id . ':' . $act . ($more === [] ? '' : ':' . implode('>', $more));

        if ($staff === null || $id <= 0 || isset($this->recorded[$key])) {
            return;
        }

        $this->recorded[$key] = true;
        $facts = [
            'action' => strtolower($act),
            'type' => 'PLG_ACTIONLOG_ALFA_TYPE_' . strtoupper($entity),
            'id' => $id,
            'title' => $title,
            'itemlink' => 'index.php?option=com_alfa&task=' . $entity . '.edit&id=' . $id,
        ] + $more;

        PostCommit::defer(
            db: TransactionState::driver(db: $this->getDatabase()),
            label: 'the action log of ' . $entity . ' #' . $id,
            work: static function () use ($entity, $act, $facts, $id, $staff): void {
                ActionLogHelper::write(extension: 'com_alfa.' . $entity, languageKey: 'PLG_ACTIONLOG_ALFA_' . $act, facts: $facts, itemId: $id, actor: $staff);
            },
        );
    }

    /**
     * The language names are written in: the one the person who acts works in. An entry keeps its words as they were
     * written, so it is read in the language of the screen the act was done on.
     *
     * @since  2.3.0
     */
    private function language(): string
    {
        return $this->getApplication()?->getLanguage()->getTag() ?? MultilingualHelper::getDefaultLanguageCode();
    }

    /**
     * The name a save gives a record, from what was saved, where its table may not hold it yet: in the language of the
     * person who acts, or the site's default one.
     *
     * @param string $entity The kind of record.
     * @param array $data The saved data.
     *
     * @return string The name; '' when the data does not give it.
     *
     * @since  3.0.0
     */
    private function nameIn(string $entity, array $data): string
    {
        [, $key, $column] = self::RECORDS[$entity];

        if ($column === '') {
            return '';
        }

        $named = $key === '' ? [$column] : array_map(
            static fn (string $tag): string => MultilingualHelper::buildLangFieldKey(field: $column, tag: $tag),
            [$this->language(), MultilingualHelper::getDefaultLanguageTag()],
        );

        foreach ($named as $field) {
            $name = \is_string($data[$field] ?? null) ? trim(strip_tags($data[$field])) : '';

            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * A record's name, in the language of the person who acts or the site's default one; an order's number.
     *
     * @param string $entity The kind of record.
     * @param int $id The record.
     *
     * @return string The name, '#7' when it has none.
     *
     * @since  3.0.0
     */
    private function nameOf(string $entity, int $id): string
    {
        if ($entity === 'order') {
            return '#' . $id;
        }

        [$table, $key, $column] = self::RECORDS[$entity];
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->from($db->quoteName($table, 'a'))
            ->where($db->quoteName('a.id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        $name = match (true) {
            $key !== '' => MultilingualHelper::getTranslatedValue(id: $id, tableName: $table, primaryColumnName: $key, field: $column, langTag: $this->language()),
            $entity === 'usergroup' => (string) $db->setQuery($query->select($db->quoteName('g.title'))
                ->join('INNER', $db->quoteName('#__usergroups', 'g'), $db->quoteName('g.id') . ' = ' . $db->quoteName('a.usergroup_id')))->loadResult(),
            default => (string) $db->setQuery($query->select($db->quoteName('a.' . $column)))->loadResult(),
        };
        $name = trim(strip_tags($name));

        return $name !== '' ? $name : '#' . $id;
    }

    /**
     * An order status by name, in the language of the person who acts or the site's default one; '#7' for one deleted.
     *
     * @param int $id The status.
     *
     * @since  3.0.0
     */
    private function statusName(int $id): string
    {
        $name = MultilingualHelper::getTranslatedValue(id: $id, tableName: '#__alfa_orders_statuses', primaryColumnName: 'id_orderstatus', field: 'name', langTag: $this->language());

        return $name !== '' ? $name : '#' . $id;
    }

    /**
     * The method of the payment or the parcel an entry is about, by the name the order keeps, said in the language of
     * the person who acts: an order placed in another language keeps the method's name in that one. A method renamed
     * or deleted since keeps the order's name for it.
     *
     * @param OrderActivityEvent $event The entry: its facts, or the row where they hold only what changed.
     *
     * @return string The name, '-' where the order keeps none.
     *
     * @since  2.3.0
     */
    private function methodOf(OrderActivityEvent $event): string
    {
        $kind = self::ORDER_MONEY[$event->activity()][1];
        [$rows, $nameColumn, $methodColumn] = self::METHODS[$kind];
        $facts = $event->facts();

        if (!\is_string($facts[$nameColumn] ?? null) || !is_numeric($facts[$methodColumn] ?? null)) {
            $id = $event->entityId();
            $db = $this->getDatabase();
            $row = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName([$nameColumn, $methodColumn]))
                    ->from($db->quoteName($rows))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $id, ParameterType::INTEGER),
            )->loadAssoc() ?: [];
            $facts = [
                $nameColumn => \is_string($facts[$nameColumn] ?? null) ? $facts[$nameColumn] : (string) ($row[$nameColumn] ?? ''),
                $methodColumn => $row[$methodColumn] ?? $facts[$methodColumn] ?? 0,
            ];
        }

        $plain = static fn (mixed $name): string => trim(strip_tags((string) $name));
        $name = $plain($facts[$nameColumn]);
        [$table, $key, $column] = self::RECORDS[$kind];
        $names = is_numeric($facts[$methodColumn])
            ? array_map($plain, array_column(MultilingualHelper::getFieldTranslations(id: (int) $facts[$methodColumn], tableName: $table, primaryColumnName: $key, field: $column), 'value', 'tag'))
            : [];

        if ($name !== '' && \in_array($name, $names, true)) {
            $name = ($names[$this->language()] ?? '') ?: $name;
        }

        return $name ?: '-';
    }

    /**
     * The state of every price row of a product, its variants' included.
     *
     * @param int $itemId The product.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    private function pricesOf(int $itemId): array
    {
        $db = $this->getDatabase();
        $variants = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('item_id') . ' = :item')
                ->bind(':item', $itemId, ParameterType::INTEGER),
        )->loadColumn() ?: [];

        return PricesState::ofUnits([$itemId => array_fill_keys([0, ...array_map('intval', $variants)], true)]);
    }

    /**
     * Do a piece of the record and never stop the act it records: a failure is logged.
     *
     * @param callable(): void $work The work.
     *
     * @since  3.0.0
     */
    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            Log::add('An entry of the User Actions Log was not written: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
        }
    }
}
