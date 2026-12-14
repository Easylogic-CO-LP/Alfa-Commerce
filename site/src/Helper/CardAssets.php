<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Session\Session;
use Joomla\CMS\WebAsset\WebAssetManager;

/**
 * The one list of the shop's files a product card needs on a page, by Alfa Commerce's web asset names: what a category
 * page, a product page's related products, a module that shows them and an extension that draws the shop's cards in a
 * text all load, so a card looks and works the same wherever it stands. The Web Asset Manager loads each once on a
 * page, however often it is asked.
 *
 *   cards()  whole cards: the listing's looks (com_alfa.list), the product's (com_alfa.item), the pictures' slider of
 *            a card with several pictures (com_alfa.card.slider), and the buy form's scripts when the cards sell
 *   parts()  a card's price or button drawn on their own: the product's looks, and the buy form's scripts with a button
 *   buy()    the buy form's scripts: re-pricing on a choice (com_alfa.item.recalculate), add to cart (the preset
 *            com_alfa.item.addtocart), the back-in-stock request's window (the preset com_alfa.item.notify), the
 *            variant's choice (com_alfa.item.variant) and the fields shown on a choice (com_alfa.showon.engine), with
 *            the token their posts carry
 *
 * For example a category page of cards that sell calls cards($document, true); in catalogue-only mode cards($document,
 * false) loads the looks and the slider only.
 *
 * @since  2.3.0
 */
final class CardAssets
{
    /**
     * Whole product cards on a page.
     *
     * @param Document $document The page.
     * @param bool $sells Whether the cards carry a buy form that sells (false in catalogue-only mode).
     *
     * @since  2.3.0
     */
    public static function cards(Document $document, bool $sells): void
    {
        self::registry(document: $document)
            ->useStyle('com_alfa.list')
            ->useStyle('com_alfa.item')
            ->useScript('com_alfa.card.slider');

        if ($sells) {
            self::buy(document: $document);
        }
    }

    /**
     * A card's price or button drawn on their own, outside a whole card.
     *
     * @param Document $document The page.
     * @param bool $buy Whether a button that sells is drawn.
     *
     * @since  2.3.0
     */
    public static function parts(Document $document, bool $buy): void
    {
        self::registry(document: $document)->useStyle('com_alfa.item');

        if ($buy) {
            self::buy(document: $document);
        }
    }

    /**
     * The buy form's scripts, and the token their posts carry on a page where no component published it.
     *
     * @param Document $document The page.
     *
     * @since  2.3.0
     */
    public static function buy(Document $document): void
    {
        self::registry(document: $document)
            ->useScript('core')
            ->useScript('com_alfa.item.recalculate')
            ->usePreset('com_alfa.item.addtocart')
            ->usePreset('com_alfa.item.notify')
            ->useScript('com_alfa.item.variant')
            ->useScript('com_alfa.showon.engine');

        $document->addScriptOptions('csrf.token', Session::getFormToken());
    }

    /**
     * The page's Web Asset Manager, with Alfa Commerce's asset names known.
     *
     * @param Document $document The page.
     *
     * @since  2.3.0
     */
    private static function registry(Document $document): WebAssetManager
    {
        $assets = $document->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');

        return $assets;
    }
}
