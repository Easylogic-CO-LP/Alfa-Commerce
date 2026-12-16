<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressGuard;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressRefused;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * A webhook's edit model: the address (https, a public host, checked when it is saved), the topics, whether it
 * delivers, and its secret. The secret is made by the shop (32 random bytes as hex) when the webhook is created and
 * whenever staff ask for a new one; it is shown once, in the message after that save (over the REST API, in the answer
 * of the request that made it, {@see self::takeMadeSecret()}), and never again: no read of this model and no list
 * returns it. It is kept sealed ({@see WebhookSecretVault}); a save whose new
 * secret cannot be sealed is refused. When staff replace a secret they choose what becomes of the old one: it keeps
 * signing alongside the new one for the rotation's overlap ({@see WebhookSignature::OVERLAP_HOURS}), the planned
 * change and the default, or it stops at once, when it may have leaked; a replaced secret still signing can be stopped
 * later too. The form is handed a mask that says only whether one is set. A save clears the redirect fault the
 * address answered, if any: its waiting changes are sent again.
 *
 * @since  3.0.0
 */
class WebhookModel extends AlfaAdminModel
{
    /**
     * The admin-contract entity of this screen.
     *
     * @since  3.0.0
     */
    protected string $alfaEntity = 'webhook';

    /**
     * The states its list's Change status sets: Enable (published) and Pause (unpublished).
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, 0];

    /**
     * @var string Message prefix for translations.
     *
     * @since  3.0.0
     */
    protected $text_prefix = 'COM_ALFA_WEBHOOK';

    /**
     * The columns the form never writes: what core keeps for the delivery, and the secret, which only the shop makes.
     *
     * @var string[]
     *
     * @since  3.0.0
     */
    private const PROTECTED_COLUMNS = [
        'kind', 'plugin', 'secret', 'previous_secret', 'previous_until', 'fault_status', 'fault_location', 'last_attempt_at', 'last_ok', 'last_result',
        'last_duration_ms', 'created', 'created_by', 'modified', 'modified_by',
    ];

    /**
     * The fields of the form that are not columns: the ask for a new secret, what becomes of the secret it replaces,
     * the ask to stop a replaced secret that still signs, and the mask that stands for the secret.
     *
     * @var string[]
     *
     * @since  3.0.0
     */
    private const FORM_ONLY = ['new_secret', 'rotation', 'end_overlap', 'secret_mask'];

    /**
     * The choice that stops a replaced secret at once (it may have leaked); any other keeps it signing for the overlap,
     * the planned change.
     *
     * @since  3.0.0
     */
    public const ROTATION_NOW = 'now';

    /**
     * The secrets the saves of this request made, plain, by webhook: the REST API's answer to the request that made one
     * carries it once ({@see self::takeMadeSecret()}). Kept for this request only, never in the model's state, the
     * session or a log.
     *
     * @var array<int, string>
     *
     * @since  3.0.0
     */
    private static array $made = [];

    /**
     * The secret a save of this request made for a webhook, handed once and forgotten: null when none was made, or it was
     * taken already.
     *
     * @param int $id The webhook.
     *
     * @since  3.0.0
     */
    public static function takeMadeSecret(int $id): ?string
    {
        $secret = self::$made[$id] ?? null;
        unset(self::$made[$id]);

        return $secret;
    }

    /**
     * Build the edit form.
     *
     * @param array $data Data for the form.
     * @param bool $loadData True to load the form data from the model state.
     *
     * @return \Joomla\CMS\Form\Form|false
     *
     * @since  3.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_alfa.webhook', 'webhook', ['control' => 'jform', 'load_data' => $loadData]);

        return $form ?: false;
    }

    /**
     * Load the data for the form (edited record or saved user state), never the secret: a kept post is handed the
     * record's mask, since a post carries none.
     *
     * @return mixed
     *
     * @since  3.0.0
     */
    protected function loadFormData()
    {
        $data = KeptPost::forRecord(stateKey: 'com_alfa.edit.webhook.data', recordId: (int) $this->getState($this->getName() . '.id'));

        if (empty($data)) {
            $data = $this->getItem();
        }

        if (\is_array($data)) {
            unset($data['secret']);
            $item = $this->getItem();
            $data['secret_mask'] = \is_object($item) ? (string) $item->secret_mask : '';
        }

        return $data;
    }

