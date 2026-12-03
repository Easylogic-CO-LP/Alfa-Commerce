<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use LogicException;

/**
 * The HTML page an HtmlView of ours is drawn into.
 *
 * Joomla picks an HtmlView for a request of format html and serves that request with an HtmlDocument, which holds what
 * the view adds to the page: the toolbar, the head's tags. getDocument() hands it over as any Document could be; the
 * views ask for it here and get the page, checked.
 *
 * @since  2.3.0
 */
trait HtmlPage
{
    /**
     * The page the view is drawn into.
     *
     * @throws LogicException When the view's document is not an HTML page (a raw or JSON answer has no toolbar and no
     *                        head to add to).
     *
     * @since  2.3.0
     */
    protected function htmlDocument(): HtmlDocument
    {
        $document = $this->getDocument();

        if (!$document instanceof HtmlDocument) {
            throw new LogicException(static::class . ' is drawn into a ' . get_debug_type($document) . ', which is not an HTML page.');
        }

        return $document;
    }
}
