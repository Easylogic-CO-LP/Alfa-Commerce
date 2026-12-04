<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field\Traits;

\defined('_JEXEC') or die;

use Joomla\CMS\Layout\FileLayout;
use SimpleXMLElement;

/**
 * The CSS variables a style setting stands for, shown under its description on a line of their own: "CSS: --name".
 *
 * A field names them in its XML, cssvariables="--name" (several apart by commas, when the setting fills more than
 * one), never in a language string: they are code, the same in every language, and no translation can change them.
 * The description keeps the plain words, what the setting does and what an empty value gives; a developer reads the
 * variable on the line below it. A field that names none is drawn as Joomla draws it.
 *
 * Every extension of the package draws the line the same way: its style fields are the types that use this trait
 * ({@see \Alfa\Component\Alfa\Administrator\Field\StylecolorField}, {@see \Alfa\Component\Alfa\Administrator\Field\StylenumberField}),
 * and a field drawn by its own layout (a module's card look) draws the line with the same layout,
 * {@see self::CSS_VARIABLES_LAYOUT}.
 *
 * @since  2.3.0
 */
trait HasCssVariablesTrait
{
    /**
     * The layout of the field's row: Joomla's own (joomla.form.renderfield), with the variables' line under the
     * description.
     *
     * @since  2.3.0
     */
    public const STYLE_FIELD_LAYOUT = 'form.stylefield';

    /**
     * The layout of the variables' line, for every extension that draws one.
     *
     * @since  2.3.0
     */
    public const CSS_VARIABLES_LAYOUT = 'form.cssvariables';

    /**
     * The variables the setting stands for, as its XML names them.
     *
     * @var list<string>
     * @since 2.3.0
     */
    protected array $cssVariables = [];

    /**
     * Joomla's setup, and the variables the XML names: each a CSS custom property's name (two hyphens, then lower
     * case letters, digits and single hyphens); anything else is not shown.
     *
     * @param SimpleXMLElement $element The field's XML element.
     * @param mixed $value The field's value.
     * @param string|null $group The field's group.
     *
     * @return bool Whether the field is set up.
     *
     * @since  2.3.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        if (!parent::setup($element, $value, $group)) {
            return false;
        }

        $this->cssVariables = array_values(array_filter(
            array_map('trim', explode(',', (string) ($element['cssvariables'] ?? ''))),
            static fn (string $name): bool => preg_match('/^--[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) === 1,
        ));

        if ($this->cssVariables !== []) {
            $this->renderLayout = self::STYLE_FIELD_LAYOUT;
        }

        return true;
    }

    /**
     * Joomla's layout data, with the variables.
     *
     * @return array<string, mixed> The layout data.
     *
     * @since  2.3.0
     */
    protected function getLayoutData()
    {
        return parent::getLayoutData() + ['cssVariables' => $this->cssVariables];
    }

    /**
     * The row's layout is the component's ({@see self::STYLE_FIELD_LAYOUT}), read where Joomla reads a component's
     * layouts (a template's override of it first); every other layout, the input's included, as Joomla finds it.
     *
     * @param string $layoutId The layout.
     *
     * @return FileLayout The layout's renderer.
     *
     * @since  2.3.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        if ($layoutId !== self::STYLE_FIELD_LAYOUT) {
            return parent::getRenderer($layoutId);
        }

        $renderer = new FileLayout($layoutId, null, ['component' => 'com_alfa', 'client' => 1]);
        $renderer->setDebug($this->isDebugEnabled());

        return $renderer;
    }
}