    /**
     * One webhook, its topics as a list, without its secret or the one it replaced (a mask stands for it when one is
     * set, and overlap_until says until when the replaced one still signs); a plugin consumer's row is not a webhook.
     *
     * @param int|null $pk The webhook.
     *
     * @return object|false
     *
     * @since  3.0.0
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if (!\is_object($item)) {
            return $item;
        }

        if ((int) ($item->id ?? 0) > 0 && (string) ($item->kind ?? '') !== OutboundConsumers::KIND_WEBHOOK) {
            $this->setError(Text::_('COM_ALFA_WEBHOOK_ERROR_NOT_WEBHOOK'));

            return false;
        }

        $item->topics = OutboundTopics::parse(topics: (string) ($item->topics ?? ''));
        $item->has_secret = (string) ($item->secret ?? '') !== '';
        // When the secret replaced stops signing alongside the new one; '' when none does.
        $item->overlap_until = OutboundConsumers::overlaps(consumer: $item) ? (string) $item->previous_until : '';
        unset($item->secret, $item->previous_secret);
        $item->secret_mask = $item->has_secret ? str_repeat("\u{2022}", 16) : '';
        $item->new_secret = 0;

        return $item;
    }

    /**
     * Save a webhook: the address checked (https, its host public), the topics kept in the shop's order, a secret made
     * when the webhook is new or staff ask for a new one and shown once, the consumers of the shop's changes read again.
     * An address refused is a refusal of the url field (RefusedException): the edit screen prints its sentence, and the
     * REST API answers it with 422 at /url.
     *
     * @param array $data The form data.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public function save($data)
    {
        $id = (int) ($data['id'] ?? 0);

        foreach (self::PROTECTED_COLUMNS as $column) {
            unset($data[$column]);
        }

        if ($id > 0) {
            $stored = OutboundConsumers::find(id: $id);

            if ($stored === null || (string) $stored->kind !== OutboundConsumers::KIND_WEBHOOK) {
                $this->setError(Text::_('COM_ALFA_WEBHOOK_ERROR_NOT_WEBHOOK'));

                return false;
            }
        }

        try {
            OutboundAddressGuard::vet(url: (string) ($data['url'] ?? ''));
        } catch (OutboundAddressRefused $e) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_WEBHOOK_ERROR_URL', Text::_($e->reason)), pointer: '/url'));

            return false;
        }

        $topics = OutboundTopics::parse(topics: (array) ($data['topics'] ?? []));

        if ($topics === []) {
            return $this->refuseField(pointer: '/topics', sentence: Text::_('COM_ALFA_WEBHOOK_ERROR_TOPICS'));
        }

        $user = $this->getCurrentUser();
        $now = Factory::getDate()->toSql();
        $secret = $id === 0 || !empty($data['new_secret']) ? WebhookSignature::newSecret() : null;
        // A secret replaced keeps signing for the overlap unless staff chose to stop it now.
        $stopNow = (string) ($data['rotation'] ?? '') === self::ROTATION_NOW;
        $endOverlap = !empty($data['end_overlap']);

        // Sealed before anything is saved: a secret that cannot be kept sealed leaves the webhook as it was.
        try {
            $kept = $secret === null ? null : WebhookSecretVault::seal(secret: $secret);
        } catch (WebhookSecretUnavailable $e) {
            $this->setError(Text::_($e->reason));

            return false;
        }

        foreach (self::FORM_ONLY as $field) {
            unset($data[$field]);
        }

        $data['topics'] = implode(',', $topics);
        $data['kind'] = OutboundConsumers::KIND_WEBHOOK;
        $data['modified'] = $now;
        $data['modified_by'] = (int) $user->id;

        if ($id === 0) {
            $data['created'] = $now;
            $data['created_by'] = (int) $user->id;
        }

        // The topics the webhook took until now: the changes waiting for one it drops are not sent.
        $before = $id > 0 ? OutboundTopics::parse(topics: (string) ($this->getDatabase()->setQuery(
            $this->getDatabase()->getQuery(true)->select($this->getDatabase()->quoteName('topics'))->from($this->getDatabase()->quoteName(OutboundFeed::CONSUMERS))
                ->where($this->getDatabase()->quoteName('id') . ' = ' . $id),
        )->loadResult() ?? '')) : [];

        if (!parent::save($data)) {
            return false;
        }

        if ($id > 0) {
            OutboundConsumers::discardTopics(id: $id, topics: array_values(array_diff($before, $topics)));
        }

        $saved = (int) $this->getState($this->getName() . '.id');

        $moment = static fn (string $utc): string => HTMLHelper::_('date', $utc, Text::_('DATE_FORMAT_LC6'));

        // The secret is written after the save, sealed, so no listener of the save's events is handed it; the secret
        // itself is shown once, here, with what became of the one it replaced: signing alongside it for the overlap (the
        // planned change, the default), or stopped at once (it may have leaked).
        if ($secret !== null) {
            $overlaps = OutboundConsumers::replaceSecret(id: $saved, kept: $kept, overlap: $id > 0 && !$stopNow);
            self::$made[$saved] = $secret;
            Factory::getApplication()->enqueueMessage(
                match (true) {
                    $id > 0 && $stopNow => Text::sprintf('COM_ALFA_WEBHOOK_SECRET_REPLACED_NOW', $secret, $moment(Factory::getDate()->toSql())),
                    $overlaps => Text::sprintf('COM_ALFA_WEBHOOK_SECRET_ROTATED', $secret, $moment((string) OutboundConsumers::find(id: $saved)->previous_until), WebhookSignature::OVERLAP_HOURS),
                    // A webhook just made, or an old secret that could no longer sign (the site's own secret changed).
                    default => Text::sprintf('COM_ALFA_WEBHOOK_SECRET_ONCE', $secret),
                },
                'warning',
            );
        } elseif ($endOverlap && OutboundConsumers::endOverlap(id: $saved)) {
            // A replaced secret stopped before its overlap ended: it may have leaked after all.
            Factory::getApplication()->enqueueMessage(Text::sprintf('COM_ALFA_WEBHOOK_OVERLAP_ENDED', $moment(Factory::getDate()->toSql())), 'warning');
        }

        // Saved by staff: a redirect the address answered before is taken as mended, and its waiting changes go again.
        OutboundConsumers::clearFault(id: $saved);
        OutboundFeed::forget();

        return true;
    }

    /**
     * Delete webhooks and everything they were owed.
     *
     * @param array $pks Record ids (by reference, as the parent contract).
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public function delete(&$pks)
    {
        $pks = array_map('intval', (array) $pks);

        if (array_diff($pks, $this->listRows(ids: $pks)) !== []) {
            $this->setError(DeleteRefusedException::of(sentence: Text::_('COM_ALFA_WEBHOOK_ERROR_NOT_WEBHOOK')));

            return false;
        }

        if (!parent::delete($pks)) {
            return false;
        }

        OutboundConsumers::removeDeliveries(ids: $pks);

        return true;
    }

    /**
     * Enable or pause webhooks, the consumers of the shop's changes read again. A selection that names a consumer that
     * is not a webhook changes nothing.
     *
     * @param array $pks Record ids (by reference, as the parent contract).
     * @param int $value 1 to enable, 0 to pause.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        $pks = array_map('intval', (array) $pks);

        // The consumers' table holds the plugins' consumers too: they are paused and resumed on Outgoing
        // notifications, with its permission, never here.
        if (array_diff($pks, $this->listRows(ids: $pks)) !== []) {
            $this->setError(Text::_('COM_ALFA_WEBHOOK_ERROR_NOT_WEBHOOK'));

            return false;
        }

        $done = parent::publish($pks, $value);
        OutboundFeed::forget();

        return $done;
    }

    /**
     * Which of the ids are webhooks: the consumers' table also holds the plugins' consumers, which this list does not
     * show.
     *
     * @param array<int> $ids The ids.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    protected function listRows(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();

        return array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(OutboundFeed::CONSUMERS))
                ->whereIn($db->quoteName('id'), $ids)
                ->where($db->quoteName('kind') . ' = ' . $db->quote(OutboundConsumers::KIND_WEBHOOK)),
        )->loadColumn() ?: []);
    }
}
