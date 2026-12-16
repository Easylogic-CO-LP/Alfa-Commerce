<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model\Traits;

use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What a shipping or a payment method's model does for the products' and variants' own lists of its kind (ItemMethods),
 * one base for both models (ShipmentModel, PaymentModel), the kind theirs ({@see self::methodKind()}). A model that
 * uses it implements KeepsProductMethodLists, which its controllers read.
 *
 * Unpublishing, archiving and trashing a method change no product's list: a product limited to methods that are all
 * unpublished keeps its restriction, is shipped or paid with none meanwhile, and is again when one is published. Such a
 * change is warned of before it is made, on the method's form and in its list; a delete is judged on what the lists
 * say: no list names the methods, deleted; lists name them beside other methods, deleted once the request confirms it
 * and the lists keep their other methods; a list names nothing but them, refused, since a list with no row left would
 * mean every method.
 *
 * @since  3.0.0
 */
trait HasProductMethodListsTrait
{
    /**
     * The products the last save of this model left with no published method on their lists
     * ({@see self::leftWithoutPublished()}).
     *
     * @since 3.0.0
     */
    private int $leftWithout = 0;

    /**
     * The kind of method the model keeps.
     *
     * @since  3.0.0
     */
    abstract public function methodKind(): MethodKind;

    /**
     * A method that an order, or a payment or parcel of one, names is never deleted: the method's row is the only place
     * its plugin is written, and the order still needs it. The refusal says how many name it.
     *
     * @param int $id The method.
     *
     * @since  3.0.0
     */
    public function keptForGood(int $id): ?DeleteRefusedException
    {
        $kind = $this->methodKind();
        $db = $this->getDatabase();
        $naming = static fn (string $table): int => (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName($table))
                ->where($db->quoteName('id_' . $kind->value . '_method') . ' = ' . $id),
        )->loadResult();
        $orders = $naming('#__alfa_orders');
        $rows = $naming('#__alfa_order_' . $kind->listName());

