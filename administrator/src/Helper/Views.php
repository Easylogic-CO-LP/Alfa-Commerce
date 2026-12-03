<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use InvalidArgumentException;
use Joomla\CMS\MVC\View\AbstractView;
use UnexpectedValueException;

/**
 * Our own views, by their class, for code that draws one outside the request that would (a module, a service).
 *
 * The MVC factory hands a view back typed as any view could be; here the code names the class and gets that class back,
 * checked, as {@see Models} does for models.
 *
 * @since  2.3.0
 */
final class Views
{
    /**
     * Create one of our views through the MVC factory of com_alfa.
     *
     * The factory's name, prefix and type are read off the class: Items\HtmlView of the Site namespace is
     * createView('Items', 'Site', 'Html').
     *
     * @template T of AbstractView
     *
     * @param class-string<T> $class The view, e.g. Items\HtmlView::class.
     * @param array<string, mixed> $config Its configuration, e.g. ['base_path' => JPATH_SITE . '/components/com_alfa'].
     *
     * @return T
     *
     * @throws InvalidArgumentException When the class is not a view of com_alfa.
     * @throws UnexpectedValueException When the factory gives no view of that class.
     *
     * @since  2.3.0
     */
    public static function create(string $class, array $config = []): AbstractView
    {
        if (!preg_match('/^Alfa\\\\Component\\\\Alfa\\\\(Administrator|Site)\\\\View\\\\(\w+)\\\\(\w+)View$/', $class, $parts)) {
            throw new InvalidArgumentException($class . ' is not a view of com_alfa.');
        }

        [, $prefix, $name, $type] = $parts;
        $view = Models::factory()->createView($name, $prefix, $type, $config);

        if (!$view instanceof $class) {
            throw new UnexpectedValueException(\sprintf('The view %s was asked for; %s came.', $class, get_debug_type($view)));
        }

        return $view;
    }
}
