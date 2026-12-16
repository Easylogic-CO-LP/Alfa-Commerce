<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\General;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\AbstractImmutableEvent;

/**
 * onAlfaRecordsChanged: records were changed by a door that saves them without Joomla's own save: a list's quick edit,
 * a batch, the Featured star, a product's options and specifications, a field's values, the prices of the REST API's
 * units batch. Raised once a write, after its commit ({@see \Alfa\Component\Alfa\Administrator\Service\RecordChange}),
 * to each listener on its own. The save of the whole record runs some of these too, so a listener of both hears it
 * twice.
 *
 * A record saved, deleted, published or unpublished is told by Joomla's own events (onContentAfterSave,
 * onContentAfterDelete, onContentChangeState, context com_alfa.<entity>), a product's variant by
 * onAlfaCombinationsChanged; together they are every change of a record of the catalogue and its settings.
 *
 * @since  3.0.0
 */
final class RecordsChangedEvent extends AbstractImmutableEvent
{
    /**
     * The event's name.
     *
     * @since  3.0.0
     */
    public const NAME = 'onAlfaRecordsChanged';

    /**
     * The kind of record, as the contexts of Joomla's events name it: item, category, manufacturer, itemfield.
     *
     * @since  3.0.0
     */
    public function entity(): string
    {
        return (string) ($this->arguments['entity'] ?? '');
    }

    /**
     * The records.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    public function ids(): array
    {
        return array_values(array_map('intval', (array) ($this->arguments['ids'] ?? [])));
    }

    /**
     * Whether the write changed the records' price rows.
     *
     * @since  3.0.0
     */
    public function pricesChanged(): bool
    {
        return (bool) ($this->arguments['prices'] ?? false);
    }
}
