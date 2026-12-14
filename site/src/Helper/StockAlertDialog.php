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
use Joomla\Input\Input;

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
     * The window's form: Joomla's captcha, when the shop or the site names one. The request's task validates the same
     * form ({@see self::answered()}).
     *
     * The captcha is the one the shop's options name, else the Global Configuration's, said on the field itself. Left
     * to Joomla, the field would take the one of the page it is drawn on (its menu item's, another component's where
     * a module shows the product), which the request, at an address of its own, cannot know: it would ask for a check
     * the window never drew, or refuse the answer to one it did.
     *
     * @since  3.0.0
     */
    public static function form(): Form
    {
        $form = Factory::getContainer()->get(FormFactoryInterface::class)->createForm('com_alfa.stockalert', ['control' => '']);
        $form->loadFile(\dirname(__DIR__, 2) . '/forms/stockalert.xml');
        $captcha = (string) ComponentHelper::getParams('com_alfa')->get('captcha', Factory::getApplication()->get('captcha'));
        // Joomla's word for no captcha is 0.
        $form->setFieldAttribute('captcha', 'plugin', $captcha === '' ? '0' : $captcha);

        return $form;
    }

    /**
     * Whether a request answers the window's form: the captcha the window drew, or nothing where it drew none.
     *
     * The form is handed the answer only where the request sent one. With no captcha Joomla's form has no such field,
     * and refuses any value for it, an empty one too; with a captcha, its own rule refuses an answer that is missing.
     *
     * @param Input $post What the request posted.
     *
     * @since  2.3.0
     */
    public static function answered(Input $post): bool
    {
        $answer = $post->get('captcha', null, 'raw');

        return self::form()->validate($answer === null ? [] : ['captcha' => $answer]) === true;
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
