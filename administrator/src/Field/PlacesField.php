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

/**
 * A picker of places, named in the language of the page, that never reads the whole places table.
 *
 * THE MARKET PICKER (the rule forms, the payment and shipping methods, the carrier zones, the country field's
 * settings): the places the storefront offers, each country followed by the published places inside it, read from the
 * published countries down ({@see PlaceTree::offered()}); a place the field already holds stays, named with the state
 * it or a place above it is in ("Crete (unpublished)"), the market rule of CategoryPickerPolicy.
 *
 * THE PARENT PICKER (allStates="true", a place's own parent): every country of the shop, whatever its state, then the
 * offered places, and the parent the place has; never the place itself or a place inside it.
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
            $self = (int) ($this->form?->getValue((string) ($this->element['currentIdField'] ?? 'id')) ?? 0);
            $countries = PlaceTree::countries();
            $offeredCountries = [];

            foreach ($places as $place) {
                if ($place->depth === 0) {
                    $offeredCountries[$place->id] = true;
                }
            }

            // Every other country, of any state, after the offered places.
            $unoffered = array_values(array_filter($countries, static fn (object $country): bool => !isset($offeredCountries[$country->id])));
            $places = [...$places, ...$unoffered];

            if ($self > 0) {
                $places = array_values(array_filter(
                    $places,
                    static fn (object $place): bool => !\in_array($self, PlaceTree::placesFor(placeId: (int) $place->id), true),
                ));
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
}
