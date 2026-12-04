<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;

/**
 * The language a page section's Try on a product opens the product's page in, beside the visitor: one of the site's
 * published content languages, each named for the administrator (Αγγλικά (English) on a Greek screen), on the
 * administrator's own at first when it is one of them, else on the shop's default ({@see SectionTrial::language()}).
 * A shop of one language is not asked it: the field is not drawn, and the trial reads that language.
 *
 *   <field name="trial_language" type="sectiontriallanguage" filter="unset" ... />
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
     * Not drawn on a shop of one language; on the administrator's language, or the shop's default, at first.
     *
     * @param \SimpleXMLElement $element The field's element.
     * @param mixed $value The value.
     * @param string|null $group The field's group.
     *
     * @since  2.3.0
     */
    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $ready = parent::setup($element, $value, $group);
        $this->hidden = \count(MultilingualHelper::publishedLanguages()) < 2;

        if ((string) $this->value === '') {
            $this->value = array_search(SectionTrial::language(posted: ''), MultilingualHelper::publishedLanguages(), true) ?: '';
        }

        return $ready;
    }

    /**
     * The site's published content languages, by tag, each named for the administrator.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();

        foreach (array_keys(MultilingualHelper::publishedLanguages()) as $tag) {
            $options[] = HTMLHelper::_('select.option', $tag, MultilingualHelper::languageName(langCode: $tag));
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
