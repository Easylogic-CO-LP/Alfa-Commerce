<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The back-in-stock e-mail: one message to a visitor who asked to be told when a product, or a variant of it, can be
 * bought again. Joomla layout (id: emails.stockalert.default). Override at:
 *   administrator/templates/<template>/html/layouts/com_alfa/emails/stockalert/default.php
 *
 * Display data:
 *   $langTag          the language the e-mail is said in (the request's), the <html> element's lang
 *   $text($key, ...)  a word of the component in that language, its %s filled with the values given
 *   $subject          the subject, plain text
 *   $siteName         the site's name (Global Configuration)
 *   $productName      the product's name in that language (the variant's own when it has one)
 *   $productUrl       the product's page, with the variant chosen
 *   $unsubscribeUrl   the link that deletes the request and its address
 *
 * The scaffold is a table with inline styles and system fonts, as the order e-mail's (emails.order.default): mail
 * programs read little else.
 */

\defined('_JEXEC') or die;

/** @var array $displayData */
$langTag = (string) $displayData['langTag'];
$text = $displayData['text'];
$esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;";
?>
<!DOCTYPE html>
<html lang="<?php echo $esc($langTag); ?>">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title><?php echo $esc((string) $displayData['subject']); ?></title>
</head>
<body style="margin:0;padding:0;width:100%;background-color:#f3f4f6;color:#111827;<?php echo $font; ?>">
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f3f4f6;">
        <tr>
            <td align="center" style="padding:40px 16px;">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="560" style="width:560px;max-width:100%;background-color:#ffffff;border:1px solid #e5e7eb;">
                    <?php if ((string) $displayData['siteName'] !== '') : ?>
                    <tr>
                        <td style="padding:32px 40px 0 40px;<?php echo $font; ?>font-size:13px;letter-spacing:0.04em;color:#6b7280;">
                            <?php echo $esc((string) $displayData['siteName']); ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="padding:12px 40px 0 40px;<?php echo $font; ?>">
                            <h1 style="margin:0;font-size:22px;line-height:1.3;font-weight:600;color:#111827;">
                                <?php echo $esc((string) $displayData['productName']); ?>
                            </h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 40px 0 40px;<?php echo $font; ?>font-size:15px;line-height:1.6;color:#111827;">
                            <?php echo $esc($text('COM_ALFA_STOCK_ALERT_MAIL_INTRO')); ?>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 40px 0 40px;<?php echo $font; ?>">
                            <a href="<?php echo $esc((string) $displayData['productUrl']); ?>" style="display:inline-block;border:1px solid #111827;padding:11px 22px;font-size:14px;font-weight:500;color:#111827;text-decoration:none;">
                                <?php echo $esc($text('COM_ALFA_STOCK_ALERT_MAIL_LINK')); ?>
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px 40px 32px 40px;<?php echo $font; ?>font-size:12px;line-height:1.6;color:#6b7280;">
                            <?php echo $esc($text('COM_ALFA_STOCK_ALERT_MAIL_ONCE')); ?><br>
                            <a href="<?php echo $esc((string) $displayData['unsubscribeUrl']); ?>" style="color:#6b7280;text-decoration:underline;">
                                <?php echo $esc($text('COM_ALFA_STOCK_ALERT_MAIL_FORGET')); ?>
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
