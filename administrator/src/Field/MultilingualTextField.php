<?php

/**
 * @version    CVS: 1.0.1
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasMultilingualNamesTrait;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\TextField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use SimpleXMLElement;

/**
 * MultilingualTextField
 *
 * Renders one text input per installed language, each with a unique name
 * following the convention:
 *   jform[{fieldName}_{langCode}]
 * e.g.  jform[name_en_gb],  jform[name_el_gr],  jform[alias_en_gb]
 *
 * How values are loaded
 * The submitted value wins; the stored row is the fallback.
 *
 * AlfaAdminModel declares one MultilingualStorage sibling per language for every
 * translatable field, so the flat keys are REAL form fields: they survive
 * Form::filter(), the session stash a failed save writes, and Form::bind(). setup()
 * therefore reads the form registry first and only reaches the language tables for
 * what the form did not carry, which is what makes a failed save redisplay what the
 * admin typed instead of repainting the stale saved row over it.
 *
 * The database read still needs no model involvement:
 *   - The item ID from the form registry (the id field IS in the XML).
 *   - The table and PK column declared as XML attributes on the field.
 *
 * Required XML attributes
 * multilingual_table  - Base table name       (e.g. "#__alfa_categories").
 * multilingual_pk     - PK column in lang tables  (e.g. "id_category").
 *
 * Required handling
 * Joomla's parent::setup() appends 'required' to $this->class when required="true"
 * is set in the XML. We strip it from the base class and re-apply it only to the
 * default-language input so non-default inputs are never marked required.
 * Server-side validation is proxied against the default-language value.
 *
 * Usage in a Joomla form XML:
 *   <field name="name"
 *          type="MultilingualText"
 *          multilingual_table="#__alfa_categories"
 *          multilingual_pk="id_category"
 *          label="COM_ALFA_FIELD_NAME"
 *          required="true" />
 *
 * hint_from names another field of the form whose value is every input's placeholder, as it is written: a module's
 * title per language (JSON mode, hint_from="title") shows the module's own title, which a language left empty keeps.
 * Such a field falls back to another value, so on a site of one content language it is not shown (its one box would
 * be a second box for that value): it draws no label and no box, only hidden inputs that carry what it holds, every
 * language's, so a save keeps it, and it shows again once a second language is published
 * (MultilingualHelper::singleContentLanguage(), the rule textOrFallback() reads it by).
 *
 * default_hint is the placeholder of the default language's input alone, where hint stays the other inputs' while
 * nothing stands in for them: a page section's title, required in the shop's main language, says so in that box
 * (default_hint="COM_ALFA_FORM_HINT_PAGESECTION_TITLE_REQUIRED", Required (main language)).
 *
 * @since  1.0.0
 */
class MultilingualTextField extends TextField implements MultilingualFieldInterface
{
    use HasMultilingualNamesTrait;

    protected $type = 'MultilingualText';

    /**
     * The placeholder read from another field of the form (hint_from), shown as it is written; '' for none.
     *
     * @since  2.3.0
     */
    private string $hintText = '';