        return $orders > 0 || $rows > 0
            ? DeleteRefusedException::of(sentence: Text::sprintf($kind->textKey('COM_ALFA_{KIND}_DELETE_HAS_ORDERS'), $id, $orders, $rows))
            : null;
    }

    /**
     * Whether no order names any of the methods to delete ({@see self::keptForGood()}); else the first refusal is the
     * model's error, which the back office prints and the REST delete answers 409.
     *
     * @param list<int> $pks The methods.
     *
     * @since  3.0.0
     */
    private function noOrderNames(array $pks): bool
    {
        foreach ($pks as $pk) {
            $kept = $this->keptForGood(id: $pk);

            if ($kept !== null) {
                $this->setError($kept);

                return false;
            }
        }

        return true;
    }

    /**
     * Method to change the published state of one or more records. A change that would leave products with no
     * published method on their lists, judged on the whole selection, is not made until the request confirms it (the
     * state unpublish.confirmed, set by the list's controller from the request, and over the REST API by force=1). The
     * back office is told how many products, with the link to them and the button that sends the same change again,
     * confirmed; the REST API answers the sentence with force=1 to send. The confirmed change is judged again.
     *
     * @param array &$pks A list of the primary keys to change.
     * @param int $value The value of the published state.
     *
     * @return bool True on success; false when the change waits for its confirmation, which is said.
     *
     * @since  3.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        $kind = $this->methodKind();
        $ids = array_values(array_filter(array_map('intval', (array) $pks), static fn (int $id): bool => $id > 0));
        $leaving = $this->leavingPublished(ids: $ids, state: (int) $value);

        if ($leaving['count'] > 0 && !$this->getState('unpublish.confirmed', false)) {
            $sentence = Text::plural($kind->textKey('COM_ALFA_{KIND}_UNPUBLISH_CONFIRM'), $leaving['count']);
            $app = Factory::getApplication();

            // The back office is shown the sentence with the button that sends its list task again, confirmed; the REST
            // API answers the refusal, with its way to confirm said last.
            if ($app->isClient('administrator')) {
                $app->enqueueMessage(
                    trim(htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8') . ' ' . $this->productsLink(ids: $leaving['ids'], list: ItemMethods::LIST_LEAVING))
                    . LayoutHelper::render(
                        'methods.unpublish_confirm',
                        ['kind' => $kind->value, 'ids' => $ids, 'state' => (int) $value],
                        null,
                        ['component' => 'com_alfa', 'client' => 1],
                    ),
                    'warning',
                );
            } else {
                $this->setError(new RefusedException(new Refusal(
                    code: 'unconfirmed',
                    sentence: $sentence,
                    status: Refusal::CONFLICT,
                    confirm: Text::_($kind->textKey('COM_ALFA_{KIND}_UNPUBLISH_CONFIRM_REST')),
                )));
            }

            return false;
        }

        return parent::publish($pks, $value);
    }

    /**
     * How many products the last save of this model left with no published method on their lists, by taking the method
     * out of the published state; 0 when it left none, or did not change the state. The REST answer says it
     * (meta.warnings).
     *
     * @since  3.0.0
     */
    public function leftWithoutPublished(): int
    {
        return $this->leftWithout;
    }

    /**
     * The warning of the method's form, before the save: when taking this published method out of the published state
     * would leave products with no published method on their lists, the note under its status says how many, with the
     * link to them, shown while another status is chosen, and the form posts back that it was shown
     * (unpublish_warned). Otherwise the note is taken off the form. Read for the form drawn in the back office only:
     * the form a save validates with keeps the field the warning posts back.
     *
     * @param Form $form The method's form.
     * @param int $id The method; 0 for a new one.
     * @param bool $loadData Whether the form is drawn with the method's data.
     *
     * @since  3.0.0
     */
    private function placeUnpublishWarning(Form $form, int $id, bool $loadData): void
    {
        $leaving = $loadData && $id > 0 && Factory::getApplication()->isClient('administrator')
            ? $this->leavingPublished(ids: [$id], state: 0)
            : ['ids' => [], 'count' => 0];

        if ($leaving['count'] <= 0) {
            $form->removeField(name: 'unpublish_warning');

            return;
        }

        $form->setFieldAttribute(
            name: 'unpublish_warning',
            attribute: 'description',
            value: trim(htmlspecialchars(Text::plural($this->methodKind()->textKey('COM_ALFA_{KIND}_UNPUBLISH_WARNING'), $leaving['count']), ENT_QUOTES, 'UTF-8')
                . ' ' . $this->productsLink(ids: $leaving['ids'], list: ItemMethods::LIST_LEAVING)),
        );
        $form->setValue(name: 'unpublish_warned', value: $leaving['count']);
    }

    /**
     * The save's judgement of a change of state, before anything is saved: a save that takes a published method out
     * of the published state while products' lists would keep no published method is warned of before it is made. The
     * method's form shows the warning as soon as another status is chosen, and posts back that it did
     * (unpublish_warned, taken off the data here). A save from a form that did not show it (the products came to name
     * the method since the form was drawn) is not made: the form comes back and shows it. Over REST the change is
     * made and its answer says it ({@see self::leftWithoutPublished()}).
     *
     * @param array &$data The data the save writes.
     *
     * @return int|null The products the save leaves with no published method, for {@see self::leftWithoutPublished()}
     *                  once it is saved; null when it is not made (the model's error says why).
     *
     * @since  3.0.0
     */
    private function unpublishOnSave(array &$data): ?int
    {
        $leaving = \array_key_exists('state', $data) && (int) ($data['id'] ?? 0) > 0
            ? $this->leavingPublished(ids: [(int) $data['id']], state: (int) $data['state'])
            : ['ids' => [], 'count' => 0];
        $warned = (int) ($data['unpublish_warned'] ?? 0) > 0;
        unset($data['unpublish_warned']);
        $this->leftWithout = 0;

        if ($leaving['count'] > 0 && !$warned && Factory::getApplication()->isClient('administrator')) {
            $this->setError(Text::plural($this->methodKind()->textKey('COM_ALFA_{KIND}_UNPUBLISH_SAVE_FIRST'), $leaving['count']));

            return null;
        }

        return $leaving['count'];
    }

    /**
     * The published methods among some that a change of state takes out of the published state, and the products the
     * change leaves with no published method on a list of theirs. Two indexed statements, read before the change.
     *
     * @param int[] $ids The methods the change is asked for.
     * @param int $state The state they are given.
     *
     * @return array{ids: int[], count: int}
     *
     * @since  3.0.0
     */
    private function leavingPublished(array $ids, int $state): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($state === 1 || $ids === []) {
            return ['ids' => [], 'count' => 0];
        }

        $kind = $this->methodKind();
        $db = $this->getDatabase();
        $published = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName($kind->methodTable()))
                ->whereIn($db->quoteName('id'), $ids)
                ->where($db->quoteName('state') . ' = 1'),
        )->loadColumn() ?: []);

        return ['ids' => $published, 'count' => ItemMethods::countLeftWithoutPublished(db: $db, kind: $kind, methodIds: $published)];
    }

    /**
     * What the delete of methods would do to the products' lists, judged inside the delete's transaction after the
     * methods' own rows were read locked: the delete of the WHOLE selection, since two methods that are each other's
     * only alternative on a product leave it none when both are chosen. A list that names nothing but the selection
     * refuses the delete (a list with no row left would mean every method, and a delete never turns a restriction into
     * none); lists that name the selection beside other methods lose it and keep the others, only when the request
     * confirms it (delete.confirmed), on every entry point.
     *
     * @param DatabaseInterface $db The delete's connection, inside its transaction.
     * @param int[] $pks The methods chosen.
     *
     * @return int The products whose remaining methods are all unpublished, counted before the rows go.
     *
     * @throws DeleteRefusedException When the lists refuse the delete, or it waits for its confirmation.
     *
     * @since  3.0.0
     */
    private function judgeListsBeforeDelete(DatabaseInterface $db, array $pks): int
    {
        $kind = $this->methodKind();
        $naming = ItemMethods::countNaming(db: $db, kind: $kind, methodIds: $pks, lock: true);

        if ($naming <= 0) {
            return 0;
        }

        $only = ItemMethods::countLimitedTo(db: $db, kind: $kind, methodIds: $pks);

        if ($only > 0) {
            throw $this->listRefusal(key: $kind->textKey('COM_ALFA_{KIND}_DELETE_ONLY_METHOD'), count: $only, ids: $pks, list: ItemMethods::LIST_ONLY);
        }

        if (!$this->getState('delete.confirmed', false)) {
            throw $this->listRefusal(key: $kind->textKey('COM_ALFA_{KIND}_DELETE_CONFIRM'), count: $naming, ids: $pks, list: ItemMethods::LIST_ANY, confirm: true);
        }

        return ItemMethods::countLeftWithoutPublished(db: $db, kind: $kind, methodIds: $pks);
    }

    /**
     * After a delete committed: the products that keep a list with no published method on it, said with the count.
     * Their restriction stands, so they cannot be shipped, or paid for, until one of their methods is published or
     * they are given another.
     *
     * @param int $leftWithout The products, as {@see self::judgeListsBeforeDelete()} counted them.
     *
     * @since  3.0.0
     */
    private function sayLeftWithoutAfterDelete(int $leftWithout): void
    {
        if ($leftWithout <= 0) {
            return;
        }

        Factory::getApplication()->enqueueMessage(
            trim(Text::plural($this->methodKind()->textKey('COM_ALFA_{KIND}_DELETE_LEAVES_NONE'), $leftWithout) . ' ' . $this->productsLink(ids: [], list: ItemMethods::LIST_NONE)),
            'warning',
        );
    }

    /**
     * The refusal of a delete for what it would do to the products' lists: the sentence with the count, for the back
     * office the link to the Products list filtered to those products and, when the delete only waits for a
     * confirmation, the button that confirms it; for the REST answer the sentence alone, with how to confirm.
     *
     * @param string $key The sentence's language key (its _1 and _MORE forms).
     * @param int $count The products.
     * @param int[] $ids The methods chosen.
     * @param string $list The kind of list the products have (ItemMethods::LIST_*), for the link.
     * @param bool $confirm Whether the delete waits for a confirmation.
     *
     * @since  3.0.0
     */
    private function listRefusal(string $key, int $count, array $ids, string $list, bool $confirm = false): DeleteRefusedException
    {
        $kind = $this->methodKind();
        $sentence = Text::plural($key, $count);
        $html = trim(htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8') . ' ' . $this->productsLink(ids: $ids, list: $list));

        // The button posts the back office's own delete task: printed there alone.
        if ($confirm && Factory::getApplication()->isClient('administrator')) {
            $html .= LayoutHelper::render(
                'methods.delete_confirm',
                ['kind' => $kind->value, 'ids' => $ids],
                null,
                ['component' => 'com_alfa', 'client' => 1],
            );
        }

        return new DeleteRefusedException($html, $sentence . ($confirm ? ' ' . Text::_($kind->textKey('COM_ALFA_{KIND}_DELETE_CONFIRM_REST')) : ''));
    }

    /**
     * The link to the Products list filtered to the products limited to methods of the kind, in every state; '' outside
     * the back office.
     *
     * @param int[] $ids The methods; none for every product whose list holds no published method.
     * @param string $list The kind of list (ItemMethods::LIST_*).
     *
     * @since  3.0.0
     */
    private function productsLink(array $ids, string $list): string
    {
        // A link of the back office: another client (the REST API, a command line run) is told the sentence alone.
        if (!Factory::getApplication()->isClient('administrator')) {
            return '';
        }

        $kind = $this->methodKind();
        $filter = ['state' => '*', $kind->value => array_values(array_map('intval', $ids)), $kind->value . '_list' => $list];

        return HTMLHelper::_(
            'link',
            Route::_('index.php?option=com_alfa&view=items&' . http_build_query(['filter' => array_filter($filter, static fn ($value): bool => $value !== [] && $value !== '')])),
            Text::_($kind->textKey('COM_ALFA_{KIND}_PRODUCTS_LINK')),
        );
    }
}
