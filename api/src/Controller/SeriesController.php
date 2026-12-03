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
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\DatabaseInterface;

/**
 * v1/alfa/documentseries: the document numbering series, as the Document series screen lists, makes, edits, publishes
 * and deletes them. The list is the screen's list model (Documentseries), a series is the series form's model (Series):
 * its save is the form's, a counter or a type that issued documents stays as stored, a series made the default of its
 * type demotes the type's other default, and a series that numbered documents is never deleted. A new series names
 * doc_type, code and seller_name (the issuer its documents print), as the form requires; one without them is refused.
 *
 * @since  2.3.0
 */
class SeriesController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
    }

    /**
     * The sorts the list offers, as its columns do.
     *
     * @since  2.3.0
     */
    private const ORDERINGS = ['a.id', 'a.doc_type', 'a.code', 'a.title', 'a.next_number', 'a.is_default', 'a.state'];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'series';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'series';

    /**
     * Series are managed on the Documents screens, under the 'documents' section's permissions, as their screen asks.
     *
     * @since  2.3.0
     */
    protected function aclSection(): string
    {
        return 'documents';
    }

    /**
     * The series, as their screen lists them: filter[search] (code, title or prefix; id:N for one), filter[state] (1, 0,
     * or both when left out), filter[doc_type] (a document type's alias); list[ordering] one of the list's columns,
     * list[direction] asc or desc. Each carries documents_count (numbered documents) and references_count (any document
     * of the series, drafts among them: a series with one keeps its counter and type).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        foreach (['search' => 'STRING', 'state' => 'INT', 'doc_type' => 'CMD'] as $name => $type) {
            if (\array_key_exists($name, $apiFilterInfo)) {
                $this->modelState->set('filter.' . $name, RequestScalar::member($apiFilterInfo, $name, $type, 'filter'));
            }
        }

        $apiListInfo = $this->input->get('list', [], 'array');
        $ordering = \array_key_exists('ordering', $apiListInfo) ? (string) RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list') : 'a.doc_type';
        $ordering = str_contains($ordering, '.') ? $ordering : 'a.' . $ordering;

        if (!\in_array($ordering, self::ORDERINGS, true)) {
            throw new Save('list[ordering] must be one of ' . implode(', ', array_map(static fn (string $one): string => substr($one, 2), self::ORDERINGS)) . '.', 400);
        }

        $this->modelState->set('list.ordering', $ordering);
        $this->modelState->set('list.direction', strtolower((string) ($apiListInfo['direction'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC');

        // The list's model, chosen here and never by the caller (the guards clear any ?model=): the screen's list, not
        // the form's model the resource's name gives.
        $this->input->set('model', 'documentseries');

        return parent::displayList();
    }

    /**
     * The body as the series form posts it. positions, the texts the document's layout prints in its places, is sent
     * as the read gives it ({"<language>": {"<place>": "text", "_show_<section>": "1"}}) and handed to the form's
     * composer keys (positions_<language>_<place>, positions_showstruct_<section>), which the series model bundles back,
     * as it does the form's; a language or place a PATCH leaves out keeps its stored text.
     *
     * Only positions the request sent are composed. A PATCH reaches here with every column it leaves out filled from
     * the stored row (core's save), positions among them as its stored JSON text, which the model keeps as stored when
     * no composer key comes with it.
     *
     * @param array $data The body, and on a PATCH the stored columns it leaves out.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function preprocessSaveData(array $data): array
    {
        if (\array_key_exists('positions', $this->requestBody())) {
            $data = $this->positionsAsComposed(data: $data);
        }

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * The positions sent, over the stored ones on a PATCH, as the composer's keys.
     *
     * @param array $data The body.
     *
     * @return array
     *
     * @since  2.3.0
     */
    private function positionsAsComposed(array $data): array
    {
        $sent = $data['positions'];
        unset($data['positions']);

        if (!\is_array($sent) || ($sent !== [] && array_is_list($sent))) {
            throw new Save('positions must be an object of languages, each an object of places and their texts, as a read of the series gives it. Nothing was saved.', 422);
        }

        $id = (int) ($data['id'] ?? 0);
        $stored = [];

        if ($id > 0 && strtoupper((string) $this->input->getMethod()) === 'PATCH') {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $json = (string) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('positions'))
                    ->from($db->quoteName('#__alfa_document_series'))
                    ->where($db->quoteName('id') . ' = ' . $id),
            )->loadResult();
            $stored = json_decode($json, true);
            $stored = \is_array($stored) ? $stored : [];
        }

        foreach ($sent as $language => $places) {
            if (!\is_array($places) || ($places !== [] && array_is_list($places))) {
                throw new Save('positions.' . $language . ' must be an object of places and their texts. Nothing was saved.', 422);
            }

            $stored[(string) $language] = array_replace(\is_array($stored[(string) $language] ?? null) ? $stored[(string) $language] : [], $places);
        }

        foreach ($stored as $language => $places) {
            $suffix = MultilingualHelper::normaliseTag(tag: (string) $language);

            foreach ((array) $places as $place => $text) {
                if (str_starts_with((string) $place, '_show_')) {
                    $data['positions_showstruct_' . substr((string) $place, 6)] = (string) $text === '1' ? '1' : '0';

                    continue;
                }

                $data['positions_' . $suffix . '_' . $place] = (string) $text;
            }
        }

        return $data;
    }
}
