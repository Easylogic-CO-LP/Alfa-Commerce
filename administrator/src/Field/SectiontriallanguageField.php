<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use SimpleXMLElement;

/**
 * The language a page section's Try on a product reads the product's page in, in the popup beside the product and the
 * visitor: one of the site's published content languages, the list the trial takes ({@see SectionTrial::languages()}),
 * each named for the administrator (Αγγλικά (English) on a Greek screen), by its editor tab's code (en_gb). The popup's
 * script chooses the editor tab open when the popup is opened; the shop's main language until then. A shop of one
 * language is not asked it: the field is not drawn, nothing is posted, and the trial reads that language. A discount
 * rule's Try on a product asks it too: the product page's language, the rule's name for shoppers read in it.
 *
 *   <field name="trial_language" type="sectiontriallanguage" filter="unset" ... />
 *
 *   The popup opened from the Greek editor tab    -> Ελληνικά chosen, the page read in Greek
 *   English chosen instead, Try it                 -> the page read in English
 *
 * @since  2.3.0
 */
class SectiontriallanguageField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectiontriallanguage';

    /**
     * The site's languages the trial takes, read once: code => name.
     *
     * @var array<string, string>
     * @since  2.3.0
     */
    private array $languages = [];

    /**
     * Not drawn on a shop of one language; on the shop's main language at first.
     *
     * @param SimpleXMLElement $element The field's element.
     * @param mixed $value The value.
     * @param string|null $group The field's group.
     *
     * @return bool
     *
     * @since  2.3.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        $ready = parent::setup($element, $value, $group);
        $this->languages = SectionTrial::languages();
        $this->hidden = \count($this->languages) < 2;

        if ((string) $this->value === '') {
            $this->value = SectionTrial::language(posted: '');
        }

        return $ready;
    }

    /**
     * The site's published content languages, by their editor tab's code, each named for the administrator.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();

        foreach ($this->languages as $code => $name) {
            $options[] = HTMLHelper::_('select.option', $code, $name);
        }

        return $options;
    }

    /**
     * The list; nothing on a shop of one language.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        return $this->hidden ? '' : parent::getInput();
    }
}
