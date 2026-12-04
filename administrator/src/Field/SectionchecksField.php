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
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\Database\DatabaseInterface;

/**
 * What the product pages would leave out of a page section as its form holds it, under its placement (the layout
 * pagesection.checks): the payment and shipping methods its text names that no product page shows
 * ({@see SectionMethods::warnings()}), and the site template's own product pages that do not print its placement
 * ({@see SectionTemplateCheck}); and, for a section placed Not shown automatically, how to print it, with its own
 * number: write {asection 164} in a product's text, or PageSections::one($this->item, 164) in a template override.
 * Drawn from the body as the form holds it, the stored text or a post kept after a save that failed; the form asks for
 * it again with the editors' texts when the placement or the categories change (the task pagesection.variables). It
 * posts nothing.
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
     * @param int $id The section's number, 0 for one not saved yet.
     *
     * @return array{warnings: list<array{text: string, link: string, list: string}>, template: list<string>, manual: array{id: int, code: string, call: string}|null}
     *
     * @since  2.3.0
     */
    public static function checksData(string $placement, array $texts, int $id = 0): array
    {
        $texts = array_values(array_map('strval', array_filter($texts, 'is_string')));
        $placement = PageSectionPlacement::of($placement);

        return [
            'warnings' => SectionMethods::warnings(db: Factory::getContainer()->get(DatabaseInterface::class), texts: $texts),
            'template' => SectionTemplateCheck::lines(gaps: SectionTemplateCheck::gaps(placements: [$placement])),
            'manual' => $placement->drawnByItself() ? null : PageSectionRecords::printedBy(id: $id),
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
            self::checksData(placement: (string) $this->form->getValue('placement'), texts: $texts, id: (int) $this->form->getValue('id')),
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
