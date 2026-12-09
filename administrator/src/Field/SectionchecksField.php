<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Database\DatabaseInterface;

/**
 * Under a page section's placement and its note (the layout pagesection.checks): what the product pages would leave out
 * of the section as its form holds it, the payment and shipping methods its text names that no product page shows
 * ({@see SectionMethods::warnings()}), and the site template's own product pages that do not print its placement
 * ({@see SectionTemplateCheck}). Drawn from the body as the form holds it, the stored text or a post kept after a save
 * that failed; the form asks for it again with the editors' texts when the placement or the categories change (the
 * task pagesection.variables). The section's ID, code and call are its note's (RecordnoteField). It posts nothing.
 *
 *   <field name="checks" type="sectionchecks" editor_field="body" filter="unset" ... />
 *
 * editor_field names the form's editor of the section's text, a MultilingualEditor (one text per language).
 *
 * @since  2.3.0
 */
class SectionchecksField extends FormField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectionchecks';

    /**
     * The data of the layout pagesection.checks for a section of this placement and these texts.
     *
     * @param string $placement The placement, as stored or posted ({@see PageSectionPlacement::of()}).
     * @param array<mixed> $texts The section's body in each language, HTML.
     *
     * @return array{warnings: list<array{text: string, link: string, list: string}>, template: list<string>}
     *
     * @since  2.3.0
     */
    public static function checksData(string $placement, array $texts): array
    {
        $texts = array_values(array_map('strval', array_filter($texts, 'is_string')));
        $placement = PageSectionPlacement::of($placement);

        return [
            'warnings' => SectionMethods::warnings(db: Factory::getContainer()->get(DatabaseInterface::class), texts: $texts),
            'template' => SectionTemplateCheck::lines(gaps: SectionTemplateCheck::gaps(placements: [$placement])),
        ];
    }

    /**
     * The checks, drawn by the layout pagesection.checks inside the box the form fills again.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        $body = $this->form->getField((string) ($this->element['editor_field'] ?? 'body'));
        $texts = $body !== false && \is_array($body->value) ? $body->value : [];

        return '<div data-section-checks>' . LayoutHelper::render(
            'pagesection.checks',
            self::checksData(placement: (string) $this->form->getValue('placement'), texts: $texts),
            null,
            ['component' => 'com_alfa', 'client' => 1],
        ) . '</div>';
    }

    /**
     * No label of its own: the checks say what they are about.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getLabel()
    {
        return '';
    }
}
