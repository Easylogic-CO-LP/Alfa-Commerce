<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockStateChanged;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaUrls;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Doctrine\Inflector\InflectorFactory;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\CheckinCheckout;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\FormModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\EventInterface;
use Joomla\Event\Priority;
use Joomla\String\StringHelper;
use RuntimeException;
use SimpleXMLElement;
use Throwable;
use Tobscure\JsonApi\Exception\InvalidParameterException;

/**
 * Shared guards for every com_alfa API controller.
 *
 * Three things core's ApiController does not do for us:
 *
 *   1. MODEL LOCK: core resolves the model from a client-supplied ?model=
 *      on every task, which would let a request repoint any endpoint at any
 *      admin model, for reads AND writes.
 *   2. AUTHORISATION: ApiDispatcher never calls checkAccess() and
 *      ComponentDispatcher::checkAccess() only fires for the administrator
 *      client, so without this a token with core.login.api reads and writes
 *      every entity. Gated against the alfa.<entity>.<action> actions that
 *      already exist in access.xml.
 *   3. RELATION PRESERVATION: core backfills only real table COLUMNS on
 *      PATCH, but the admin models read their relations as
 *      $data['categories'] ?? [] and setAssocsToDb() DELETEs every row before
 *      re-inserting. An omitted key therefore reads as "remove them all".
 *      Same idea as com_content re-loading tags in preprocessSaveData().
 *      A PATCH also keeps the stored keys of a map it names only in part, and
 *      the stored translations of a required multilingual field it leaves out.
 *
 * Every controller answers as {@see AnswersFromServices} writes, and has the
 * one list's Batch ({@see RunsListBatch}), the one list's Unlock
 * ({@see RunsListCheckin}) and the one list's Change status
 * ({@see RunsListStatus}), each routed only for a resource whose list has it.
 *
 * @since  2.0.0
 */
trait HasApiGuards
{
    use AnswersFromServices;
    use RunsListBatch;
    use RunsListCheckin;
    use RunsListStatus;

    /**
     * The most records one page of a list answers: a page size limit, shared by the lists that read every row of a
     * page with its parts (the products, the storefront catalogue, the orders, the tasks). The number is the one the
     * Tasks list already held. A page[limit] above it is served at it and the answer says so
     * ({@see self::boundListPage()}).
     *
     * @since  3.0.0
     */
    public const LIST_PAGE_MOST = 100;

    /**
     * The models the controller made while a save ran ({@see self::save()}), so that its refusal is read from the one
     * that refused; null outside a save. Named for this trait alone: a class property of the same name would be a
     * composition fatal.
     *
     * @var list<object>|null
     * @since 3.0.0
     */
    private ?array $alfaModelsOfSave = null;

    /**
     * Whether the update that runs answers for its record's edit lock ({@see self::edit()}): the models it makes leave
     * the lock alone.
     *
     * @since  3.0.0
     */
    private bool $alfaHoldsLock = false;

    /**
     * Relation keys the admin model destroys when they are absent from a PATCH.
     * Each must be readable back off getItem() under the same name.
     *
     * A method, not a property: a trait property and a class property with
     * different defaults are a composition fatal in PHP.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [];
    }

    /**
     * Keyed maps a PATCH merges into the stored map: a key the body
     * sends replaces that key, a key the body sends empty ('' or null) is
     * removed, and a key the body leaves out keeps its stored value. Each must
     * be readable back off getItem() under the same name, as an array.
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    protected function mergeOnPatch(): array
    {
        return [];
    }

    /**
     * Body keys this resource's write does not take. The admin models read more than their forms declare:
     * the jform bridge of {@see self::preprocessSaveData()} hands them the whole body, and
     * MultilingualHelper::mergeValidatedFormData() keeps every undeclared key (except a per-language key of a field
     * the form does not translate, which it drops), so a key the edit form's grids post reaches the writer behind it
     * from the API too. A POST or PATCH that carries one of these keys is refused with 422, naming them, before
     * anything is saved and before core's edit() checks the record out.
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    protected function unwrittenKeys(): array
    {
        return [];
    }

    /**
     * What the refusal of {@see self::unwrittenKeys()} says after their names: where they are written instead.
     *
     * @since  2.2.1
     */
    protected function unwrittenReason(): string
    {
        return '';
    }

    /**
     * Body keys this resource's update (PATCH) does not take, beyond {@see self::unwrittenKeys()}: where the
     * create and the update write different keys, the ones only the update leaves unwritten. A PATCH that carries one
     * is refused with 422 naming them, before anything is saved and before core's edit() checks the record out.
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    protected function unwrittenOnUpdate(): array
    {
        return [];
    }

    /**
     * Whether a record of this resource is deleted from the trash only: true where the administrator's list moves a
     * record to the trash before it deletes it, its Delete being the trash's Delete Permanently. A DELETE of a record
     * in any other state then answers 409 and deletes nothing; the list's Move to trash, POST <resource>/state with
     * state -2, moves it there first. Resources the administrator deletes without a trash step keep their one-call
     * delete.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return false;
    }

    /**
     * Execute a task behind the model lock and the ACL gate.
     *
     * A refusal the task throws, wherever in it (RefusedException: a record the route names that is gone, said in its
     * own words), is answered as refuse() answers one: its status, its sentence, its pointer. Joomla's own 404 says
     * "Resource not found" whatever the exception said. A task refused because its order names no currency answers 409
     * with the refusal's own sentence, as any refused save does; one whose order has no row answers 404 with it. Left to
     * the fallback error handler either would read as a bare "Internal server error".
     *
     * @param string $task The task to perform.
     *
     * @return mixed
     *
     * @throws Save When the task's order names no currency.
     *
     * @since  2.0.0
     */
    public function execute($task)
    {
        $this->input->set('model', null);

        $this->assertAuthorisedForTask((string) $task);

        try {
            return parent::execute($task);
        } catch (OrderCurrencyException $e) {
            if ($e->orderExists()) {
                throw new Save(ErrorText::of($e), 409, $e);
            }

            return $this->refuse(refusals: [new Refusal(code: 'not_found', sentence: ErrorText::of($e), status: Refusal::NOT_FOUND)]);
        } catch (RefusedException $e) {
            return $this->refuse(refusals: [$e->refusal]);
        } catch (RefusalsException $e) {
            return $this->refuse(refusals: $e->refusals);
        }
    }

