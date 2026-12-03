<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Joomla\CMS\Event\AbstractEvent;

/**
 * The names of the codes in braces an extension draws in the shop's texts (onAlfaTextCodes): where such a text is shown
 * without the content plugins (a list, a module, a search result, the search index), the shop takes out its own codes,
 * Joomla's own tags and the codes of these names, and leaves every other word in braces as typed
 * ({@see \Alfa\Component\Alfa\Site\Helper\PluginTokens}). Asked once in a request, at every loaded listener. A plugin
 * declares its names, the same fluent shape as the access event:
 *
 *   $event->codes('system.alfaspotlight', ['aitem', 'acategory', 'amanufacturer']);
 *
 * With that declaration a category list shows "Winter {aitem 12} sale" as "Winter  sale", and "{aitems 3}", which is
 * no code, as typed. The first argument names the contributing plugin (group.element), as every contribution of the
 * family does. A name is lower case letters, digits or underscores, starting with a letter, two or more; any other is
 * not taken.
 *
 * @since  2.3.0
 */
final class TextCodesEvent extends AbstractEvent
{
    /**
     * The names declared so far, each once.
     *
     * @var array<string, true>
     * @since  2.3.0
     */
    private array $names = [];

    /**
     * Declare the names of the codes a plugin draws in texts.
     *
     * @param string $contributor The contributing plugin, group.element.
     * @param list<string> $names The codes' names, for example ['aitem', 'acategory'].
     *
     * @since  2.3.0
     */
    public function codes(string $contributor, array $names): static
    {
        PluginId::of($contributor);

        foreach ($names as $name) {
            if (\is_string($name) && preg_match('/^[a-z][a-z0-9_]+$/', $name) === 1) {
                $this->names[$name] = true;
            }
        }

        return $this;
    }

    /**
     * Every name declared, each once, in the order first declared.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public function names(): array
    {
        return array_map('strval', array_keys($this->names));
    }
}
