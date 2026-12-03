<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Api\Model\OrderstatusModel;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The Orderstatuses controller
 *
 * @since  1.0.0
 */
class OrderstatusesController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
        refuseUnwrittenKeys as private guardedRefuseUnwrittenKeys;
    }

    /**
     * The e-mails' parts a write takes, in the read's shape: {"<language>": {"<part>": text}}.
     *
     * @since  2.3.0
     */
    private const EMAIL_PARTS = ['email_positions_customer', 'email_positions_admin'];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'orderstatuses';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'orderstatuses';

    /**
     * Orderstatuses list view amended to add filtering of data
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
     * Refuse the write's unwritten keys, then e-mail parts that cannot be read: each of email_positions_customer and
     * email_positions_admin an object of the shop's content languages, each language an object of its parts' texts.
     *
     * @param bool $update Whether the write is an update.
     *
     * @throws Save When they cannot (422).
     *
     * @since  2.3.0
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $this->guardedRefuseUnwrittenKeys(update: $update);
        $body = $this->requestBody();
        $languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

        foreach (self::EMAIL_PARTS as $field) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }

            $parts = $body[$field];

            if (!\is_array($parts) || ($parts !== [] && array_is_list($parts))) {
                throw new Save($field . ': send an object of language to the e-mail\'s parts, {"' . ($languages[0] ?? 'en_gb') . '": {"subject": "Your order {order_number}"}}. Nothing was saved.', 422);
            }

            foreach ($parts as $language => $texts) {
                if (!\in_array(MultilingualHelper::normaliseTag(tag: (string) $language), $languages, true) || !\is_array($texts) || ($texts !== [] && array_is_list($texts))) {
                    throw new Save($field . '/' . $language . ': send the parts of a content language of the shop (' . implode(', ', $languages) . '), an object of part to text. Nothing was saved.', 422);
                }

                foreach ($texts as $part => $text) {
                    if (!\is_string($text) || preg_match('/^[A-Za-z0-9_-]+$/', (string) $part) !== 1) {
                        throw new Save($field . '/' . $language . '/' . $part . ': send a part\'s name (letters, digits, _ and -) and its text. Nothing was saved.', 422);
                    }
                }
            }
        }
    }

    /**
     * The e-mails' parts as the Emails tab posts them, one key a language and a part (<field>_<language>_<part>): each
     * language the body names laid over its stored parts, so a part the body leaves out keeps its text; a language it
     * leaves out is not touched.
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
        $sent = array_intersect_key($body, array_flip(self::EMAIL_PARTS));
        $id = (int) ($data['id'] ?? 0);
        $stored = $sent !== [] && $id > 0 ? OrderstatusModel::emailPositionsOf(statusId: $id) : [];

        foreach ($sent as $field => $languages) {
            unset($data[$field]);

            foreach ((array) $languages as $language => $texts) {
                $language = MultilingualHelper::normaliseTag(tag: (string) $language);

                foreach (array_replace($stored[$field][$language] ?? [], (array) $texts) as $part => $text) {
                    $data[$field . '_' . $language . '_' . $part] = (string) $text;
                }
            }
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * An order status is deleted from the trash only, as the administrator's list of order statuses deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