    /**
     * In JSON mode, the {language: text} map as stored, every language's, those not published now included: what the
     * field carries while it is not shown.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private array $storedMap = [];

    //  Lifecycle

    /**
     * Build the per-language value array: what was submitted, else what is stored.
     *
     * The flat keys are declared as MultilingualStorage siblings by AlfaAdminModel, so they
     * reach the form registry like any other field. Only the languages the form did not carry
     * are read from the language tables, using the item ID (id IS in the XML) and the table/pk
     * declared as XML attributes on the field definition.
     *
     * For new items with nothing submitted (id = 0) all inputs are initialised with empty strings.
     *
     * @param SimpleXMLElement $element The form field XML definition.
     * @param mixed $value The base field value: always empty in column mode, the {lang: text} map in JSON mode.
     * @param string|null $group The field group name.
     *
     *
     * @since  1.0.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null): bool
    {
        $result = parent::setup($element, $value, $group);

        $languages = LanguageHelper::getLanguages('lang_code');

        if ($this->isJsonMode()) {
            // Value/JSON mode (no lang-table binding): the value is a {lang: text}
            // map carried inline, e.g. inside a plugin's params subform. It can
            // arrive as an array, a stdClass (from the Registry), or a JSON
            // string. A bare legacy string (pre-multilingual single label) maps
            // to the default language so existing options keep their label.
            $default = $this->defaultLangCode();

            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $map = is_array($decoded) ? $decoded : ($value !== '' ? [$default => $value] : []);
            } else {
                $map = (array) $value;
            }

            $this->storedMap = array_filter($map, static fn (mixed $text): bool => is_string($text));
            $this->hideWhereNotNeeded();

            $arrayValue = [];

            foreach ($languages as $langCode => $language) {
                $formatted = $this->formatLangCode($langCode);
                $arrayValue[$formatted] = (string) ($map[$formatted] ?? '');
            }

            $this->value = $arrayValue;

            return $result;
        }

        // Column mode: the flat keys (name_en_gb, alias_el_gr ...) are declared storage siblings,
        // so the form registry carries what was submitted. Table and PK come from XML attributes
        // so the fallback read stays reusable across any entity without model involvement.
        $itemId = (int) $this->form->getValue('id', null);
        $table = (string) ($this->element['multilingual_table'] ?? '');
        $pk = (string) ($this->element['multilingual_pk'] ?? '');

        $arrayValue = [];
        $missing = [];
        $bound = $this->form->getData();

        foreach ($languages as $langCode => $language) {
            $formatted = $this->formatLangCode($langCode);
            $flatKey = MultilingualHelper::buildLangFieldKey($this->fieldname, $formatted);

            // exists(), not get(): Registry::get() hands back its default for an empty string,
            // so an input the admin deliberately cleared would be repainted from the stored row.
            if ($bound->exists($flatKey)) {
                $arrayValue[$formatted] = (string) $bound->get($flatKey);

                continue;
            }

            $arrayValue[$formatted] = '';
            $missing[$formatted] = $flatKey;
        }

        // Only reach the language tables for what the form did not carry.
        if ($missing !== [] && $itemId > 0 && $table !== '' && $pk !== '') {
            $flatData = MultilingualHelper::getMultilingualDataFlat(
                currentId:         $itemId,
                primaryColumnName: $pk,
                tableName:         $table,
            );

            foreach ($missing as $formatted => $flatKey) {
                $arrayValue[$formatted] = $flatData[$flatKey] ?? '';
            }
        }

        $this->value = $arrayValue;
        $this->hideWhereNotNeeded();

        return $result;
    }

    /**
     * A field that falls back to another value (hint_from) is not shown on a site of one content language: Joomla then
     * draws its input alone (FormField::renderField()), which carries what it holds as hidden inputs.
     *
     * @since  2.3.0
     */
    private function hideWhereNotNeeded(): void
    {
        if ((string) ($this->element['hint_from'] ?? '') !== '' && MultilingualHelper::singleContentLanguage()) {
            $this->hidden = true;
        }
    }

    /**
     * What a field not shown carries: one hidden input per language it holds, every language's in JSON mode, so a save
     * keeps the texts of a language not published now as well.
     *
     * @since  2.3.0
     */
    private function carriedInputs(): string
    {
        $esc = static fn (string $text): string => htmlspecialchars($text, ENT_COMPAT, 'UTF-8');
        $carried = $this->isJsonMode() ? $this->storedMap : (is_array($this->value) ? $this->value : []);
        $html = '';

        foreach ($carried as $formatted => $text) {
            $name = $this->isJsonMode() ? $this->name . '[' . $formatted . ']' : $this->buildLanguageInputName((string) $formatted);
            $html .= '<input type="hidden" name="' . $esc($name) . '" value="' . $esc((string) $text) . '" />';
        }

        return $html;
    }

    /**
     * Value/JSON mode is active when no lang-table is bound. In that mode the
     * field renders the same per-language inputs but stores a {lang: text} map
     * inline as its own value (plugin params, subforms) instead of reading and
     * writing language tables. Column mode is used when multilingual_table is set.
     *
     *
     * @since  1.0.0
     */
    private function isJsonMode(): bool
    {
        return (string) ($this->element['multilingual_table'] ?? '') === '';
    }

    //  Rendering