    /**
     * Bound the page this list answers to {@see self::LIST_PAGE_MOST}.
     *
     * An absent, non-numeric or lower page[limit] is Joomla's own page ($itemsPerPage); a higher one is served at the
     * most, and the answer's meta.warnings says so, {code: page_limit, detail, parameter: page[limit]}, so a caller
     * reads the rest with page[offset] and links.next instead of taking a short page for the whole list. The bounded
     * page is the page served ({@see self::servePage()}); an offset below 0 is the first page.
     *
     * @since  3.0.0
     */
    protected function boundListPage(): void
    {
        $page = $this->input->get('page', [], 'array');
        $asked = is_numeric($page['limit'] ?? null) ? (int) $page['limit'] : 0;
        $offset = is_numeric($page['offset'] ?? null) ? max(0, (int) $page['offset']) : 0;

        $this->servePage(page: [
            'limit' => $asked < 1 ? $this->itemsPerPage : min(self::LIST_PAGE_MOST, $asked),
            'offset' => $offset,
        ]);

        if ($asked > self::LIST_PAGE_MOST) {
            $this->app->getDocument()->addMeta('warnings', [[
                'code' => 'page_limit',
                'detail' => Text::sprintf('COM_ALFA_API_PAGE_LIMIT_MOST', self::LIST_PAGE_MOST, $asked),
                'parameter' => 'page[limit]',
            ]]);
        }
    }

    /**
     * Serve a list's page as given, written where Joomla reads it: the input, which ApiController::displayList() sets
     * the list's limit and start from, and the request's address, which JsonApiView::displayList() reads page[offset]
     * from again and builds links.first, previous, next and last on. Left as the address asked it, a page[limit]
     * without page[offset] had no offset there: a list with a next page answered with a PHP warning (Undefined array
     * key "offset") and links that carried a limit the list did not serve. For example ?page[limit]=1 on a list of
     * two is served as page[limit]=1&page[offset]=0, its links.next page[offset]=1.
     *
     * @param array<string, int> $page The page: its offset, and its limit when the list takes one.
     *
     * @since  3.0.0
     */
    protected function servePage(array $page): void
    {
        $this->input->set('page', $page);
        Uri::getInstance()->setVar('page', $page);
    }

    /**
     * The featured filter of a list of records that can be featured (products, categories, manufacturers):
     * filter[featured]=1 lists the featured ones, 0 the others; absent, both. The list model reads it as its screen's
     * filter does (filter.featured).
     *
     * @param array $filters The request's filter[...] list.
     *
     * @return int|null 1 or 0, null when the request names none.
     *
     * @throws Save When it is neither 1 nor 0 (400).
     *
     * @since  3.0.0
     */
    protected function featuredFilter(array $filters): ?int
    {
        $value = RequestScalar::member($filters, 'featured', 'STRING', 'filter');

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value !== '0' && $value !== '1') {
            throw new Save('filter[featured] must be 1 (the featured ones) or 0 (the others).', 400);
        }

