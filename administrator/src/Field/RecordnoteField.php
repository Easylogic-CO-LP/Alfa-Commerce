<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Form\Field\NoteField;
use Joomla\CMS\Language\Text;

/**
 * The note of a page section, a product's own section, a field or a label, the same on each screen: Joomla's note,
 * drawn as NoteField draws one (the box in the place of the label, with the class the form gives it), with its lines
 * apart. The ID, and a page section's key beside it; the code that prints the record in a product's text, where Alfa
 * Commerce's system plugin draws one (a section, a field; a label has none); and how a template override reaches it
 * (PageSections::one() for a section, ItemFieldsHelper::find() or the field's own layout for a field, the product's
 * labels for a label). Before the first save one line says they come with it. Each code and call is selected whole by a
 * click, so it can be copied. Posts nothing.
 *
 *   <field name="record_note" type="recordnote" kind="section" class="alert alert-info"/>
 *
 * kind is section, ownsection (a row of a product's Sections tab, named own-<id>), field or label.
 *
 * @since  2.3.0
 */
class RecordnoteField extends NoteField
{
    /**
     * The field type.
     *
     * @var string
     * @since 2.3.0
     */
    protected $type = 'Recordnote';

    /**
     * The records a note is for.
     *
     * @since 2.3.0
     */
    public const KINDS = ['section', 'ownsection', 'field', 'label'];

    /**
     * The note's lines for a record, each HTML: the ID (with a page section's key), the code for a product's text
     * where the kind has one, and the template override's way to it; before the first save, the one line that says
     * they come with it.
     *
     * @param string $kind One of KINDS.
     * @param int $id The record's number, 0 before its first save.
     * @param string $key A page section's key, '' for none.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function lines(string $kind, int $id, string $key = ''): array
    {
        if ($id <= 0) {
            return [Text::_($kind === 'ownsection' ? 'COM_ALFA_RECORD_NOTE_NEW_OWN' : 'COM_ALFA_RECORD_NOTE_NEW')];
        }

        $copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
        $lines = [
            $key !== ''
                ? Text::sprintf('COM_ALFA_RECORD_NOTE_ID_KEY', $copyable((string) $id), $copyable($key))
                : Text::sprintf('COM_ALFA_RECORD_NOTE_ID', $copyable((string) $id)),
        ];

        if ($kind === 'section' || $kind === 'ownsection') {
            $printed = PageSectionRecords::printedBy(id: $id, own: $kind === 'ownsection');
            $lines[] = Text::sprintf($kind === 'ownsection' ? 'COM_ALFA_RECORD_NOTE_TEXT_OWNSECTION' : 'COM_ALFA_RECORD_NOTE_TEXT_SECTION', $copyable($printed['code']));
            $lines[] = Text::sprintf('COM_ALFA_RECORD_NOTE_OVERRIDE_SECTION', $copyable($printed['call']));
        } elseif ($kind === 'field') {
            $lines[] = Text::sprintf('COM_ALFA_RECORD_NOTE_TEXT_FIELD', $copyable(TextTokens::fieldCode(field: $id)));
            $lines[] = Text::sprintf(
                'COM_ALFA_RECORD_NOTE_OVERRIDE_FIELD',
                $copyable('ItemFieldsHelper::find($this->item, ' . $id . ')?->render()'),
                $copyable('html/layouts/com_alfa/item/field/' . $id . '.php'),
            );
        } else {
            $lines[] = Text::sprintf(
                'COM_ALFA_RECORD_NOTE_OVERRIDE_LABEL',
                $copyable('$this->item->labels'),
                $copyable('$item->labels'),
                $copyable((string) $id),
                $copyable('$label->shownOn(true)'),
                $copyable('$label->shownOn(false)'),
            );
        }

        return $lines;
    }

    /**
     * The note, as Joomla's NoteField draws one: the label's cell closed and the note's box opened in its place, here
     * with the lines of the record the form holds.
     *
     * @return string
     *
     * @since 2.3.0
     */
    protected function getLabel()
    {
        $kind = \in_array((string) $this->element['kind'], self::KINDS, true) ? (string) $this->element['kind'] : 'section';
        $lines = self::lines(
            kind: $kind,
            id: (int) $this->form->getValue('id'),
            key: $kind === 'section' ? trim((string) $this->form->getValue('section_key')) : '',
        );
        $last = \count($lines) - 1;
        $html = '';

        foreach ($lines as $at => $line) {
            $html .= '<p class="' . ($at === $last ? 'mb-0' : 'mb-1') . '">' . $line . '</p>';
        }

        return '</div><div' . ($this->class !== '' ? ' class="' . htmlspecialchars($this->class, ENT_QUOTES, 'UTF-8') . '"' : '') . '>' . $html;
    }
}
