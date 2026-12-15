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
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactMoney;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactMoneyRefusal;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * The Users controller
 *
 * @since  1.0.0
 */
class UsersController extends ApiController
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
    protected $contentType = 'users';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'users';

    /**
     * Users list view amended to add filtering of data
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
     * The tasks of a customer and what each asks: the Credit tab's and the User Info tab's buttons ask the customers'
     * Edit, as the screen's tasks do; their reads ask view.
     *
     * @return array<string, list<string>>
     *
     * @since  3.0.0
     */
    protected function taskActions(): array
    {
        return [
            'credit' => ['view'],
            'creditAccount' => ['view'],
            'addCredit' => ['edit'],
            'deductCredit' => ['edit'],
            'addresses' => ['view'],
            'addAddress' => ['edit'],
            'updateAddress' => ['edit'],
            'deleteAddress' => ['edit'],
        ] + $this->crudTaskActions();
    }

    /**
     * The customer's credit account: the Credit tab's balance and history, newest first.
     *
     * GET v1/alfa/users/:id/credit
     *
     * The account is the profile's linked Joomla account; a profile without one has no account (409).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function credit()
    {
        [$profileId, $userId] = $this->requireAccount();

        return $this->answer(data: $this->creditOf(id: $profileId, userId: $userId));
    }

    /**
     * A credit account by the Joomla user id it is kept under, the id_user every credit answer carries: its balance and
     * entries as the Credit tab shows them, and its holder. The account of a deleted customer is kept for the books and
     * reads here as it did, its holder of kind deleted with the name and e-mail address the account kept. The answer's id
     * is the route's, the user id.
     *
     * GET v1/alfa/credit-accounts/:id
     *
     * @return static
     *
     * @throws ResourceNotFound When no account and no credit account go by that id (404).
     *
     * @since  3.0.0
     */
    public function creditAccount()
    {
        $userId = $this->routeId(name: 'id');

        if ($userId <= 0 || CustomerCreditLedger::holder(userId: $userId)['kind'] === 'none') {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $this->answer(data: $this->creditOf(id: $userId, userId: $userId));
    }

    /**
     * Add credit to the customer's account: the Credit tab's Add credit.
     *
     * POST v1/alfa/users/:id/credit/add {amount, reason}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function addCredit()
    {
        return $this->creditEntry(add: true);
    }

    /**
     * Deduct credit from the customer's account: the Credit tab's Deduct credit. The balance never goes below zero.
     *
     * POST v1/alfa/users/:id/credit/deduct {amount, reason}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function deductCredit()
    {
        return $this->creditEntry(add: false);
    }

    /**
     * The customer's saved addresses: the User Info tab's list, newest first, each with its label, its fields and
     * whether an order names it (which keeps it from being deleted, and an edit of it is saved as a new address).
     *
     * GET v1/alfa/users/:id/addresses
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function addresses()
    {
        [, $userId] = $this->requireAccount();

        return $this->answer(data: array_map(fn (object $row): array => $this->addressOf(row: $row), UserInfoHelper::getRowsByUser(userId: $userId)));
    }

    /**
     * Save a new address for the customer: the User Info tab's Add.
     *
     * POST v1/alfa/users/:id/addresses {"fields": {"<field name>": value}}
     *
     * Validated against the form the tab renders, built for the customer (UserInfoHelper::adminValues()): the fields
     * a rule hides are left out, a required one missing is refused (422 with the form's sentences). The same values as
     * an address the customer already has name that one (201 with its id).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function addAddress()
    {
        [, $userId] = $this->requireAccount();

        return $this->saveAddress(userId: $userId, existingId: null);
    }

    /**
     * Change one of the customer's addresses: the User Info tab's Edit.
     *
     * PATCH v1/alfa/users/:id/addresses/:addressId {"fields": {...}}
     *
     * The fields sent are merged into the address; one an order names is never changed (an order keeps the address
     * it was placed with), so the edit is saved as a new address, said in meta.warnings, as the tab saves it.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function updateAddress()
    {
        [, $userId] = $this->requireAccount();
        $addressId = $this->requireAddress(userId: $userId);

        return $this->saveAddress(userId: $userId, existingId: $addressId);
    }

    /**
     * Delete one of the customer's addresses: the User Info tab's Delete, refused (409) while an order names it.
     *
     * DELETE v1/alfa/users/:id/addresses/:addressId
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function deleteAddress()
    {
        [, $userId] = $this->requireAccount();
        $addressId = $this->requireAddress(userId: $userId);

        if (!UserInfoHelper::deleteRow(userId: $userId, id: $addressId)) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: Text::_('COM_ALFA_USERINFO_DELETE_DENIED'), status: Refusal::CONFLICT)]);
        }

        $this->app->setHeader('status', '204', true);

        return $this;
    }

    /**
     * Add or deduct credit: the ledger's manual entry (CustomerCreditLedger::manualEntry()), the Credit tab's own.
     *
     * The amount is in the account's money (the shop's currency), a number or a decimal string at most that money's
     * scale, never rounded; its sign is the route's. The ledger's refusals (no linked account, no amount, above the
     * ceiling, no reason, a deduction of more than the account holds) answer 409 with its sentence, nothing written.
     * Answers the account, with meta.entry.
     *
     * @param bool $add True to add, false to deduct.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function creditEntry(bool $add)
    {
        [$profileId, $userId] = $this->requireAccount();
        $body = $this->bodyObject(example: '{"amount": "10.00", "reason": "..."}');
        $warnings = $this->unknownKeys(body: $body, keys: ['amount', 'reason'], what: 'a credit entry');
        $wallet = Currency::getDefault();
        $refusals = [];
        $amount = null;

        try {
            $amount = \is_string($body['amount'] ?? null) || \is_int($body['amount'] ?? null) || \is_float($body['amount'] ?? null)
                ? ExactMoney::of(value: $body['amount'], currency: $wallet)
                : null;
        } catch (ExactMoneyRefusal $e) {
            $refusals[] = new Refusal(code: 'invalid', sentence: $e->words(field: 'amount'), pointer: '/amount');
        }

        if ($amount === null && $refusals === []) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send amount, a number in the shop\'s currency.', pointer: '/amount');
        } elseif ($amount !== null && $amount->isNegative()) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send a positive amount; the route says which way.', pointer: '/amount');
        }

        if (!\is_string($body['reason'] ?? null)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send reason, the text the entry is shown with.', pointer: '/reason');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        try {
            $entry = CustomerCreditLedger::manualEntry(userId: $userId, add: $add, amount: $amount, reason: $body['reason']);
        } catch (CreditNoteRefusedException $e) {
            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: StaffWords::alone($e->reason()), status: Refusal::CONFLICT)]);
        } catch (RuntimeException $e) {
            CustomerCreditLedger::ensureLogger();
            Log::add(entry: sprintf('Customer profile %d: a manual entry over REST could not be recorded: %s', $profileId, ErrorText::of($e)), priority: Log::WARNING, category: 'com_alfa.credit');

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: Text::_('COM_ALFA_USER_CREDIT_NOT_RECORDED'), status: Refusal::CONFLICT)]);
        }

        $this->answer(data: $this->creditOf(id: $profileId, userId: $userId), warnings: $warnings);
        ApiDocument::of($this->app->getDocument())->addMeta('entry', [
            'id' => (int) $entry->id,
            'amount' => PublishedDecimal::money(Money::of((string) $entry->amount, $wallet)),
            'balance_after' => PublishedDecimal::money(Money::of((string) $entry->balance_after, $wallet)),
        ]);

        return $this;
    }

    /**
     * Save an address through the User Info tab's validation and its save (UserInfoHelper::insertData()).
     *
     * @param int $userId The customer's Joomla user id.
     * @param int|null $existingId The address edited, or null for a new one.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function saveAddress(int $userId, ?int $existingId)
    {
        $body = $this->bodyObject(example: '{"fields": {"first_name": "..."}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['fields'], what: 'an address');
        $fields = $body['fields'] ?? null;

        if (!\is_array($fields) || $fields === [] || array_is_list($fields)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'send fields, an object of the address\'s fields by their names.', pointer: '/fields')]);
        }

        // The tab opens on the address's own values and posts them all: a field not sent keeps its value, as it is.
        $unsent = $existingId === null ? [] : array_diff_key(
            (array) UserInfoHelper::getRow(userId: $userId, id: $existingId),
            ['id' => true, 'id_user' => true],
            $fields,
        );
        $errors = [];
        $values = UserInfoHelper::adminValues(
            userId:   $userId,
            posted:   [FieldsHelper::FIELDS_KEY => $fields + $unsent],
            errors:   $errors,
            laidBack: array_map('strval', array_keys($unsent)),
        );

        if ($errors !== [] || $values === []) {
            return $this->refuse(refusals: array_map(
                static fn (string $error): Refusal => new Refusal(code: 'invalid', sentence: trim(strip_tags($error)), pointer: '/fields'),
                $errors !== [] ? $errors : [Text::_('JERROR_AN_ERROR_HAS_OCCURRED')],
            ));
        }

        $id = UserInfoHelper::insertData(userId: $userId, data: $values, existingId: $existingId);

        if ($existingId !== null && $id !== $existingId) {
            $warnings[] = ['code' => 'saved_as_new', 'title' => 'The address is kept as an order names it; the edit was saved as address ' . $id . '.', 'pointer' => ''];
        }

        return $this->answer(data: $this->addressOf(row: UserInfoHelper::getRow(userId: $userId, id: $id)), status: $existingId === null || $id !== $existingId ? 201 : 200, warnings: $warnings);
    }

    /**
     * The account a route's customer has: the profile and its linked Joomla account.
     *
     * @return array{0: int, 1: int} The profile's id and the Joomla user id.
     *
     * @throws ResourceNotFound When there is no such profile (404).
     * @throws Save When the profile has no linked account (409).
     *
     * @since  3.0.0
     */
    private function requireAccount(): array
    {
        $profileId = $this->routeId(name: 'id');
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $row = $profileId > 0 ? $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id_user'))
                ->from($db->quoteName('#__alfa_users'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $profileId, ParameterType::INTEGER),
        )->loadObject() : null;

        if ($row === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if ((int) $row->id_user <= 0) {
            throw new Save(Text::_('COM_ALFA_USER_CREDIT_NO_LINKED_ACCOUNT'), 409);
        }

        return [$profileId, (int) $row->id_user];
    }

    /**
     * The route's address, one of the customer's own, or 404.
     *
     * @param int $userId The customer's Joomla user id.
     *
     * @throws ResourceNotFound When the customer has no such address (404).
     *
     * @since  3.0.0
     */
    private function requireAddress(int $userId): int
    {
        $addressId = $this->routeId(name: 'addressId');

        if ($addressId <= 0 || UserInfoHelper::getRow(userId: $userId, id: $addressId) === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $addressId;
    }

    /**
     * The account as the Credit tab shows it, and its holder ({@see CustomerCreditLedger::holder()}).
     *
     * @param int $id The answer's id, the route's: the customer's profile, or for v1/alfa/credit-accounts/:id the user id.
     * @param int $userId The Joomla user id the account is kept under.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function creditOf(int $id, int $userId): array
    {
        $wallet = Currency::getDefault();

        return [
            'id' => $id,
            'id_user' => $userId,
            'holder' => CustomerCreditLedger::holder(userId: $userId),
            'currency' => $wallet->getCode(),
            'balance' => PublishedDecimal::money(CustomerCreditLedger::balanceMoney($userId)),
            'entries' => array_map(static fn (object $entry): array => [
                'id' => (int) $entry->id,
                'created' => (string) $entry->created,
                'amount' => PublishedDecimal::money(Money::of((string) $entry->amount, $wallet)),
                'source_type' => (string) $entry->source_type,
                'source_id' => $entry->source_id !== null ? (int) $entry->source_id : null,
                'note' => (string) $entry->note,
            ], CustomerCreditLedger::transactions($userId)),
        ];
    }

    /**
     * An address as the User Info tab lists it.
     *
     * @param object|null $row The #__alfa_user_info row.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function addressOf(?object $row): array
    {
        if ($row === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return [
            'id' => (int) $row->id,
            'label' => UserInfoHelper::label($row),
            'used_in_orders' => UserInfoHelper::isUsedInOrders(id: (int) $row->id),
            'fields' => (object) array_diff_key((array) $row, ['id' => true, 'id_user' => true]),
        ];
    }
}
