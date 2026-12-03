<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\JsonapiDocument;
use LogicException;

/**
 * The JSON:API document a REST answer is written into.
 *
 * Joomla hands a controller's and a view's document over as Document; the REST application's is a JsonapiDocument,
 * the one that has an answer's data, errors, links and meta. Code that writes into an answer asks for the document
 * here and gets it checked: any other document stops with an error that says what came, instead of a call to a method
 * that document does not have.
 *
 * @since  2.3.0
 */
final class ApiDocument
{
    /**
     * The document, as the JSON:API document it is while a REST request is answered.
     *
     * @param Document|null $document The document the application or the view holds.
     *
     * @throws LogicException When it is another document, or there is none.
     *
     * @since  2.3.0
     */
    public static function of(?Document $document): JsonapiDocument
    {
        if (!$document instanceof JsonapiDocument) {
            throw new LogicException('A REST answer is written into a JSON:API document; the document is ' . get_debug_type($document) . '.');
        }

        return $document;
    }
}
