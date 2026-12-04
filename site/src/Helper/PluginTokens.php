<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

use Alfa\Component\Alfa\Administrator\Event\Catalog\TextCodesEvent;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;

defined('_JEXEC') or die;

/**
 * The tags of the content plugins in a text the shop writes, the one place that knows their syntax: a name in braces,
 * alone or with what it says after a space or an equals sign, or its closing form ({/loadposition}). A non-breaking
 * space, typed or written as an entity, counts as a space, as the editors leave it.
 *
 * Two questions, two answers:
 *
 *   taken out  where a text is shown without the content plugins (AlfaHelper::withoutPluginTokens()), exactly the tags
 *              someone reads: the shop's own codes ({afield 3}, {aproduct weight}, {apayment}, {ashipping}), Joomla's
 *              own ({loadmodule mod_custom,Title}, {loadmoduleid 5}, {loadposition banner}, {emailcloak=off},
 *              {field 3}, {fieldgroup 2}) and the codes an extension declares on onAlfaTextCodes
 *              ({@see TextCodesEvent}), {mycard 12} once a plugin declares mycard. Any other text in braces stays as
 *              typed: "sizes {S M}", "{mycards 3}", which is no code, and the tags of an extension that declares none.
 *   any tag    whether a text holds a tag of any content plugin at all (holdsAny()): a word in lower case in braces,
 *              whoever reads it. For example the page section's trial says such a text needs the content plugins.
 *
 * @since  2.3.0
 */
final class PluginTokens
{
    /**
     * The event an extension declares the names of its codes on.
     *
     * @since  2.3.0
     */
    public const EVENT = 'onAlfaTextCodes';

    /**
     * Any tag of a content plugin: a name in lower case letters, digits or underscores, at least two of them. Text in
     * braces that starts with a capital or a sign, such as "{S M}" or "{ 3 }", is the shop's own words.
     *
     * @since  2.3.0
     */
    private const ANY_TAG = '/\{\/?[a-z][a-z0-9_]+(?:(?:\s|=|&nbsp;|\xC2\xA0)[^{}]*)?\}/';

    /**
     * The pattern of the tags taken out, made once in a request from the names.
     *
     * @since  2.3.0
     */
    private static ?string $pattern = null;

    /**
     * The names whose tags are taken out: the shop's codes, Joomla's own tags, then the names the extensions declare,
     * asked once in a request.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function names(): array
    {
        $event = new TextCodesEvent(self::EVENT, []);
        AlfaPluginHelper::get()->dispatchIsolated($event);

        return array_values(array_unique([...TextTokens::NAMES, ...TextTokens::JOOMLA_TOKENS, ...$event->names()]));
    }

    /**
     * The text with every tag someone reads taken out, its HTML kept: "Winter {mycard 12}{loadposition banner} sale"
     * reads "Winter  sale" while a plugin declares mycard, "Winter {mycard 12} sale" while none does.
     *
     * @param string $html The text, HTML.
     *
     * @since  2.3.0
     */
    public static function strip(string $html): string
    {
        if (!str_contains($html, '{')) {
            return $html;
        }

        if (self::$pattern === null) {
            $names = self::names();
            // The longer name first, so {loadmoduleid 5} is never read as {loadmodule} and "id 5".
            usort($names, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
            self::$pattern = '/\{\/?(?:' . implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names))
                . ')(?:(?:\s|=|&nbsp;|\xC2\xA0)[^{}]*)?\}/i';
        }

        return (string) (preg_replace(self::$pattern, '', $html) ?? $html);
    }

    /**
     * Whether a text holds a tag of any content plugin, whoever reads it: "{gallery}stories{/gallery}" and
     * "{mycard 12}" do, "sizes {S M}" does not.
     *
     * @param string $html The text, HTML.
     *
     * @since  2.3.0
     */
    public static function holdsAny(string $html): bool
    {
        return str_contains($html, '{') && preg_match(self::ANY_TAG, $html) === 1;
    }

    /**
     * Forget the names asked in this request, so the next text asks again: for a test that installs or removes a
     * declaring plugin within one run.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$pattern = null;
    }
}