        return (int) $value;
    }

    /**
     * The access.xml section this controller is gated by.
     *
     *
     * @since  2.0.0
     */
    protected function aclSection(): string
    {
        return $this->contentType;
    }

    /**
     * Enforce what the task asks ({@see self::taskAccess()}): each of its permissions, through the one Alfa check.
     *
     * Unmapped tasks fall through to core, which has its own checks; this
     * only widens coverage, never narrows it. A task whose record decides asks
     * its permissions itself, after it reads the record.
     *
     * @param string $task The task about to run.
     *
     * @throws NotAllowed When the identity lacks one of the task's permissions.
     *
     * @since  2.0.0
     */
    protected function assertAuthorisedForTask(string $task): void
    {
        $access = $this->taskAccess($task);

        if ($access === null || $access->perRecord) {
            return;
        }

        foreach ($access->permissions as $permission) {
            if (!AlfaHelper::holds(permission: $permission, user: $this->app->getIdentity())) {
                throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
        }
    }

    /**
     * What a task of this controller asks before it answers: the one declaration the check above enforces and
     * the API routes page lists for each core address. Null for a task this controller does not map.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        $actions = $this->taskActions()[$task] ?? null;

        if ($actions === null) {
            return null;
        }

        return ApiTaskAccess::asks(...array_map(fn (string $action): string => $this->actionPermission(action: $action), $actions));
    }

    /**
     * Each task of this controller and the actions it asks on the controller's section, each one required. A
     * controller with tasks of its own adds them here.
     *
     * @return array<string, list<string>>
     *
     * @since  3.0.0
     */
    protected function taskActions(): array
    {
        return [
            'displayList' => ['view'],
            'displayItem' => ['view'],
            'add' => ['create'],
            'edit' => ['edit'],
            'delete' => ['delete'],
            // The list's Batch (RunsListBatch), routed only for a resource whose list has one: the list's Batch button
            // asks Edit.
            'batch' => ['edit'],
            // The list's Unlock (RunsListCheckin), routed only for a resource whose list has one: the list's button
            // shows to Edit.
            'checkin' => ['edit'],
            // The list's Change status (RunsListStatus), routed only for a resource whose list has one: its Publish,
            // Unpublish, Archive, Move to trash, Feature and Unfeature ask Change State alone.
            'changeState' => ['edit.state'],
            'changeFeatured' => ['edit.state'],
        ];
    }

    /**
     * The permission an action names on this controller's section, alfa.<section>.<action>.
     *
     * @param string $action view | create | edit | edit.state | delete
     *
     * @since  3.0.0
     */
    protected function actionPermission(string $action): string
    {
        return AlfaHelper::permissionName(section: $this->aclSection(), action: $action);
    }

    /**
     * Method to allow extended classes to check the create permission.
     *
     * @param array $data The data to create.
     *
     * @return bool
     *
     * @since  2.0.0
     */
    protected function allowAdd($data = [])
    {
        return AlfaHelper::can(section: $this->aclSection(), action: 'create', user: $this->app->getIdentity());
    }

    /**
     * Method to allow extended classes to check the edit permission.
     *
     * @param array $data The data to edit.
     * @param string $key The record key name.
     *
     * @return bool
     *
     * @since  2.0.0
     */
    protected function allowEdit($data = [], $key = 'id')
    {
        return AlfaHelper::can(section: $this->aclSection(), action: 'edit', user: $this->app->getIdentity());
    }

    /**
     * Create an item: core's create, answered 201 Created with the new record's address in Location.
     *
     * Core answers a create with 200 and the record. The record in the body is the same; the status says that it
     * was created and the Location header where it now is (the collection's address and the new id).
     *
     * @return void
     *
     * @throws NotAllowed When the identity may not create the resource.
     * @throws Save When the save is refused.
     *
     * @since  2.2.1
     */
    public function add()
    {
        if (!$this->allowAdd()) {
            throw new NotAllowed('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED', 403);
        }

        $this->refuseUnwrittenKeys(update: false);

        $recordId = (int) $this->save();

        // An image given by its address that was not stored is answered by its pointer, the new record's id beside it.
        if ($this->answerMediaRefusals(recordId: $recordId)) {
            return;
        }

        $this->displayItem($recordId);

        $this->app->setHeader('status', '201', true);
        $this->createdAt(route: $this->requestRoute() . '/' . $recordId);
    }

    /**
     * Answer one record: core's, unless the write before it left an image given by its address unstored, which is
     * answered instead ({@see self::answerMediaRefusals()}).
     *
     * @param int|null $id The record.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function displayItem($id = null)
    {
        if ($this->answerMediaRefusals(recordId: (int) ($id ?? RequestScalar::read($this->input, 'id', 0, 'int')))) {
            return $this;
        }

        return parent::displayItem($id);
    }

    /**
     * Update a record: core's edit, refused first when the body carries a key the resource's update does not take
     * ({@see self::unwrittenKeys()}, {@see self::unwrittenOnUpdate()}), before core looks the record up and checks it
     * out, so a refused PATCH leaves it as it was.
     *
     * The record is locked for as long as the update runs, and the update gives back only what it took, however it
     * ends. Core gives the record back after a save alone, so a refused or a failed one left it locked. A record this
     * account already has open keeps its lock, and one another account has open is refused by core, unlocked by nobody.
     *
     * @return static
     *
     * @throws Save When the body carries an unwritten key (422), or the record's lock could not be read (500).
     *
     * @since  2.2.1
     */
    public function edit()
    {
        $this->refuseUnwrittenKeys(update: true);

        $id = RequestScalar::int($this->input, 'id');
        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType));

        if ($id <= 0 || !$model instanceof AlfaAdminModel || !$this->allowEdit(data: ['id' => $id])) {
            return parent::edit();
        }

        $what = 'An update over REST (' . $this->contentType . ' ' . $id . ') was not begun';
        $holder = $this->attempt(work: static fn (): int => $model->lockHolder(id: $id), what: $what);
        $taken = $holder === 0 && $this->attempt(work: static fn (): bool => (bool) $model->checkout($id), what: $what);
        $this->alfaHoldsLock = $taken || $holder === (int) $this->app->getIdentity()->id;

        try {
            return parent::edit();
        } finally {
            $this->alfaHoldsLock = false;

            if ($taken) {
                $this->giveBack(model: $model, id: $id);
            }
        }
    }

    /**
     * Give a record back after the update that took it. The update is answered as it ended: what keeps the record from
     * being given back goes to the log, and the list's Unlock releases it.
     *
     * @param AlfaAdminModel $model The model that checked it out.
     * @param int $id The record.
     *
     * @since  3.0.0
     */
    private function giveBack(AlfaAdminModel $model, int $id): void
    {
        try {
            if ($model->lockHolder(id: $id) === (int) $this->app->getIdentity()->id && $model->checkin($id) === false) {
                throw new RuntimeException(RefusedException::textOf($model->getError(null, false)));
            }
        } catch (Throwable $e) {
            $this->failed(failure: $e, what: 'A record stays locked after its update over REST (' . $this->contentType . ' ' . $id . ')', sentence: '');
        }
    }

    /**
     * Core's save of a create or an update (ApiController::save()), its refusal answered with the model's sentence.
     *
     * Core answers a model that refused the save with the error the model set ("Save failed with the following error:
     * ..."). A model that told its refusal as its edit screen shows one, an error message queued for the page, set
     * none, and the answer gave no reason: it is answered with the sentences the model queued during the save
     * ({@see self::queuedRefusal()}).
     *
     * A write the form's rules refuse, which core answers 400 with up to three sentences and no field, is answered 422,
     * one error per field at its name (FormRefusals, on the form and the data the model validated, as its validate()
     * hands them to the plugins), as every refusal of Alfa Commerce's; a field the form disables that the body sends
     * too. A refusal of validate() the form's rules do not explain (the model's own, a plugin's) keeps core's answer.
     *
     * A save that failed, its failure thrown or left as the model's error ({@see FailedException}), is answered 500 in
     * plain words with the reason in the log ({@see self::attempt()}).
     *
     * @param mixed $recordKey The record's key, null for a create.
     *
     * @return mixed The saved record's key.
     *
     * @throws Save When the model refused the save, or it failed (500).
     * @throws RefusedException When the model refused it with one: answered with its status (execute()).
     * @throws RuntimeException What the model raises for the caller to answer: the prices or the stock changed since
     *                          they were read, an order without a currency, core's own answers.
     *
     * @since  3.0.0
     */
    protected function save($recordKey = null)
    {
        $told = \count($this->app->getMessageQueue());
        $this->alfaModelsOfSave = [];
        // The form and the data the model validates, as its validate() hands them to the plugins, last of all.
        $validated = null;
        $dispatcher = $this->app->getDispatcher();
        $watch = static function (EventInterface $event) use (&$validated): void {
            $form = $event->getArgument('subject');
            $data = $event->getArgument('data');

            if ($form instanceof Form && \is_array($data)) {
                $validated = ['form' => $form, 'data' => $data];
            }
        };
        $dispatcher->addListener('onContentBeforeValidateData', $watch, Priority::MIN);
        $what = 'A save over REST (' . $this->contentType . ($recordKey === null ? ', new' : ' ' . (int) $recordKey) . ') was not finished';

        try {
            return $this->attempt(
                work: fn (): mixed => parent::save($recordKey),
                what: $what,
                refusal: static function (Throwable $stopped) use (&$validated): ?Throwable {
                    if ($stopped instanceof InvalidParameterException || $stopped instanceof CheckinCheckout
                        || $stopped instanceof PricesStateChanged || $stopped instanceof StockStateChanged) {
                        return $stopped;
                    }

                    // A field the form disables that the body sends: Joomla's form throws it rather than collecting it,
                    // in its sentence of an invalid field.
                    $invalidField = rtrim(Text::sprintf('JLIB_FORM_VALIDATE_FIELD_INVALID', ''));
                    $refusals = $validated !== null && str_starts_with($stopped->getMessage(), $invalidField)
                        ? FormRefusals::of(form: $validated['form'], data: $validated['data'])
                        : [];
                    $sentences = array_map(static fn (Refusal $refusal): string => $refusal->sentence, $refusals);

                    return \in_array($stopped->getMessage(), $sentences, true) ? new RefusalsException(refusals: $refusals) : null;
                },
            );
        } catch (InvalidParameterException $invalid) {
            // A refusal the model stated at a field during its validate() (the order's currency), or what failed in it,
            // else the form's.
            $stated = $this->stoppedSave(what: $what);

            if ($stated !== null) {
                throw $stated;
            }

            $refusals = $validated !== null ? FormRefusals::of(form: $validated['form'], data: $validated['data']) : [];

            throw $refusals !== [] ? new RefusalsException(refusals: $refusals) : $invalid;
        } catch (Save $refused) {
            // A model that refused with a RefusedException said the status too (409 when the shop's data stands in the
            // way): execute() answers it, with its sentence and pointer, instead of core's 400. One that failed is 500.
            $stated = $this->stoppedSave(what: $what);

            if ($stated !== null) {
                throw $stated;
            }

            $queued = $this->queuedRefusal(told: $told);

            // Core's sentence names the model's error at its end; with no error set, it ends there.
            if ($queued === '' || $refused->getMessage() !== Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', '')) {
                throw $refused;
            }

            throw new Save(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $queued), (int) $refused->getCode(), $refused);
        } finally {
            $dispatcher->removeListener('onContentBeforeValidateData', $watch);
            $this->alfaModelsOfSave = null;
        }
    }

    /**
     * What a model made during this save set as its error: its refusal, when it set a RefusedException, or the answer
     * of its failure, when it set a FailedException. The last made first, so the model that stopped the save is read
     * before those that made it. Null when none set either.
     *
     * @param string $what What was not done, for the log.
     *
     * @return RefusedException|Save|null The refusal, its message the plain sentence again; the failure (500); or null.
     *
     * @since  3.0.0
     */
    private function stoppedSave(string $what): RefusedException|Save|null
    {
        foreach (array_reverse($this->alfaModelsOfSave ?? []) as $model) {
            $error = method_exists($model, 'getError') ? $model->getError(null, false) : false;

            if ($error instanceof RefusedException) {
                return new RefusedException(refusal: $error->refusal);
            }

            if ($error instanceof FailedException) {
                return $this->failed(failure: $error, what: $what, sentence: $error->sentence);
            }
        }

        return null;
    }

    /**
     * Core's making of a model, kept while a save runs ({@see self::$alfaModelsOfSave}); one an update makes leaves the
     * record's lock to the update ({@see self::edit()}).
     *
     * @param string $name The model's name.
     * @param string $prefix The model's prefix.
     * @param array $config Its configuration.
     *
     * @return \Joomla\CMS\MVC\Model\BaseDatabaseModel|false The model, false when none is made.
     *
     * @since  3.0.0
     */
    protected function createModel($name, $prefix = '', $config = [])
    {
        $model = parent::createModel($name, $prefix, $config);

        if ($this->alfaModelsOfSave !== null && \is_object($model)) {
            $this->alfaModelsOfSave[] = $model;
        }

        if ($this->alfaHoldsLock && $model instanceof AlfaAdminModel) {
            $model->leavesLock();
        }

        return $model;
    }

    /**
     * The error messages queued after the first $told of the queue, in plain words, one sentence after another; with no
     * error among them the others, for a plugin may say why as a warning; '' when none was queued.
     *
     * An administrator model may tell a refusal as its edit screen shows one, an error message queued for the page, and
     * set no error of its own. The REST API shows no queue, so where it reads a model's refusal it reads these too.
     *
     * @param int $told How many messages the queue held before the model ran.
     *
     * @since  3.0.0
     */
    protected function queuedRefusal(int $told): string
    {
        $sentences = ['errors' => [], 'others' => []];

        foreach (\array_slice($this->app->getMessageQueue(), $told) as $message) {
            $sentence = self::plain(text: (string) ($message['message'] ?? ''));

            if ($sentence !== '') {
                $sentences[(string) ($message['type'] ?? '') === 'error' ? 'errors' : 'others'][] = preg_match('/[.!?]$/u', $sentence) === 1 ? $sentence : $sentence . '.';
            }
        }

        return implode(' ', $sentences['errors'] ?: $sentences['others']);
    }

    /**
     * Answer 422, naming them, when the body carries keys of {@see self::unwrittenKeys()}, or on an update of
     * {@see self::unwrittenOnUpdate()}.
     *
     * @param bool $update Whether the write is an update (PATCH) rather than a create (POST).
     *
     * @throws Save When it does.
     *
     * @since  2.2.1
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $unwritten = $update ? array_merge($this->unwrittenKeys(), $this->unwrittenOnUpdate()) : $this->unwrittenKeys();
        $carried = array_values(array_intersect($unwritten, array_keys($this->requestBody())));

        if ($carried !== []) {
            throw new Save(implode(', ', $carried) . ' cannot be written through the API: ' . $this->unwrittenReason(), 422);
        }

        $this->refuseLanguageKeys();
    }

    /**
     * Answer 422, naming them, when the body names a text by a language suffix (name_el_gr): a write takes the
     * texts of each language in the translations object, {"translations": {"el_gr": {"name": "..."}}}, the object a
     * read with include=translations gives, so what a client reads it can send back as it is.
     *
     * @throws Save When the body carries a key ending in the suffix of a language of the site (422).
     *
     * @since  3.0.0
     */
    protected function refuseLanguageKeys(): void
    {
        $suffixes = array_map(static fn (string $tag): string => '_' . $tag, MultilingualHelper::getLanguageTags());
        $carried = array_values(array_filter(
            array_keys($this->requestBody()),
            static function ($key) use ($suffixes): bool {
                foreach ($suffixes as $suffix) {
                    if (\is_string($key) && \strlen($key) > \strlen($suffix) && str_ends_with($key, $suffix)) {
                        return true;
                    }
                }

                return false;
            },
        ));

        if ($carried !== []) {
            $shown = array_map(fn (string $key): string => $this->shownKey(key: $key), $carried);

            throw new Save(implode(', ', $shown) . ' cannot be written through the API: send the texts of each language in'
                . ' translations, {"translations": {"en_gb": {"name": "..."}, "el_gr": {"name": "..."}}}, as a read with'
                . ' include=translations gives them. Nothing was saved.', 422);
        }
    }

    /**
     * A key the client sent, as a refusal shows it: its first 64 characters. A key is the client's text; it is
     * named so the client knows which one, and never repeated whole.
     *
     * @param string $key The key as sent.
     *
     * @since  3.0.0
     */
    protected function shownKey(string $key): string
    {
        return mb_strlen($key, 'UTF-8') > 64 ? mb_substr($key, 0, 64, 'UTF-8') . '...' : $key;
    }

    /**
     * The request body exactly as core's save() reads it.
     *
     * @since  2.0.0
     */
    protected function requestBody(): array
    {
        $body = $this->input->get(
            name: 'data',
            default: json_decode((string) $this->input->json->getRaw(), true),
            filter: 'array',
        );

        return \is_array($body) ? $body : [];
    }

    /**
     * Remove an item: core's delete, without its hard-coded core.delete check.
     *
     * The resource's own delete permission was already required by {@see self::execute()} and is
     * required again by the model's canDelete(); core's check would add a Global Configuration
     * right on top of both. Everything after that check is core's, except these answers:
     *
     * - A record its own rule keeps for good (an order that is evidence, the store's default currency, a system
     *   checkout field) answers 409 with that rule's sentence, in the trash or out of it; any other record that is not
     *   in the trash answers 409 that it goes there first ({@see self::refuseUntrashed()}).
     * - A delete refused by the model's own rule or by a plugin answers 409 with the refusal's words as text (a
     *   category that still has children, the default location, a plugin's objection), or that no reason was given.
     * - A delete a failure stopped answers 500 in plain words, the reason in the log ({@see self::attempt()}).
     * - A delete the model reports done while it kept the record is answered with the record
     *   ({@see self::answerKept()}), never 204.
     *
     * @param int $id The primary key to delete item.
     *
     * @return void
     *
     * @throws Save When the record is kept for good or not in the trash, or the model or a plugin refused the delete
     *              (409); when the delete failed (500).
     * @throws RefusedException When the model refused it with a status of its own.
     *
     * @since  2.0.0
     */
    public function delete($id = null)
    {
        if ($id === null) {
            $id = RequestScalar::read($this->input, 'id', 0, 'int');
        }

        $inflector = InflectorFactory::create()->build();
        $modelName = RequestScalar::cmd($this->input, 'model', $inflector->singularize($this->contentType));

        /** @var \Joomla\CMS\MVC\Model\AdminModel $model */
        $model = $this->getModel($modelName, '', ['ignore_request' => true]);

        if (!$model) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        $this->refuseUntrashed(model: $model, id: (int) $id);

        // The ids the model reports deleted come back in $pks.
        $pks = [(int) $id];
        $told = \count($this->app->getMessageQueue());
        $what = $this->contentType . ' #' . (int) $id . ' was not deleted over REST';
        $deleted = $this->attempt(
            work: static function () use ($model, &$pks): bool {
                return (bool) $model->delete($pks);
            },
            what: $what,
        );

        if (!$deleted) {
            $error = $model->getError(null, false);
            $failure = self::failureOf(error: $error);

            if ($failure !== null) {
                throw $this->failed(failure: $failure, what: $what, sentence: Text::_('COM_ALFA_API_NOT_FINISHED'));
            }

            // A refusal that says its own status.
            if ($error instanceof RefusedException) {
                throw new RefusedException(refusal: $error->refusal);
            }

            $refusal = RefusedException::textOf($error);

            if ($refusal !== '') {
                throw new Save($refusal, 409);
            }

            // A refusal the model told only as its list shows one, a queued error message.
            $queued = $this->queuedRefusal(told: $told);

            if ($queued !== '') {
                throw new Save($queued . ' Nothing was deleted.', 409);
            }

            if ($this->app->getSession()->get('http_status_code_409', false)) {
                $this->app->getSession()->remove('http_status_code_409');
                $this->app->setHeader('status', '409', true);
                $this->app->setHeader('Content-Type', 'application/json');
                $this->app->sendHeaders();
                echo new JsonResponse([
                    'status' => 'Conflict',
                    'code' => 409,
                    'message' => 'Resource not in state that can be deleted, must be trashed before it can be deleted',
                ]);
                $this->app->close();
            }

            // A plugin that says no and nothing else: the record is still there.
            if (!$this->app->getSession()->get('http_status_code_404', false)) {
                throw new Save(Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON'), 409);
            }
        }

        if ($this->app->getSession()->get('http_status_code_404', false)) {
            $this->app->getSession()->remove('http_status_code_404');
            $this->app->setHeader('status', '404', true);
            $this->app->setHeader('Content-Type', 'application/json');
            $this->app->sendHeaders();
            echo new JsonResponse([
                'status' => 'not found',
                'code' => 404,
                'message' => 'Resource not found',
            ]);
            $this->app->close();
        }

        // Done, and the record is not among the ids the model deleted: it kept it. The items model archives a product
        // that order lines were sold as instead of deleting it.
        if ((int) $id > 0 && !\in_array((int) $id, array_map('intval', (array) $pks), true)) {
            $this->answerKept(id: (int) $id);

            return;
        }

        $this->app->setHeader('status', '204');
    }

    /**
     * What meta.note says of a record a delete kept ({@see self::answerKept()}); '' for no note.
     *
     * @param int $id The record.
     *
     * @since  2.2.1
     */
    protected function keptNote(int $id): string
    {
        return '';
    }

    /**
     * Answer a delete that kept its record: 200 with the record as it now stands and meta.note saying why
     * ({@see self::keptNote()}), where a 204 would say it is gone.
     *
     * @param int $id The record.
     *
     * @since  2.2.1
     */
    private function answerKept(int $id): void
    {
        $note = $this->keptNote(id: $id);

        if ($note !== '') {
            $this->app->getDocument()->addMeta('note', $note);
        }

        $this->displayItem($id);
        $this->app->setHeader('status', '200', true);
    }

    /**
     * Answer 409 when this resource is deleted from the trash only ({@see self::deletesFromTrash()}) and the record is
     * not in the trash, before the model is asked to delete: nothing is deleted or archived. A record the model keeps
     * for good ({@see AlfaAdminModel::keptForGood()}) is answered with that first, whatever the resource: sent to the
     * trash, it would be refused there. A record that does not exist is left to the delete, which answers 404, and one
     * in the trash too, which asks the same rule.
     *
     * @param AdminModel $model The resource's model.
     * @param int $id The record.
     *
     * @throws Save When the record exists and is not in the trash (409).
     *
     * @since  2.2.1
     */
    private function refuseUntrashed(AdminModel $model, int $id): void
    {
        if (!$this->deletesFromTrash() || $id <= 0) {
            return;
        }

        $table = $model->getTable();

        if (!$table->load($id)) {
            return;
        }

        $state = $table->getColumnAlias('published');

        if ((int) $table->{$state} === AlfaComponent::CONDITION_TRASHED) {
            return;
        }

        $kept = $model instanceof AlfaAdminModel ? $model->keptForGood(id: $id) : null;

        if ($kept !== null) {
            throw new Save($kept->plain, 409);
        }

        throw new Save(
            'Only a record in the trash is deleted, as in the administrator: move it to the trash first (POST v1/alfa/'
            . $this->contentType . '/state with {"cid": [' . $id . '], "state": -2}), then delete it. Nothing was deleted.',
            409,
        );
    }

    /**
     * Preserve omitted relations, merge partly named maps, give a create the
     * defaults its edit screen shows and keep the stored translations of an
     * omitted required field, then bridge the body to the jform POST var.
     *
     * The bridge is what makes multilingual writes work at all: the admin
     * models recover per-language keys (name_el_gr, ...) from
     * $input->post->get('jform'), which a JSON request never populates.
     *
     * @param array $data An array of input data.
     *
     *
     * @since  2.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        $this->keepFilledColumns($data);
        $data = $this->preserveAbsentRelations($data);
        $data = $this->mergePatchedMaps($data);
        $data = $this->withScreenDefaults($data);
        $data = $this->flattenTranslations($data);
        $data = $this->keepStoredRequiredTranslations($data);
        $data = $this->normaliseMediaPayload($data);

        $this->input->post->set('jform', $data);

        return $data;
    }

    /**
     * Accept a declarative media list and translate it to the shape saveMedia
     * expects (an assoc array keyed by row id, or "new-..." for a new row).
     *
     * Clients should not have to know the internal transport: the raw contract
     * uses "new-..." string keys, a picker:/blob:/http prefix smuggled into
     * `source`, and positional ordering. This accepts
     *   [{id?, type, path|url|source, alt?, thumbnail?, ordering?, delete?}]
     * and still passes the native keyed map straight through.
     *
     * SEMANTICS ARE MERGE, not replace: a row you do not send is left alone,
     * and removing one needs an explicit "delete": 1, the same rule as the
     * relation preservation above, so no omission can ever destroy media.
     *
     * @param array $data The incoming save data.
     *
     *
     * @since  2.0.0
     */
    protected function normaliseMediaPayload(array $data): array
    {
        // A GET emits `medias`; the save path reads `media`. Accept either.
        $sentAs = isset($data['media']) ? 'media' : 'medias';

        if (!isset($data['media']) && isset($data['medias'])) {
            $data['media'] = $data['medias'];
        }

        unset($data['medias']);

        if (!isset($data['media']) || !\is_array($data['media'])) {
            unset($data['media']);

            return $data;
        }

        $rows = $data['media'];

        // Native shape (keyed by id / "new-..."): normalise each row, keep keys.
        if (!array_is_list($rows)) {
            $normalised = [];

            foreach ($rows as $rowKey => $row) {
                $normalised[$rowKey] = $this->normaliseMediaRow(row: (array) $row, at: '/' . $sentAs . '/' . $rowKey) + ['pointer' => '/' . $sentAs . '/' . $rowKey . '/url'];
            }

            $data['media'] = $this->fetchedMedia(rows: $normalised, recordId: (int) ($data['id'] ?? 0));

            return $data;
        }

        // Each row's place in the request, for a refusal's pointer, before the rows are put in order.
        foreach ($rows as $index => $row) {
            $rows[$index] = (array) $row + ['__sent' => $index];
        }

        // Declarative list: honour a supplied ordering, since saveMedia itself
        // overwrites the stored ordering with the array index.
        usort(
            $rows,
            static fn ($a, $b): int => ((int) (((array) $a)['ordering'] ?? 0)) <=> ((int) (((array) $b)['ordering'] ?? 0)),
        );

        $normalised = [];

        foreach ($rows as $index => $row) {
            $rowId = (int) ($row['id'] ?? 0);
            $rowKey = $rowId > 0 ? (string) $rowId : 'new-' . $index . '-' . bin2hex(random_bytes(4));

            $normalised[$rowKey] = $this->normaliseMediaRow(row: $row, at: '/' . $sentAs . '/' . $row['__sent']) + ['pointer' => '/' . $sentAs . '/' . $row['__sent'] . '/url'];
        }

        $data['media'] = $this->fetchedMedia(rows: $normalised, recordId: (int) ($data['id'] ?? 0));

        return $data;
    }

    /**
     * The images the write gives as addresses, brought to the upload path ({@see MediaUrls::prepare()}): one already
     * fetched for the record is not fetched again, one or two are fetched now, before the save, and more are left for
     * the background job the save writes. An image refused is answered by its pointer once the save is done
     * ({@see self::answerMediaRefusals()}).
     *
     * @param array<string, array> $rows The media rows, keyed as the save reads them.
     * @param int $recordId The record, 0 for one the write creates.
     *
     * @return array<string, array>
     *
     * @since  3.0.0
     */
    protected function fetchedMedia(array $rows, int $recordId): array
    {
        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType), '', ['ignore_request' => true]);

        return MediaUrls::prepare(rows: $rows, origin: \is_object($model) ? (string) $model->getName() : '', recordId: $recordId);
    }

    /**
     * Answer the images of a write that were not fetched or not stored: 422, one error each with its JSON pointer
     * into the request, the address and the reason, and the record's id in meta.id, since the record was saved with
     * everything else the write sent.
     *
     * @param int $recordId The record the write saved.
     *
     * @return bool Whether an image was refused and the answer is written.
     *
     * @since  3.0.0
     */
    protected function answerMediaRefusals(int $recordId): bool
    {
        $refused = MediaUrls::refusals();

        if ($refused === []) {
            return false;
        }

        $errors = [];

        foreach ($refused as $one) {
            $errors[] = [
                'title' => $one['pointer'] . ': the image at ' . $one['url'] . ' was not stored: ' . $one['reason']
                    . '. The record was saved with everything else the request sent.',
                'code' => 422,
                'source' => ['pointer' => $one['pointer']],
            ];
        }

        // The error document Joomla's renderer writes, beside the record's id, which it cannot carry.
        $document = $this->app->getDocument();
        $document->setErrors($errors);
        $document->addMeta('id', $recordId);
        $this->app->setHeader('status', '422', true);

        return true;
    }

    /**
     * Normalise one media row to the keys saveMedia reads unconditionally.
     *
     * A row's type is one of the types a media row is written as ({@see MediaHelper::TYPES}), image when it names
     * none; any other is refused before anything is saved, as the tile offers no other: stored as sent, it was then
     * taken for a file of the site.
     *
     * @param array $row Client-supplied media row.
     * @param string $at The row's JSON pointer in the request (/media/0).
     *
     * @throws Save When the row's type is not one a media row is written as (422).
     * @throws RefusedException 422 at the row's alt when its description is too long.
     *
     * @since  2.0.0
     */
    protected function normaliseMediaRow(array $row, string $at): array
    {
        $type = $row['type'] ?? 'image';

        if (!\in_array($type, MediaHelper::TYPES, true)) {
            throw new Save(
                ltrim($at, '/') . '/type: send image (a picture: a file of the site in path, or one the shop fetches and'
                . ' stores from url) or url (an outside address in url, shown from there); '
                . (\is_string($type) ? '"' . $type . '" is not a type of media' : 'the type is one of these words') . '. Nothing was saved.',
                422,
            );
        }

        // An image given by its address (type image with url, no path): the shop fetches it and stores it as an upload
        // (MediaUrls). type url keeps meaning an outside link shown from its address.
        if ($type === 'image' && (string) ($row['url'] ?? '') !== '' && ($row['path'] ?? null) === null && ($row['source'] ?? null) === null && empty($row['id'])) {
            $alt = (string) ($row['alt'] ?? '');

            if (StringHelper::strlen($alt) > MediaHelper::ALT_MAX_LENGTH) {
                throw RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_MEDIA_ALT_TOO_LONG_API', MediaHelper::ALT_MAX_LENGTH), pointer: $at . '/alt');
            }

            return ['source' => '', 'thumbnail' => '', 'alt' => $alt, 'type' => 'image', 'delete' => 0, 'fetch' => trim((string) $row['url'])];
        }

        $source = (string) ($row['source'] ?? $row['url'] ?? $row['path'] ?? '');

        // A site-relative path has to arrive picker://-prefixed to take the
        // media-picker branch; HTMLHelper::cleanImageURL only rewrites a bare
        // "picker:" when the value happens to contain a query string.
        if (
            $source !== ''
            && $type !== 'url'
            && !str_starts_with($source, 'picker:')
            && !str_starts_with($source, 'blob:')
            && !preg_match('#^https?://#i', $source)
        ) {
            $source = 'picker://' . ltrim($source, '/');
        }

        $thumbnail = (string) ($row['thumbnail'] ?? '');

        // A GET reports thumbnail = path when no thumbnail is stored. Echoing
        // that back would persist the FULL-SIZE image as the thumbnail, so a
        // naive read-modify-write silently doubles listing page weight.
        if ($thumbnail !== '' && $thumbnail === ltrim((string) ($row['path'] ?? ''), '/')) {
            $thumbnail = '';
        }

        $alt = (string) ($row['alt'] ?? '');

        // The column holds 75 characters (MediaHelper::ALT_MAX_LENGTH): a longer description is refused in plain words
        // before anything is saved, as the form's own input stops at that length.
        if (StringHelper::strlen($alt) > MediaHelper::ALT_MAX_LENGTH) {
            throw RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_MEDIA_ALT_TOO_LONG_API', MediaHelper::ALT_MAX_LENGTH), pointer: $at . '/alt');
        }

        return [
            'source' => $source,
            'thumbnail' => $thumbnail,
            'alt' => $alt,
            'type' => $type,
            'delete' => (int) ($row['delete'] ?? 0),
        ];
    }

    /**
     * Translate a nested translations map into the flat per-language keys the
     * save path understands.
     *
     * A GET with include=translations emits attributes.translations =
     * {"el_gr": {"name": "..."}, ...}, and a write takes the same object: the
     * one way a write names a text in a language (a key with a language
     * suffix, name_el_gr, is refused by {@see self::refuseLanguageKeys()}).
     * Both spellings of the tag are accepted ("el-GR" and "el_gr").
     *
     * Note the field must still be present for the DEFAULT language on every
     * write when the form marks it required: MultilingualTextField::validate()
     * reads jform[<field>_<default>] straight out of the POST bag.
     *
     * @param array $data The incoming save data.
     *
     *
     * @since  2.0.0
     */
    protected function flattenTranslations(array $data): array
    {
        if (!isset($data['translations']) || !\is_array($data['translations'])) {
            // Never let a translations that is not an object reach the model as an unknown field.
            unset($data['translations']);

            return $data;
        }

        foreach ($data['translations'] as $tag => $fields) {
            if (!\is_string($tag) || $tag === '' || !\is_array($fields)) {
                continue;
            }

            foreach ($fields as $field => $value) {
                if (!\is_string($field) || $field === '' || \is_array($value)) {
                    continue;
                }

                $flatKey = MultilingualHelper::buildLangFieldKey($field, $tag);

                if (!\array_key_exists($flatKey, $data)) {
                    $data[$flatKey] = $value;
                }
            }
        }

        unset($data['translations']);

        return $data;
    }

    /**
     * Re-load, from the stored record, every relation the body left out.
     *
     * PATCH only: on a create there is nothing to preserve. Absent means
     * "leave unchanged"; an explicitly supplied empty array still clears the
     * relation, which is the only way a client can empty one.
     *
     * @param array $data The incoming save data.
     *
     *
     * @since  2.0.0
     */
    protected function preserveAbsentRelations(array $data): array
    {
        $missing = array_filter(
            $this->preserveOnPatch(),
            static fn (string $key): bool => !\array_key_exists($key, $data),
        );
        $current = $missing === [] ? null : $this->patchedRecord($data);

        if ($current === null) {
            return $data;
        }

        $laidBack = [];

        foreach ($missing as $key) {
            if (isset($current->$key)) {
                $data[$key] = $current->$key;
                $laidBack[] = $key;
            }
        }

        $this->keepAsStored(fields: $laidBack);

        return $data;
    }

    /**
     * Have the record's columns a PATCH leaves out saved as the record holds them.
     *
     * Core fills each with its stored value before the form's filter reads the data (ApiController::save()), and puts
     * back only the dates after it: a text would be filtered by the groups of the one who calls, and an empty one
     * take its field's default. A column is named here only while the data still holds what the table does: a value a
     * resource made of something the body sent is the caller's, and is filtered.
     *
     * @param array $data The incoming save data, as core filled it.
     *
     * @since  3.0.0
     */
    private function keepFilledColumns(array $data): void
    {
        $recordId = (int) ($data['id'] ?? 0);

        if ($recordId <= 0 || strtoupper((string) $this->input->getMethod()) !== 'PATCH') {
            return;
        }

        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType));
        $table = $model instanceof AdminModel ? $model->getTable() : null;

        if ($table === null || !$table->load($recordId)) {
            return;
        }

        $body = $this->requestBody();
        $filled = array_filter(
            array_map('strval', array_keys($table->getFields())),
            static fn (string $column): bool => \array_key_exists($column, $data) && !\array_key_exists($column, $body) && $data[$column] === $table->$column,
        );
        $this->keepAsStored(fields: array_values($filled));
    }

    /**
     * Tell the model of this save which fields hold the record's own values, nobody having sent them: they are saved as
     * they are, whoever calls ({@see AlfaAdminModel::takesStoredValues()}).
     *
     * @param string[] $fields The fields, by the form's names.
     *
     * @since  3.0.0
     */
    private function keepAsStored(array $fields): void
    {
        foreach ($this->alfaModelsOfSave ?? [] as $model) {
            if ($model instanceof AlfaAdminModel) {
                $model->takesStoredValues(laidBack: $fields);
            }
        }
    }

    /**
     * Lay the keys of each map the body sends over the stored map.
     *
     * PATCH only, for the maps mergeOnPatch() names: a body that names one
     * key of the map changes that key and keeps the others, and a key it sends
     * empty ('' or null) leaves the map, so the record takes the shop's setting
     * for it. It leaves here, before the form's filter, which gives an empty
     * value the field's default when the field has one. The edit form posts the
     * whole map and does not come this way; on a create there is nothing stored
     * to merge into.
     *
     * @param array $data The incoming save data.
     *
     *
     * @since  2.2.1
     */
    protected function mergePatchedMaps(array $data): array
    {
        // Core backfills a column the body leaves out with its stored text, never an array: an array is what the
        // body sent.
        $sent = array_filter(
            $this->mergeOnPatch(),
            static fn (string $key): bool => \is_array($data[$key] ?? null),
        );
        $current = $sent === [] ? null : $this->patchedRecord($data);

        if ($current === null) {
            return $data;
        }

        foreach ($sent as $key) {
            $stored = $current->$key ?? [];
            $data[$key] = array_filter(
                array_replace(\is_array($stored) ? $stored : [], $data[$key]),
                static fn (mixed $value): bool => $value !== '' && $value !== null,
            );
        }

        return $data;
    }

    /**
     * The administrator's form of a model, for a step that reads or validates it outside core's save: core adds the
     * component's form path only inside its own save (ApiController::save()), so a form read before that save, or by a
     * route that does not run it (a copy, a webhook's write), is found on the same path here.
     *
     * @param FormModel $model The model.
     * @param array $data The data the form is made for.
     *
     * @return Form|null The form, or null when the model cannot make it.
     *
     * @since  3.0.0
     */
    protected function adminFormOf(FormModel $model, array $data): ?Form
    {
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/' . $this->option . '/forms');
        $form = $model->getForm($data, false);

        return $form instanceof Form ? $form : null;
    }

    /**
     * A create's data with the value its edit screen shows for each column the body leaves out.
     *
     * The edit screen posts every field it shows, a field the operator did not touch at its form's declared default; a
     * REST create sends what it names. Core fills a PATCH from the stored record (ApiController::save()) and a create
     * from nothing, so a column left out stored the table's own default where it has one, which may not be the
     * screen's, and failed on the database where it has none (a discount's behavior, a currency's separators). Each
     * column of the record's table that the body leaves out now takes the default its form field declares, when that
     * field is one the screen shows the operator: of the form's top level (no group, not inside a subform), neither
     * hidden nor read only nor disabled nor unset by its filter. The values are the form's: nothing here states one.
     * They go through the form's validation and filters as the screen's post does. A column whose field declares no
     * default is left out as before: the table's own default applies, and one the record cannot do without is the
     * form's required rule's to refuse, naming the field. An update keeps what is stored.
     *
     * @param array $data The incoming save data.
     *
     * @since  3.0.0
     */
    protected function withScreenDefaults(array $data): array
    {
        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType));

        if (!$model instanceof AdminModel) {
            return $data;
        }

        $table = $model->getTable();

        if ((int) ($data[$table->getKeyName()] ?? 0) > 0) {
            return $data;
        }

        $form = $this->adminFormOf(model: $model, data: $data);

        if ($form === null) {
            return $data;
        }

        $set = static fn (SimpleXMLElement $field, string $attribute): bool => \in_array((string) $field[$attribute], ['true', $attribute, '1'], true);

        foreach (array_keys($table->getFields()) as $column) {
            // A column's name goes into the path only as a plain word (letters, digits, underscores).
            if (\array_key_exists($column, $data) || preg_match('/^\w+$/D', $column) !== 1) {
                continue;
            }

            $field = $form->getXml()->xpath('//field[@name="' . $column . '" and not(ancestor::fields[@name]) and not(ancestor::field)]')[0] ?? null;

            if (
                !$field instanceof SimpleXMLElement
                || !isset($field['default'])
                || (string) $field['type'] === 'hidden'
                || (string) $field['filter'] === 'unset'
                || $set($field, 'readonly')
                || $set($field, 'disabled')
            ) {
                continue;
            }

            $data[$column] = (string) $field['default'];
        }

        return $data;
    }

    /**
     * Keep the stored translations of every required multilingual field a
     * PATCH leaves out.
     *
     * The form's required rule reads the default language's value, which a
     * PATCH that changes only, say, the state does not send, so such a PATCH
     * was refused with "Field required". A field the body names, in any
     * language or empty, is left to the rule, and a create is never helped:
     * the required rule still applies to both. The translations are read from
     * the field's own language tables and written back as they are.
     *
     * @param array $data The incoming save data, its translations flattened.
     *
     *
     * @since  2.2.1
     */
    protected function keepStoredRequiredTranslations(array $data): array
    {
        $recordId = (int) ($data['id'] ?? 0);

        if ($recordId <= 0 || strtoupper((string) $this->input->getMethod()) !== 'PATCH') {
            return $data;
        }

        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType));

        if (!$model instanceof AdminModel) {
            return $data;
        }

        $form = $this->adminFormOf(model: $model, data: []);

        if ($form === null) {
            return $data;
        }

        $languages = MultilingualHelper::getLanguageTags();
        $laidBack = [];

        // The fields stored in language tables of their own, read off the form's definition: no field is set up here.
        foreach ($form->getXml()->xpath('//field[@multilingual_table and @multilingual_pk]') ?: [] as $element) {
            if (!\in_array((string) $element['required'], ['true', 'required', '1'], true)) {
                continue;
            }

            $name = (string) $element['name'];
            $keys = array_map(
                static fn (string $language): string => MultilingualHelper::buildLangFieldKey(field: $name, tag: $language),
                $languages,
            );

            // A field the body names, in any language or empty: the rule decides.
            if (\array_key_exists($name, $data) || array_intersect_key($data, array_flip($keys)) !== []) {
                continue;
            }

            $stored = MultilingualHelper::getMultilingualDataFlat(
                currentId:         $recordId,
                primaryColumnName: (string) $element['multilingual_pk'],
                tableName:         (string) $element['multilingual_table'],
            );

            foreach ($keys as $key) {
                if (\array_key_exists($key, $stored)) {
                    $data[$key] = $stored[$key];
                    $laidBack[] = $key;
                }
            }
        }

        $this->keepAsStored(fields: $laidBack);

        return $data;
    }

    /**
     * The stored record a PATCH changes, read through the resource's edit
     * model (shared by the steps that keep what the body leaves out).
     *
     * @param array $data The incoming save data.
     *
     * @return object|null Null on a create, for a resource without an edit
     *                     model, or when the record does not exist.
     *
     * @since  2.2.1
     */
    private function patchedRecord(array $data): ?object
    {
        $recordId = (int) ($data['id'] ?? 0);

        if ($recordId <= 0 || strtoupper((string) $this->input->getMethod()) !== 'PATCH') {
            return null;
        }

        $model = $this->getModel(InflectorFactory::create()->build()->singularize($this->contentType));

        // Only an edit model reads the stored record (every model this path reaches is one).
        $current = $model instanceof AdminModel ? $model->getItem($recordId) : false;

        return \is_object($current) ? $current : null;
    }
}
