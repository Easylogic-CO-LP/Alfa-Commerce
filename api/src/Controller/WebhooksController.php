<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\WebhookModel;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\FormRefusals;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use DomainException;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use RuntimeException;

/**
 * The shop's webhooks (System > Webhooks) over the REST API, through the screen's own model, form and services, with its
 * permissions:
 *
 * - GET v1/alfa/webhooks, GET v1/alfa/webhooks/:id: the list (filter[search], filter[state]) and a webhook, never its
 *   secret (Webhooks: View);
 * - POST v1/alfa/webhooks: a new webhook (Webhooks: Create); the answer carries its signing secret, the one time it is
 *   ever given;
 * - PATCH v1/alfa/webhooks/:id: a change of its name, address, topics, status or changes per request (Webhooks: Edit,
 *   the status Change State too, as on its screen);
 * - DELETE v1/alfa/webhooks/:id: the webhook with every change it was still owed (Webhooks: Delete);
 * - POST v1/alfa/webhooks/:id/secret: New secret, {"rotation": "overlap"} (the default) or "now"; the answer carries
 *   the new secret, once (Webhooks: Edit);
 * - DELETE v1/alfa/webhooks/:id/secret/previous: the replaced secret that still signs beside the secret stops now
 *   (Webhooks: Edit);
 * - POST v1/alfa/webhooks/:id/test: Send test, the answer's meta.test saying whether it was taken (Webhooks: Edit).
 *
 * Each write is the screen's save: the address checked, the topics in the shop's order, a redirect fault cleared, the
 * consumers of the shop's changes read again. Its deliveries are {@see WebhookdeliveriesController}'s.
 *
 * @since  3.0.0
 */
class WebhooksController extends ApiController
{
    use HasApiGuards {
        taskActions as private crudTaskActions;
        refuseUnwrittenKeys as private guardedRefuseUnwrittenKeys;
        preprocessSaveData as private guardedPreprocessSaveData;
        edit as private guardedEdit;
        delete as private guardedDelete;
    }
    use FindsWebhooks;

    /**
     * The secret's keys, which only the shop writes: its two routes make and stop them.
     *
     * @since  3.0.0
     */
    private const SECRET_KEYS = ['secret', 'previous_secret', 'new_secret', 'rotation', 'end_overlap'];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'webhooks';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'webhooks';

    /**
     * The tasks of a webhook and what each asks: New secret and stopping the replaced one are saves of the webhook, and
     * its test is the screen's, each Webhooks: Edit.
     *
     * @return array<string, list<string>>
     *
     * @since  3.0.0
     */
    protected function taskActions(): array
    {
        return ['secret' => ['edit'], 'endoverlap' => ['edit'], 'test' => ['edit']] + $this->crudTaskActions();
    }

    /**
     * The list, as the Webhooks screen filters and sorts it: filter[search] (a word of the name or the address),
     * filter[state] (1 enabled, 0 paused), list[ordering] (name or id) and list[direction].
     *
     * @return static
     *
     * @throws Save When filter[state] is neither 1 nor 0 (400).
     *
     * @since  3.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('state', $apiFilterInfo)) {
            $state = trim((string) RequestScalar::member($apiFilterInfo, 'state', 'STRING', 'filter'));

            if ($state !== '0' && $state !== '1') {
                throw new Save('filter[state] must be 1 (enabled) or 0 (paused).', 400);
            }

            $this->modelState->set('filter.state', (int) $state);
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
     * PATCH a webhook: one that is not a webhook answers 404 before anything is read or written.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function edit()
    {
        $this->requireWebhook(id: RequestScalar::int($this->input, 'id'));

        return $this->guardedEdit();
    }

    /**
     * DELETE a webhook, with every change it was still owed, as the list's Delete: one that is not a webhook answers
     * 404 and nothing is deleted.
     *
     * @param int|null $id The webhook.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function delete($id = null)
    {
        $id ??= RequestScalar::int($this->input, 'id');
        $this->requireWebhook(id: (int) $id);

        $this->guardedDelete((int) $id);
    }

    /**
     * POST v1/alfa/webhooks/:id/secret: New secret. The webhook is saved as the screen's New secret saves it, with a new
     * signing secret, and the answer carries it in secret, the only time it is given. rotation says what becomes of the
     * secret replaced: overlap (the default, a planned change) keeps it signing beside the new one for
     * {@see WebhookSignature::OVERLAP_HOURS} hours, until overlap_until; now stops it at once, when it may have leaked.
     *
     * @return static
     *
     * @throws Save When rotation is neither (422), or the secret cannot be sealed (409, the screen's sentence).
     * @throws RefusedException When the stored address is no longer one the shop sends to (422 at /url).
     *
     * @since  3.0.0
     */
    public function secret()
    {
        $id = $this->routeId(name: 'id');
        $this->requireWebhook(id: $id);
        $body = $this->actionBody(example: '{"rotation": "overlap"}');
        $warnings = $this->unknownKeys(body: $body, keys: ['rotation'], what: 'a new secret');
        $rotation = $body['rotation'] ?? 'overlap';

        if (!\in_array($rotation, ['overlap', WebhookModel::ROTATION_NOW], true)) {
            throw new Save('rotation: ' . Text::sprintf('COM_ALFA_API_WEBHOOK_ROTATION', WebhookSignature::OVERLAP_HOURS), 422);
        }

        $this->saveAsStored(id: $id, asked: ['new_secret' => 1, 'rotation' => $rotation]);
        $this->displayItem($id);

        if ($warnings !== []) {
            $this->app->getDocument()->addMeta('warnings', $warnings);
        }

        return $this;
    }

