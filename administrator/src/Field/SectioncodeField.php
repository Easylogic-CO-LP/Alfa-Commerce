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
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

/**
 * The code of a product's own section, whatever its placement, on its row of the product's Sections tab: the code the
 * product's text writes where the section should show, own- and the row's number, selected whole by a click so it can
 * be copied. A row not saved yet has no number: it says the code comes with the product's next save. While the row's
 * Placement is Not shown automatically, one sentence under the code says the section shows only where that code is put
 * in a text of this product; the row's own stylesheet rule (:has()) shows it as the Placement on the form changes,
 * with no request.
 *
 *   the row saved as section 5 -> {asection own-5}
 *
 *   <field name="code" type="sectioncode" filter="unset" showon="page_section_id:0" .../>
 *
 * Posts nothing.
 *
 * @since  2.3.0
 */
class SectioncodeField extends FormField
{
    /**
     * The form field type.
     *
     * @var string
     * @since 2.3.0
     */
    protected $type = 'Sectioncode';

    /**
     * The code, or the sentence that it comes with the first save.
     *
     * @return string
     *
     * @since 2.3.0
     */
    protected function getInput()
    {
        $id = (int) $this->form->getValue('id');
        $code = htmlspecialchars(TextTokens::sectionCode(section: 'own-' . $id), ENT_QUOTES, 'UTF-8');
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();

        // The sentence shows while the row's own Placement is Not shown automatically.
        if (!$wa->assetExists('style', 'com_alfa.inline.section-code')) {
            $wa->addInlineStyle(
                '.subform-repeatable-group:not(:has(select[name$="[placement]"] option[value="' . PageSectionPlacement::Manual->value . '"]:checked)) [data-section-code-manual] { display: none; }',
                ['name' => 'com_alfa.inline.section-code'],
            );
        }

        $manual = '<div class="small text-muted" data-section-code-manual>'
            . ($id > 0 ? Text::sprintf('COM_ALFA_ITEM_SECTION_CODE_MANUAL', '<code>' . $code . '</code>') : Text::_('COM_ALFA_ITEM_SECTION_CODE_MANUAL_NEW'))
            . '</div>';

        if ($id <= 0) {
            return '<div class="form-control-plaintext small text-muted">' . Text::_('COM_ALFA_ITEM_SECTION_CODE_AFTER_SAVE') . '</div>' . $manual;
        }

        return '<div class="form-control-plaintext"><code class="user-select-all">' . $code . '</code></div>' . $manual;
    }
}
