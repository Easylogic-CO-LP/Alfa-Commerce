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
 * The HTML page an HtmlView of ours is drawn into, and the component's wrapper around the screen in it.
 *
 * Joomla picks an HtmlView for a request of format html and serves that request with an HtmlDocument, which holds what
 * the view adds to the page: the toolbar, the head's tags. getDocument() hands it over as any Document could be; the
 * views ask for it here and get the page, checked.
 *
 * @since  3.0.0
 */
trait HtmlPage
{
    /**
     * The page the view is drawn into.
     *
     * @throws LogicException When the view's document is not an HTML page (a raw or JSON answer has no toolbar and no
     *                        head to add to).
     *
     * @since  3.0.0
     */
    protected function htmlDocument(): HtmlDocument
    {
        $document = $this->getDocument();

        if (!$document instanceof HtmlDocument) {
            throw new LogicException(static::class . ' is drawn into a ' . get_debug_type($document) . ', which is not an HTML page.');
        }

        return $document;
    }

    /**
     * Draw the screen in the wrapper every screen of the component stands in, <div id="alfa-app" class="alfa-app">:
     * the id names the component's screen for a script that means the screen itself, the class is the root every
     * administrator rule of a screen's own parts is scoped under (:where(.alfa-app)), tagged with the lower-cased view
     * name for the scripts to hook into. The stylesheet those rules are in comes with it, so no screen can be drawn
     * without them.
     *
     * @param callable(): void $draw What prints the screen.
     *
     * @since  3.0.0
     */
    protected function drawScreen(callable $draw): void
    {
        $assets = $this->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useStyle('com_alfa.admin');

        echo '<div id="alfa-app" class="alfa-app" data-view="' . htmlspecialchars(strtolower($this->getName())) . '">';

        $draw();

        echo '</div>';
    }
}