    /**
     * DELETE v1/alfa/webhooks/:id/secret/previous: Stop the old secret now. The secret a New secret replaced and that
     * still signs beside the new one, for the rest of its overlap, stops at once: it may have leaked after all. The
     * webhook is saved as the screen's button saves it.
     *
     * @return static
     *
     * @throws Save When no replaced secret signs (409), or the save is refused otherwise (409, the screen's sentence).
     * @throws RefusedException When the stored address is no longer one the shop sends to (422 at /url).
     *
     * @since  3.0.0
     */
    public function endoverlap()
    {
        $id = $this->routeId(name: 'id');
        $stored = $this->requireWebhook(id: $id);

        if (!OutboundConsumers::overlaps(consumer: $stored)) {
            throw new Save(Text::_('COM_ALFA_API_WEBHOOK_NO_OVERLAP'), 409);
        }

        $this->saveAsStored(id: $id, asked: ['end_overlap' => 1]);

        return $this->displayItem($id);
    }

    /**
     * POST v1/alfa/webhooks/:id/test: Send test, the list's button. The webhook is posted one change of topic ping,
     * signed as every request, and the answer is the webhook with its last attempt, and meta.test: ok (whether a 2xx
     * came back), result (the answer or why it failed) and title (the screen's sentence). A test the address takes
     * clears a redirect fault.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function test()
    {
        $id = $this->routeId(name: 'id');
        $this->requireWebhook(id: $id);

        try {
            $sent = OutboundConsumers::sendTest(id: $id);
        } catch (DomainException $e) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404, $e);
        }

        $result = str_starts_with($sent['result'], 'COM_ALFA_') ? Text::_($sent['result']) : $sent['result'];
        $this->displayItem($id);
        $this->app->getDocument()->addMeta('test', [
            'ok' => $sent['ok'],
            'result' => $result,
            'title' => Text::sprintf($sent['ok'] ? 'COM_ALFA_WEBHOOK_TEST_OK' : 'COM_ALFA_WEBHOOK_TEST_FAILED', $result),
        ]);

        return $this;
    }

    /**
     * The secret's keys are made by the shop.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    protected function unwrittenKeys(): array
    {
        return self::SECRET_KEYS;
    }

    /**
     * Where they are made instead.
     *
     * @since  3.0.0
     */
    protected function unwrittenReason(): string
    {
        return Text::_('COM_ALFA_API_WEBHOOK_SECRET_UNWRITTEN');
    }

