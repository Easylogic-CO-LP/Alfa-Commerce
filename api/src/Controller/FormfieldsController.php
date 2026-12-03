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
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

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
     * @since  2.3.0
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
     * @return array
     *
     * @since  2.3.0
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
}
