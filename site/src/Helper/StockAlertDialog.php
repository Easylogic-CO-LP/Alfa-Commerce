<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Router\Route;

/**
 * The back-in-stock request's window (layout cart.notify_dialog), drawn once per page that shows a product offering the
 * notify button for any of its units.
 *
 * The notify button's layout owes it (owe()) as it draws a product that may offer the button; the page draws it once
 * after its content (draw()): the component's views after their own output, a module of the shop's after its own. Drawn
 * with the page and outside every product's container, the window stays when a product is re-drawn for another
 * variant, and the site's captcha is set up with the page as Joomla sets up any form's; a window brought in by a later
 * request would carry a captcha nothing sets up. Its script and style are the buy form's (CardAssets::buy()).
 *
 * @since  3.0.0
 */
final class StockAlertDialog
{
    /**
     * Whether a product on the page offers the button.
     *
     * @since  3.0.0
     */
    private static bool $owed = false;

    /**
     * Whether the page drew the window.
     *
     * @since  3.0.0
     */
    private static bool $drawn = false;

    /**
     * A product on the page offers the notify button for one of its units: the page owes the window.
     *
     * @since  3.0.0
     */
    public static function owe(): void
    {
        self::$owed = true;
    }

    /**
     * Whether the shop takes requests from signed-in customers only (Options, Stock, Who can ask).
     *
     * @since  3.0.0
     */
    public static function membersOnly(): bool
    {
        return (string) ComponentHelper::getParams('com_alfa')->get('stock_alert_who', StockAlerts::WHO_EVERYONE) === StockAlerts::WHO_MEMBERS;
    }

    /**
     * The window's form: Joomla's captcha, when the site has one. The request's task validates the same form.
     *
     * @since  3.0.0
     */
    public static function form(): Form
    {
        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_alfa.stockalert', ['control' => '']);
        $form->loadFile(JPATH_SITE . '/components/com_alfa/forms/stockalert.xml');

        return $form;
    }

    /**
     * The window, once per page, when a product on it offered the button and the shop sells online; '' otherwise.
     *
     * @since  3.0.0
     */
    public static function draw(): string
    {
        if (!self::$owed || self::$drawn || !ShopMode::sellsOnline()) {
            return '';
        }

        self::$drawn = true;
        $app = Factory::getApplication();
        $user = $app->getIdentity();
        $signedIn = $user !== null && !$user->guest;
        $signIn = self::membersOnly() && !$signedIn;

        return Layout::render('cart.notify_dialog', [
            'action' => Route::_(
                url: 'index.php?option=com_alfa&task=cart.notify&format=json'
                    . (Multilanguage::isEnabled() ? '&lang=' . $app->getLanguage()->getTag() : ''),
                xhtml: false,
            ),
            'email' => $signedIn ? (string) $user->email : '',
            'signIn' => $signIn,
            'signInUrl' => Route::_('index.php?option=com_users&view=login', false),
            'captcha' => $signIn ? '' : self::form()->renderFieldset('captcha'),
        ]);
    }
}