    /**
     * Render one text input per installed language.
     *
     * Uses $this->required (bool) which Joomla's parent::setup() already parsed
     * from the XML attribute; handles both required="true" and required="required".
     * Only the default-language input receives the HTML5 `required` attribute and
     * Joomla's `.required` CSS class, matching native Joomla field markup.
     *
     * @return string HTML markup for all language inputs.
     *
     * @since  1.0.0
     */
    protected function getInput(): string
    {
        // Not shown (a field that falls back to another value, on a site of one content language): what it holds only.
        if ($this->hidden) {
            return $this->carriedInputs();
        }

        $app = WebApp::of(Factory::getApplication());

        // The field also renders outside the component (the Options screen, a plugin's or a module's form), where
        // the component's assets are not registered yet.
        $assets = $app->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useStyle('com_alfa.multilingual-fields')
            ->useScript('com_alfa.multilingual-fields');

        $languages = LanguageHelper::getLanguages('lang_code');
        $isMultilang = count($languages) > 1;
        $isRequired = $this->required;
        $hintFrom = (string) ($this->element['hint_from'] ?? '');
        $this->hintText = $hintFrom !== '' ? trim((string) $this->form->getValue($hintFrom)) : '';
        $defaultLangCode = $this->defaultLangCode();
        $jsonMode = $this->isJsonMode();

        $items = '';
        $values = is_array($this->value) ? $this->value : [];

        foreach ($languages as $langCode => $language) {
            $formatted = $this->formatLangCode($langCode);
            $isDefault = ($formatted === $defaultLangCode);

            $inputId = $this->id . '_' . $formatted;
            // Column mode emits a flat key (name_en_gb) that saveMultilingualData
            // harvests into lang tables, derived from the field's REAL name so it
            // honours the form control/group (jform[name_en_gb] top-level, or
            // jform[group][name_en_gb] nested). JSON mode appends [lang] to the
            // container-managed name so the value nests as a {lang: text} map
            // inside the params / subform row.
            $inputName = $jsonMode
                ? $this->name . '[' . $formatted . ']'
                : $this->buildLanguageInputName($formatted);
            $val = $values[$formatted] ?? '';

            // Only the default-language input is marked required
            $required = $isRequired && $isDefault;

            $items .= '<div class="ml-field-item">'
                . $this->buildInputHtml($inputId, $inputName, $val, $required, $isDefault, $this->fallbackHint($values, $formatted))
                . ($isMultilang ? $this->buildFlagHtml($language) : '')
                . '</div>';
        }

        // Default to two languages per row; set fields_per_line="1" to opt back
        // into the stacked layout, or a higher number for more columns. The exact
        // column count is emitted inline so it holds for any language count.
        // Base classes live in media/com_alfa/css/admin/multilingual-fields.css.
        $perLine = (int) ($this->element['fields_per_line'] ?? 2);

        if ($perLine >= 2) {
            // Emit the column count as a CSS var (not grid-template-columns directly)
            // so the stylesheet can collapse to one-per-row on phones without an
            // !important fight against an inline declaration.
            return '<div class="ml-field-grid" style="--ml-cols: ' . $perLine . ';">'
                . $items . '</div>';
        }

        return '<div class="ml-field-stack">' . $items . '</div>';
    }

    //  Validation

    /**
     * Proxy Joomla's built-in validation rules (required, maxlength, etc.)
     * against the default-language scalar value instead of the raw array.
     *
     * jform[name] is never submitted (only jform[name_en_gb] etc. are), so $value is always
     * empty. The per-language keys ARE declared storage siblings, so the filtered $input carries
     * them; anything the form does not carry is read from this field's own POST.
     *
     * @param mixed $value Always empty in column mode, ignored; the {lang: text} map in JSON mode.
     * @param string|null $group The optional form group path.
     * @param \Joomla\Registry\Registry|null $input The full FILTERED form data.
     *
     * @return bool|Exception True if valid, Exception on failure.
     *
     * @since  1.0.0
     */
    public function validate($value, $group = null, ?\Joomla\Registry\Registry $input = null): bool|Exception
    {
        $defaultLangCode = $this->defaultLangCode();

        if ($this->isJsonMode()) {
            // JSON/inline mode: the value is this row's {lang: text} map, an
            // array, or a stdClass from the Registry. Validate the
            // default-language entry against the real rules.
            $map = is_string($value) ? (json_decode($value, true) ?: []) : (array) $value;
            $scalarValue = (string) ($map[$defaultLangCode] ?? '');
        } else {
            // Column mode: jform[name] itself is never posted, so validate the default
            // language's own key, from the filtered data when the form carries it, else from
            // this field's own POST.
            $scalarValue = $this->submittedLanguageValue($defaultLangCode, $input, $group);
        }

        // Proxy Joomla's rules (required, maxlength, ...) against the
        // default-language scalar, regardless of storage mode.
        return parent::validate($scalarValue, $group, $input);
    }

