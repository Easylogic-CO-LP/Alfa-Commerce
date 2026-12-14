<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\StockAlert;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EmailLayouts;
use Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\ItemFieldsSnapshot;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * A back-in-stock e-mail, composed for one request: in the language the request was made in (its words from that
 * language, else English), the product's name in that language, the link to the product's page with the variant
 * chosen and the link that deletes the request. The HTML is the layout emails.stockalert.default, found as every
 * e-mail of the shop finds its layouts ({@see EmailLayouts}): an administrator template's override, then the
 * component's.
 *
 * @since  3.0.0
 */
final class StockAlertMail
{
    /**
     * The layout.
     *
     * @since  3.0.0
     */
    public const LAYOUT_ID = 'emails.stockalert.default';

    /**
     * Compose the e-mail of a request.
     *
     * @param object $alert The request's row (#__alfa_stock_alerts).
     * @param string $secret Its unsubscribe secret ({@see StockAlerts::unsubscribeSecret()}).
     *
     * @return array{subject: string, html: string} The subject, plain text, and the message.
     *
     * @since  3.0.0
     */
    public static function compose(object $alert, string $secret): array
    {
        $requested = trim((string) ($alert->language ?? ''));
        $siteTag = $requested !== '' ? $requested : MultilingualHelper::getDefaultLanguageCode();
        $langTag = InstalledLanguage::tag(tag: $siteTag) ?? 'en-GB';
        $text = static fn (string $key, string ...$values): string => $values === []
            ? MultilingualHelper::firstTranslated(key: $key, langTag: $siteTag)
            : sprintf(MultilingualHelper::firstTranslated(key: $key, langTag: $siteTag), ...$values);
        $itemId = (int) $alert->id_item;
        $combinationId = (int) $alert->id_combination;
        $productName = self::productName(itemId: $itemId, combinationId: $combinationId, tag: $siteTag);
        $subject = $text('COM_ALFA_STOCK_ALERT_MAIL_SUBJECT', $productName);

        return [
            'subject' => $subject,
            'html' => EmailLayouts::render(layoutId: self::LAYOUT_ID, displayData: [
                'langTag' => $langTag,
                'text' => $text,
                'subject' => $subject,
                'siteName' => (string) Factory::getApplication()->get('sitename', ''),
                'productName' => $productName,
                'productUrl' => self::productUrl(itemId: $itemId, combinationId: $combinationId, tag: $siteTag),
                'unsubscribeUrl' => Route::link(
                    client: 'site',
                    url: 'index.php?option=com_alfa&task=stockalert.unsubscribe&token=' . $secret . '&lang=' . $siteTag,
                    xhtml: false,
                    absolute: true,
                ),
            ]),
        ];
    }

    /**
     * The unit's name in a language: the variant's own when it has one, else the product's, in that language, else
     * in the site's default language (as an order line keeps it, {@see ItemFieldsSnapshot::freezeItemName()}).
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param string $tag The language (el-GR).
     *
     * @since  3.0.0
     */
    private static function productName(int $itemId, int $combinationId, string $tag): string
    {
        $names = array_filter(ItemFieldsSnapshot::freezeItemName($itemId, $combinationId > 0 ? $combinationId : null), static fn (string $name): bool => $name !== '');

        return $names[MultilingualHelper::normaliseTag($tag)]
            ?? $names[MultilingualHelper::normaliseTag(MultilingualHelper::getDefaultLanguageCode())]
            ?? (string) (reset($names) ?: '#' . $itemId);
    }

    /**
     * The address of the unit's page, under the request's language: the product under its default category, with
     * the variant's choices (sel[field]=value, read by the product page as any request's selection).
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     * @param string $tag The language (el-GR).
     *
     * @since  3.0.0
     */
    private static function productUrl(int $itemId, int $combinationId, string $tag): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $categoryId = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id_category_default'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadResult();
        $link = Route::link(
            client: 'site',
            url: 'index.php?option=com_alfa&view=item&id=' . $itemId . ($categoryId > 0 ? '&category_id=' . $categoryId : '') . '&lang=' . $tag,
            xhtml: false,
            absolute: true,
        );

        if ($combinationId <= 0) {
            return $link;
        }

        $choices = $db->setQuery(
            $db->getQuery(true)
                ->select([$db->quoteName('v.item_field_id', 'field'), $db->quoteName('cv.value_id', 'value')])
                ->from($db->quoteName('#__alfa_item_combination_values', 'cv'))
                ->join('INNER', $db->quoteName('#__alfa_item_field_values', 'v'), $db->quoteName('v.id') . ' = ' . $db->quoteName('cv.value_id'))
                ->where($db->quoteName('cv.combination_id') . ' = :combination')
                ->bind(':combination', $combinationId, ParameterType::INTEGER),
        )->loadAssocList();
        $uri = new Uri($link);
        $query = $uri->getQuery(true);

        foreach ($choices as $choice) {
            $query['sel'][(int) $choice['field']] = (int) $choice['value'];
        }

        $uri->setQuery($query);

        return $uri->toString();
    }
}