    /**
     * The guards' refusal of the keys a write does not take, then of topics the screen does not offer: a list of the
     * shop's topics, at least one, before anything is saved.
     *
     * @param bool $update Whether the write is an update (PATCH) rather than a create (POST).
     *
     * @throws Save When the body carries a secret's key, or topics that are not a list of the shop's topics (422).
     *
     * @since  3.0.0
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $this->guardedRefuseUnwrittenKeys(update: $update);

        $body = $this->requestBody();

        if (!\array_key_exists('topics', $body)) {
            return;
        }

        $topics = $body['topics'];

        if (!\is_array($topics) || !array_is_list($topics) || array_filter($topics, static fn (mixed $topic): bool => !\is_string($topic)) !== []) {
            throw new Save('topics: ' . Text::_('COM_ALFA_API_WEBHOOK_TOPICS_LIST'), 422);
        }

        if ($topics === []) {
            throw new Save('topics: ' . Text::_('COM_ALFA_WEBHOOK_ERROR_TOPICS'), 422);
        }

        $unknown = array_values(array_diff($topics, OutboundTopics::ALL));

        if ($unknown !== []) {
            throw new Save('topics: ' . Text::sprintf(
                'COM_ALFA_API_WEBHOOK_TOPICS_UNKNOWN',
                implode(', ', array_map(fn (string $topic): string => $this->shownKey(key: $topic), $unknown)),
                implode(', ', OutboundTopics::ALL),
            ), 422);
        }
    }

    /**
     * The write as the screen posts it: the topics a list (a PATCH that leaves them out keeps the stored ones, which
     * core lays back as their stored text). A create's status and changes per request left out take the form's
     * defaults, as every create does ({@see HasApiGuards::withScreenDefaults()}).
     *
     * @param array $data The save data after core's PATCH backfill.
     *
     * @since  3.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        if (\is_string($data['topics'] ?? null)) {
            $data['topics'] = OutboundTopics::parse(topics: $data['topics']);
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * Save a webhook as it is stored, with what one of the screen's buttons adds to its form: new_secret with its
     * rotation, or end_overlap. The stored name, address, status, changes per request and topics go through the
     * webhook's form and its model's save, the screen's one way; the status is kept as stored for a caller without
     * Change State, as the form keeps it. A stored value refused is a refusal of its field, as every field refusal is:
     * one the form's rules no longer take, or an address the shop no longer sends to, 422 at its field. A refusal of no
     * field (a secret the server cannot seal) is the screen's sentence, 409.
     *
     * @param int $id The webhook.
     * @param array<string, mixed> $asked The button's fields.
     *
     * @throws RefusalsException When the form's rules refuse a stored value (422, each at its field).
     * @throws RefusedException When the save refuses a stored value (422 at its field: the address, /url).
     * @throws Save When the save is refused otherwise (409, with its sentence), or it failed (500).
     *
     * @since  3.0.0
     */
    private function saveAsStored(int $id, array $asked): void
    {
        $model = $this->getModel('webhook', '', ['ignore_request' => true]);

        if (!$model instanceof WebhookModel) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        $item = $model->getItem($id);

        if (!\is_object($item) || (int) ($item->id ?? 0) !== $id) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $stored = [
            'id' => $id,
            'name' => (string) $item->name,
            'url' => (string) $item->url,
            'state' => (string) $item->state,
            'batch_size' => (string) $item->batch_size,
            'topics' => (array) $item->topics,
        ];
        $data = $stored + $asked;
        // The button sends what it adds alone: the rest is saved as stored.
        $model->takesStoredValues(laidBack: array_keys($stored));

        $form = $this->webhookForm(model: $model, data: $data);
        $valid = $model->validate($form, $data);
        $refusals = $valid === false ? FormRefusals::of(form: $form, data: $data) : [];

        if ($refusals !== []) {
            throw new RefusalsException(refusals: $refusals);
        }

        $what = 'Webhook #' . $id . ' was not saved over REST';

        if ($valid === false || !$this->attempt(work: static fn (): bool => (bool) $model->save($valid), what: $what)) {
            $error = $model->getErrors()[0] ?? $model->getError();

            if ($error instanceof RefusedException) {
                throw $error;
            }

            if ($error instanceof FailedException) {
                throw $this->failed(failure: $error, what: $what, sentence: $error->sentence);
            }

            throw new Save(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', RefusedException::textOf($error)), 409);
        }
    }

    /**
     * The webhook's edit form, from the component's forms.
     *
     * @param mixed $model The webhook's model.
     * @param array $data The data the form is made for.
     *
     * @throws RuntimeException When the form cannot be made.
     *
     * @since  3.0.0
     */
    private function webhookForm(mixed $model, array $data): Form
    {
        $form = $model instanceof WebhookModel ? $this->adminFormOf(model: $model, data: $data) : null;

        if ($form === null) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_FORM_CREATE'));
        }

        return $form;
    }

    /**
     * The JSON object an action's request sends; none is an empty one. A body of another shape answers 422.
     *
     * @param string $example A body the route takes, for the sentence.
     *
     * @throws Save When the body is not a JSON object (422).
     *
     * @since  3.0.0
     */
    private function actionBody(string $example): array
    {
        return trim((string) $this->input->json->getRaw()) === '' ? [] : $this->bodyObject(example: $example);
    }
}
