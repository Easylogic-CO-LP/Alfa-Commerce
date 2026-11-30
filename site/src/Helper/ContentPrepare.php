<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Joomla\CMS\HTML\HTMLHelper;

defined('_JEXEC') or die;

/**
 * A text the shop writes as Joomla's content plugins leave it, as an article's text: {loadmodule}, {loadmoduleid},
 * email cloaking and the rest, through HTMLHelper::_('content.prepare'), on the text's own page: a product's texts
 * (the short description, the description, the bodies of the page sections) in the context com_alfa.item, a
 * category's description on its page in com_alfa.category, a manufacturer's on its page in com_alfa.manufacturer.
 * Each text is prepared once in a request, however often it is drawn. Everywhere else such a text is shown with its
 * tokens taken out ({@see AlfaHelper::withoutPluginTokens()}).
 *
 * @since  2.3.0
 */
final class ContentPrepare
{
    /**
     * The context the content plugins are told a product page's texts come from.
     *
     * @since  2.3.0
     */
    public const CONTEXT = 'com_alfa.item';

    /**
     * The context of a category's description on its page.
     *
     * @since  2.3.0
     */
    public const CATEGORY_CONTEXT = 'com_alfa.category';

    /**
     * The context of a manufacturer's description on its page.
     *
     * @since  2.3.0
     */
    public const MANUFACTURER_CONTEXT = 'com_alfa.manufacturer';

    /**
     * The texts prepared in this request, by context, then by the text as the shop wrote it.
     *
     * @var array<string, array<string, string>>
     *
     * @since  2.3.0
     */
    private static array $prepared = [];

    /**
     * The text after the content plugins ran on it in a context; a text with nothing in it is left as it is.
     *
     * @param string $text The text, HTML.
     * @param string $context Where it comes from: a product's page (the default), a category's or a manufacturer's.
     *
     * @since  2.3.0
     */
    public static function text(string $text, string $context = self::CONTEXT): string
    {
        if (trim($text) === '') {
            return $text;
        }

        return self::$prepared[$context][$text] ??= (string) HTMLHelper::_('content.prepare', $text, '', $context);
    }
}
