<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Joomla\CMS\Form\Form;
use RuntimeException;

/**
 * A label's look, written once in forms/label_look.xml: its text per language, its colours, an extra class, where it
 * shows on a catalogue card and on the product page, and its corner of the image. Three forms carry it and none writes
 * its fields again: the New label's look in the Options (config.xml's subform, whose form is the file itself), a
 * shop's label (label.xml, through {@see self::form()} in LabelModel) and a product's own label, a row of its Labels
 * tab (item_own_label.xml, through {@see self::rows()} in ItemModel). Joomla's form files include no other file, so
 * the forms are put together here, the one way.
 *
 * A form gets the look's fields first, in the file's order, at the head of its first fieldset (of the form itself when
 * it has none), then its own. A field of the form named as one of the look's is no second field: its attributes are
 * laid over the look field's (a shop's label keeps its name in the language tables and requires one; a product's own
 * label shows the shop's text faintly in a language left empty).
 *
 * @since  2.3.0
 */
final class LabelLook
{
    /**
     * A form file with the look's fields in it, as XML Joomla's Form loads (Form::load(), a subform's formsource).
     *
     * @param string $file The form file's path.
     *
     * @return string The form, as XML.
     *
     * @throws RuntimeException When the form file or the look's file cannot be read as a form.
     *
     * @since  2.3.0
     */
    public static function form(string $file): string
    {
        $form = self::document(file: $file);
        $look = self::document(file: \dirname(__DIR__, 3) . '/forms/label_look.xml');
        $formRoot = $form->documentElement;

        if (!$formRoot instanceof DOMElement) {
            throw new RuntimeException('The form ' . basename($file) . ' has no root.');
        }

        $fieldset = (new DOMXPath($form))->query('/form/fieldset')?->item(0);
        $into = $fieldset instanceof DOMElement ? $fieldset : $formRoot;
        $head = $into->firstChild;
        $named = new DOMXPath($form);

        foreach ((new DOMXPath($look))->query('/form/field') ?: [] as $lookField) {
            if (!$lookField instanceof DOMElement) {
                continue;
            }

            $field = $form->importNode($lookField, true);

            if (!$field instanceof DOMElement) {
                continue;
            }

            // The form's own attributes for this field, laid over the look's; its element goes.
            $own = $named->query('//field[@name="' . $lookField->getAttribute('name') . '"]')?->item(0);

            if ($own instanceof DOMElement) {
                foreach ($own->attributes as $attribute) {
                    $field->setAttribute($attribute->nodeName, (string) $attribute->nodeValue);
                }

                $own->parentNode?->removeChild($own);
            }

            $into->insertBefore($field, $head);
        }

        return (string) $form->saveXML($formRoot);
    }

    /**
     * Give a subform of a form its rows' form with the look in it: its formsource, a form file's path from the site's
     * root, becomes that file with the look's fields ({@see self::form()}). Called before the form's fields are first
     * read (a model's preprocessForm()), so Joomla builds the rows from it.
     *
     * @param Form $form The form.
     * @param string $field The subform's name.
     *
     * @throws RuntimeException When the rows' form cannot be read.
     *
     * @since  2.3.0
     */
    public static function rows(Form $form, string $field): void
    {
        $source = (string) $form->getFieldAttribute(name: $field, attribute: 'formsource');

        if (str_ends_with($source, '.xml')) {
            $form->setFieldAttribute(name: $field, attribute: 'formsource', value: self::form(file: JPATH_ROOT . '/' . ltrim($source, '/')));
        }
    }

    /**
     * A form file, read.
     *
     * @param string $file Its path.
     *
     * @throws RuntimeException When it cannot be read as XML.
     *
     * @since  2.3.0
     */
    private static function document(string $file): DOMDocument
    {
        $document = new DOMDocument();
        $text = is_file($file) ? file_get_contents($file) : false;

        if ($text === false || !$document->loadXML($text)) {
            throw new RuntimeException('The form ' . basename($file) . ' could not be read.');
        }

        return $document;
    }
}