    //  Private helpers

    /**
     * Render a plain <input type="text"> element.
     *
     * We build the element directly rather than delegating to the parent's
     * layout renderer because the renderer expects $this->value / $this->id
     * to be the canonical values and does not support per-language overrides.
     *
     * parent::setup() appends 'required' to $this->class when required="true" is
     * set in the XML. We strip it from the base class here and re-apply it only
     * when $required is true, so non-default language inputs are never affected.
     *
     * The second ?: 'form-control' fallback is necessary because when $this->class
     * contains only 'required' and nothing else, stripping it leaves an empty string.
     *
     * @param string $id The input element ID.
     * @param string $name The input element name (array notation).
     * @param string $value The pre-filled value for this language.
     * @param bool $required Whether to add `required` and `.required` class.
     * @param bool $isDefault Whether it is the default language's box, the one the others fall back to.
     * @param string $fallback What a visitor of its language reads while it is empty (fallbackHint()), shown faintly.
     *
     * @return string HTML <input> tag.
     *
     * @since  1.0.0
     */
    private function buildInputHtml(
        string $id,
        string $name,
        string $value,
        bool $required = false,
        bool $isDefault = false,
        string $fallback = '',
    ): string {
        // Strip 'required' that parent::setup() injected into $this->class.
        // The second ?: 'form-control' guards against $this->class being *only*
        // 'required'. After stripping that, trim() returns '' which is falsy.
        $baseClass = trim(str_replace('required', '', $this->class ?: 'form-control')) ?: 'form-control';

        $attrs = [
            'type' => 'text',
            'id' => $id,
            'name' => $name,
            'value' => $value,
            'class' => trim($baseClass . ($required ? ' required' : '')),
        ];

        if (!empty($this->size)) {
            $attrs['size'] = (int) $this->size;
        }
        if (!empty($this->maxlength)) {
            $attrs['maxlength'] = (int) $this->maxlength;
        }
        if ($this->readonly) {
            $attrs['readonly'] = 'readonly';
        }
        if ($this->disabled) {
            $attrs['disabled'] = 'disabled';
        }
        // The placeholder: another field's text (hint_from), else the default language's own (default_hint) in its box,
        // else what the storefront shows in this language while the box is empty, else the field's own hint. The script
        // keeps the third live as the default language's box is typed in (multilingual-fields.js).
        $defaultHint = (string) ($this->element['default_hint'] ?? '');

        if ($this->hintText !== '') {
            $attrs['placeholder'] = $this->hintText;
        } elseif ($isDefault && $defaultHint !== '') {
            $attrs['placeholder'] = Text::_($defaultHint);
        } elseif ($fallback !== '') {
            $attrs['placeholder'] = $fallback;
        } elseif (!empty($this->hint)) {
            $attrs['placeholder'] = Text::_($this->hint);
        }

        if ($this->hintText === '') {
            if ($isDefault) {
                $attrs['data-ml-default'] = '';
            } elseif ($this->showsFallback()) {
                $attrs['data-ml-fallback'] = !empty($this->hint) ? Text::_($this->hint) : '';
            }
        }

        // HTML5 native required: only on the default-language input
        if ($required) {
            $attrs['required'] = '';
        }

        $attrString = '';

        foreach ($attrs as $attrName => $attrValue) {
            $attrString .= ' ' . $attrName . '="' . htmlspecialchars((string) $attrValue, ENT_COMPAT, 'UTF-8') . '"';
        }

        return '<input' . $attrString . ' />';
    }

    /**
     * Render a small flag image pinned to the right edge of the wrapper div.
     * Falls back to a plain text language code when no flag image is available.
     *
     * @param object $language Language object from LanguageHelper::getLanguages().
     *
     * @return string HTML image tag or text fallback.
     *
     * @since  1.0.0
     */
    private function buildFlagHtml(object $language): string
    {
        if (empty($language->image)) {
            return '<span class="ml-field-flag ml-field-flag--text">'
                . htmlspecialchars($language->sef, ENT_COMPAT, 'UTF-8')
                . '</span>';
        }

        return HTMLHelper::_(
            'image',
            'mod_languages/' . $language->image . '.gif',
            $language->title_native,
            [
                'title' => $language->title_native,
                'class' => 'ml-field-flag',
            ],
            true,
        );
    }
}
