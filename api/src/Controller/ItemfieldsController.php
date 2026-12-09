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
 * The Itemfields controller
 *
 * @since  1.0.0
 */
class ItemfieldsController extends ApiController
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
    protected $contentType = 'itemfields';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'itemfields';

    /**
     * Relations the admin model clears when the key is absent from a PATCH. The values are not among them: a save
     * that leaves them out keeps them as they are.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [
            'categories',
        ];
    }

    /**
     * An item field's values, which the field's own write does not take: `values`, the list the Values tab's subform
     * posts whole, whose save removes every stored value the list leaves out, and `deleted_value_ids`, the list of
     * removed values the tab posted before it, which no save reads any more: a client that still sends it is told, so a
     * deletion it meant to make is not lost in silence. Values are written through their own routes, value by value.
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    protected function unwrittenKeys(): array
    {
        return ['values', 'deleted_value_ids'];
    }

    /**
     * Where they are written instead.
     *
     * @since  2.2.1
     */
    protected function unwrittenReason(): string
    {
        return 'an item field\'s values are written through their own routes (v1/alfa/itemfields/{id}/values) or on its page in'
            . ' the administrator. Send the field without them; nothing was saved.';
    }

    /**
     * Refuse the write's unwritten keys, then a visibility rule that cannot be read: showon, the rule builder's rule
     * (an object, its JSON text, or null for none); showon_effect, hide or disable.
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

        if (\array_key_exists('showon', $body) && $body['showon'] !== null && $body['showon'] !== '' && !\is_array($body['showon'])
            && !(\is_string($body['showon']) && \is_array(json_decode($body['showon'], true)))) {
            throw new Save('showon: send the rule builder\'s rule as JSON (an object), or null for none. Nothing was saved.', 422);
        }

        if (\array_key_exists('showon_effect', $body) && !\in_array($body['showon_effect'], ['hide', 'disable'], true)) {
            throw new Save('showon_effect: send hide or disable. Nothing was saved.', 422);
        }
    }

    /**
     * The field's visibility rule as its form posts it, the rule's JSON text ('' for none). A write that leaves the
     * rule, its effect or the plugin's settings out keeps the stored ones (the item field model's save).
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
     * Itemfields list view amended to add filtering of data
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

        if (\array_key_exists('type', $apiFilterInfo)) {
            $this->modelState->set('filter.type', RequestScalar::member($apiFilterInfo, 'type', 'CMD', 'filter'));
        }

        if (\array_key_exists('informational', $apiFilterInfo)) {
            $this->modelState->set('filter.informational', RequestScalar::member($apiFilterInfo, 'informational', 'INT', 'filter'));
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
     * An item field is deleted from the trash only, as the administrator's list of item fields deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
