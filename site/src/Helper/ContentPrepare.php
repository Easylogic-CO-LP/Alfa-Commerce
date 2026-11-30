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
 * A text the shop writes for a product page (the short description, the description, the bodies of the page
 * sections) as Joomla's content plugins leave it, as an article's text: {loadmodule}, {loadmoduleid}, email cloaking
 * and the rest, through HTMLHelper::_('content.prepare') in the context com_alfa.item. Each text is prepared once in
 * a request, however often it is drawn.
 *
 * @since  2.3.0
 */
final class ContentPrepare
{
    /**
     * The context the content plugins are told the texts come from.
     *
     * @since  2.3.0
     */
    public const CONTEXT = 'com_alfa.item';

    /**
     * The texts prepared in this request, by the text as the shop wrote it.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private static array $prepared = [];

    /**
     * The text after the content plugins ran on it; a text with nothing in it is left as it is.
     *
     * @param string $text The text, HTML.
     *
     * @since  2.3.0
     */
    public static function text(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        return self::$prepared[$text] ??= (string) HTMLHelper::_('content.prepare', $text, '', self::CONTEXT);
    }
}
