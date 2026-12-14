<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The back-in-stock request's window: a native modal dialog drawn once per page (StockAlertDialog), outside every
 * product's container, so a product re-drawn for a variant keeps it and the site's captcha is set up with the page. The
 * notify button (cart.notify) opens it for its product or variant; the script (com_alfa.item.notify) sends the form
 * over the cart's AJAX path, with the page's token as the add to cart sends it, and shows the answer in the same
 * window. Override it at
 * templates/<template>/html/layouts/com_alfa/cart/notify_dialog.php, keeping the attributes the script reads:
 *
 *   [data-stock-alert]                     the dialog
 *   [data-stock-alert-product]             where the product's name is written
 *   [data-stock-alert-form]                the form; the script sends with it the unit of the button pressed
 *                                          (item_id, combination_id, sel[field]=value)
 *   data-message-failed                    on the dialog: what is said when no answer came
 *   [data-stock-alert-error]               where a refusal is said (role alert)
 *   [data-stock-alert-done]                shown in place of the form once the request is taken
 *   [data-stock-alert-signin]              the sign-in link, its return set to the product by the script
 *   [data-action="stock-alert-close"]      any element that closes the window (Escape always does); the focus
 *                                          goes back to the button that opened it
 *
 * Display data:
 *   action       string  the request's address (task cart.notify)
 *   email        string  the signed-in customer's address, '' for a guest
 *   signIn       bool    the shop takes requests from signed-in customers only and the visitor is not signed in:
 *                        the window asks to sign in, with no form
 *   signInUrl    string  the sign-in page's address, before its return
 *   captcha      string  the site's captcha, '' when it has none
 *
 * @since  2.3.0
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$signIn = !empty($displayData['signIn']);
$closeIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
?>
<dialog class="alfa-app stock-alert" data-stock-alert aria-labelledby="alfa-stock-alert-title" aria-describedby="alfa-stock-alert-intro" data-message-failed="<?php echo $esc(Text::_('COM_ALFA_STOCK_ALERT_NOT_SENT')); ?>">
    <div class="stock-alert-card">
        <div class="stock-alert-header">
            <h2 class="stock-alert-title" id="alfa-stock-alert-title"><?php echo Text::_('COM_ALFA_STOCK_ALERT_TITLE'); ?></h2>
            <button type="button" class="stock-alert-close" data-action="stock-alert-close" aria-label="<?php echo $esc(Text::_('COM_ALFA_CLOSE')); ?>"><?php echo $closeIcon; ?></button>
        </div>
        <p class="stock-alert-product" data-stock-alert-product></p>

        <?php if ($signIn): ?>
        <p class="stock-alert-intro" id="alfa-stock-alert-intro"><?php echo Text::_('COM_ALFA_STOCK_ALERT_SIGN_IN'); ?></p>
        <div class="stock-alert-actions">
            <a class="action primary" data-stock-alert-signin href="<?php echo $esc((string) ($displayData['signInUrl'] ?? '')); ?>"><?php echo Text::_('COM_ALFA_STOCK_ALERT_SIGN_IN_LINK'); ?></a>
            <button type="button" class="action secondary" data-action="stock-alert-close"><?php echo Text::_('COM_ALFA_CLOSE'); ?></button>
        </div>
        <?php else: ?>
        <form class="stock-alert-form" data-stock-alert-form action="<?php echo $esc((string) ($displayData['action'] ?? '')); ?>" method="post">
            <p class="stock-alert-intro" id="alfa-stock-alert-intro"><?php echo Text::_('COM_ALFA_STOCK_ALERT_INTRO'); ?></p>
            <div class="stock-alert-field">
                <label for="alfa-stock-alert-email"><?php echo Text::_('COM_ALFA_STOCK_ALERT_EMAIL'); ?></label>
                <input type="email" id="alfa-stock-alert-email" name="email" required maxlength="254" autocomplete="email" value="<?php echo $esc((string) ($displayData['email'] ?? '')); ?>">
            </div>
            <div class="stock-alert-consent">
                <input type="checkbox" id="alfa-stock-alert-consent" name="consent" value="1" required>
                <label for="alfa-stock-alert-consent"><?php echo Text::_('COM_ALFA_STOCK_ALERT_CONSENT'); ?></label>
            </div>
            <?php echo (string) ($displayData['captcha'] ?? ''); ?>
            <p class="stock-alert-error" data-stock-alert-error role="alert" hidden></p>
            <div class="stock-alert-actions">
                <button type="submit" class="action primary"><?php echo Text::_('COM_ALFA_STOCK_ALERT_SUBMIT'); ?></button>
                <button type="button" class="action secondary" data-action="stock-alert-close"><?php echo Text::_('JCANCEL'); ?></button>
            </div>
        </form>
        <div class="stock-alert-done" data-stock-alert-done hidden>
            <p class="stock-alert-done-text" tabindex="-1"><?php echo Text::_('COM_ALFA_STOCK_ALERT_ASKED'); ?></p>
            <div class="stock-alert-actions">
                <button type="button" class="action primary" data-action="stock-alert-close"><?php echo Text::_('COM_ALFA_CLOSE'); ?></button>
            </div>
        </div>
        <?php endif; ?>
    </div>
</dialog>
