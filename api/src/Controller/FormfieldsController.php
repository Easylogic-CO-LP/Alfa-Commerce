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
use Alfa\Component\Alfa\Administrator\Model\FormfieldModel;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The Formfields controller
 *
 * @since  1.0.0
 */
class FormfieldsController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
        refuseUnwrittenKeys as private guardedRefuseUnwrittenKeys;
        taskActions as private crudTaskActions;
    }

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'formfields';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'formfields';

    /**
     * Relations the admin model clears when the key is absent from a PATCH.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [
            'users',
            'usergroups',
        ];
    }

    /**
     * Formfields list view amended to add filtering of data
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

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

        if (\array_key_exists('group_id', $apiFilterInfo)) {
            $this->modelState->set('filter.group_id', RequestScalar::member($apiFilterInfo, 'group_id', 'INT', 'filter'));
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
     * Refuse the write's unwritten keys, then a layout or a visibility rule that cannot be read: display_layout, the
     * layout's name as the field's Layout list stores it ('' for the default, "template:layout" for a template's);
     * showon, the rule builder's rule (an object, its JSON text, or null for none).
     *
     * @param bool $update Whether the write is an update.
     *
     * @throws Save When it cannot (422).
     *
     * @since  3.0.0
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $this->guardedRefuseUnwrittenKeys(update: $update);
        $body = $this->requestBody();

        if (\array_key_exists('display_layout', $body) && (!\is_string($body['display_layout']) || preg_match('/^[A-Za-z0-9_.:-]*$/', $body['display_layout']) !== 1)) {
            throw new Save('display_layout: send the name of a layout of the field\'s Layout list ("" for the default, "template:layout" for a template\'s). Nothing was saved.', 422);
        }

        if (\array_key_exists('showon', $body) && $body['showon'] !== null && $body['showon'] !== '' && !\is_array($body['showon'])
            && !(\is_string($body['showon']) && \is_array(json_decode($body['showon'], true)))) {
            throw new Save('showon: send the rule builder\'s rule as JSON (an object), or null for none. Nothing was saved.', 422);
        }
    }

    /**
     * The field's visibility rule as its form posts it, the rule's JSON text ('' for none). A write that leaves out the
     * rule, the layout or the field's settings keeps the stored ones (the checkout field model's save).
     *
     * @param array $data The write's data.
     *
     *
     * @since  3.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        $body = $this->requestBody();

        if (\array_key_exists('showon', $body)) {
            $data['showon'] = \is_array($body['showon']) && $body['showon'] !== [] ? (string) json_encode($body['showon'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : (\is_string($body['showon']) ? trim($body['showon']) : '');
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * A form field is deleted from the trash only, as the administrator's list of form fields deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }

    /**
     * The tasks this controller answers, by the permissions each asks: the list's visibility chips ask Change State, as
     * the chip does.
     *
     * @return array<string, list<string>>
     *
     * @since  3.0.0
     */
    protected function taskActions(): array
    {
        return ['visibility' => ['edit.state']] + $this->crudTaskActions();
    }

    /**
     * POST v1/alfa/formfields/:id/visibility: where the field shows in one section, as the list's chip sets it, through
     * the model the chip runs (FormfieldModel::setVisibility()). The body names the section (registration, shipping for
     * the checkout's delivery details, billing for its invoice details) and the level (0 hidden, 1 optional,
     * 2 required): {"section": "shipping", "level": 2}. A system field is never set below what its role needs, so the
     * level stored can be higher than the one sent. The answer is the field as a GET answers it, with meta.visibility
     * (the section and the level stored) and meta.message, the list's sentence. A section or a level the chips do not
     * offer answers 422 at its pointer; a field that is not there 404; one another user has open 409; nothing changed.
     *
     * @return static
     *
     * @throws ResourceNotFound When the field does not exist (404).
     * @throws Save When it could not be set (500), logged.
     *
     * @since  3.0.0
     */
    public function visibility()
    {
        $id = $this->routeId(name: 'id');
        $body = $this->bodyObject(example: '{"section": "shipping", "level": 2}');
        $warnings = $this->unknownKeys(body: $body, keys: ['section', 'level'], what: 'a visibility');
        $section = $body['section'] ?? null;
        $level = $body['level'] ?? null;
        $levels = [FieldsHelper::LEVEL_HIDDEN, FieldsHelper::LEVEL_OPTIONAL, FieldsHelper::LEVEL_REQUIRED];
        $refusals = [];

        if (!\is_string($section) || !\in_array($section, FormfieldModel::VISIBILITY_SECTIONS, true)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send section, registration, shipping (the checkout\'s delivery details) or billing (its invoice details).', pointer: '/section');
        }

        if (!\is_int($level) || !\in_array($level, $levels, true)) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send level, 0 (hidden), 1 (optional) or 2 (required).', pointer: '/level');
        }

        if ($refusals !== [] || !\is_string($section) || !\is_int($level)) {
            return $this->refuse(refusals: $refusals);
        }

        $model = $this->getModel('formfield', '', ['ignore_request' => true]);

        if (!$model instanceof FormfieldModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        if ($id <= 0 || !$model->getTable()->load($id)) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        try {
            $applied = $model->setVisibility(id: $id, section: $section, level: $level);
        } catch (RefusedException $e) {
            return $this->refuse(refusals: [$e->refusal]);
        } catch (Throwable $e) {
            // Its words are the server's, a failed query's among them: they go to the log, never to the answer.
            Log::add('Form field #' . $id . ': its visibility could not be set over REST: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new Save(Text::_('COM_ALFA_FORMFIELD_VISIBILITY_FAILED'), 500, $e);
        }

        $this->displayItem($id);
        $document = $this->app->getDocument();
        $document->addMeta('visibility', ['section' => $section, 'level' => $applied]);
        $document->addMeta('message', self::plain(text: $model->visibilitySentence(id: $id, section: $section, level: $applied)));

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        return $this;
    }
}
