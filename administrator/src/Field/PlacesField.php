<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryPickerPolicy;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * A picker of places, named in the language of the page, that never reads the whole places table.
 *
 * THE MARKET PICKER (the rule forms, the payment and shipping methods, the carrier zones, the country field's
 * settings): the places the storefront offers, each country followed by the published places inside it, read from the
 * published countries down ({@see PlaceTree::offered()}); a place the field already holds stays, named with the state
 * it or a place above it is in ("Crete (unpublished)"), the market rule of CategoryPickerPolicy.
 *
 * THE PARENT PICKER (allStates="true", a place's own parent): every country of the shop, whatever its state, by name,
 * and the parent the place has, labelled with the places above it; as staff type, the places of every depth and state
 * whose name holds the text or whose code begins with it, from the server ({@see PlaceTree::search()}), so the picker
 * never holds the whole table. Never the place itself or a place inside it.
 *
 * THE COUNTRY PICKER (countries="true", the list's filter by country): every country of the shop, whatever its state,
 * by name.
 *
 * A shop that holds every region of many countries publishes the ones it sells to, so either list stays the size of
 * what the shop offers.
 *
 * @since  2.3.0
 */
class PlacesField extends ListField
{
    /**
     * The form field type.
     *
     * @var string
     *
     * @since  2.3.0
     */
    protected $type = 'Places';

    /**
     * The options: the XML's own (a header such as "None") first, then the places.
     *
     * @return array<int, object|array>
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $held = array_values(array_filter(array_map('intval', (array) $this->value), static fn (int $id): bool => $id > 0));
        $parentPicker = (string) ($this->element['allStates'] ?? '') === 'true';
        $listed = [];
        $places = (string) ($this->element['countries'] ?? '') === 'true' ? PlaceTree::countries() : PlaceTree::offered();

        if ($parentPicker) {
            $self = $this->currentId();
            // Every country, of any state, by name; a place at any depth comes from the server as staff type.
            $places = array_values(array_filter(
                PlaceTree::countries(),
                static fn (object $place): bool => $self === 0 || !\in_array($self, PlaceTree::placesFor(placeId: (int) $place->id), true),
            ));
            $deeper = array_values(array_filter($held, static fn (int $id): bool => \count(PlaceTree::placesFor(placeId: $id)) > 1));

            foreach (PlaceTree::labels(placeIds: $deeper) as $id => $label) {
                $options[] = (object) ['value' => (string) $id, 'text' => $label, 'disable' => false];
                $listed[$id] = true;
            }
        }

        foreach ($places as $place) {
            $listed[(int) $place->id] = true;
            $options[] = (object) [
                'value' => (string) $place->id,
                'text' => str_repeat('-', (int) $place->depth) . $place->name,
                'disable' => false,
            ];
        }

        // A place the field holds that is not listed: kept, named with its state.
        $missing = array_values(array_filter($held, static fn (int $id): bool => !isset($listed[$id])));

        if ($missing !== []) {
            $tree = PlaceTree::tree(placeIds: $missing);
            $names = PlaceTree::names(placeIds: $missing);

            foreach ($missing as $id) {
                $options[] = (object) [
                    'value' => (string) $id,
                    'text' => CategoryPickerPolicy::placeLabel(text: $names[$id] ?? ('#' . $id), reason: CategoryPickerPolicy::placeReason(id: $id, tree: $tree)),
                    'disable' => false,
                ];
            }
        }

        return $options;
    }

    /**
     * The field: the parent picker searches the server as staff type (task places.search), the other pickers render
     * with the layout the form names.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        if ((string) ($this->element['allStates'] ?? '') !== 'true') {
            return parent::getInput();
        }

        $data = $this->getLayoutData();
        $data['options'] = (array) $this->getOptions();
        $data['url'] = Route::_('index.php?option=com_alfa&task=places.search&exclude=' . $this->currentId() . '&' . Session::getFormToken() . '=1', false);

        return LayoutHelper::render('places.picker', $data, null, ['component' => 'com_alfa', 'client' => 1]);
    }

    /**
     * The id of the place the form edits; 0 for a new one.
     *
     * @since  2.3.0
     */
    private function currentId(): int
    {
        return (int) ($this->form?->getValue((string) ($this->element['currentIdField'] ?? 'id')) ?? 0);
    }
}
