<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Joomla\CMS\Form\Field\ListField;

/**
 * The shop's countries by their ISO 3166-1 two-letter code, named in the language of the page and ordered by name:
 * the value is the code (GR), never a place's id. A place inside a country carries no country code and is not listed.
 *
 * @since  2.3.0
 */
class CountrycodesField extends ListField
{
    /**
     * The form field type.
     *
     * @var string
     *
     * @since  2.3.0
     */
    protected $type = 'Countrycodes';

    /**
     * The options: the XML's own first, then every country that carries a code.
     *
     * @return array<int, object|array>
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $countries = PlaceTree::countries();
        PlaceTree::prime(placeIds: array_map(static fn (object $country): int => (int) $country->id, $countries));
        $seen = [];

        foreach ($countries as $country) {
            $code = (string) (PlaceTree::countryOf(placeId: (int) $country->id)['code2'] ?? '');

            if ($code === '' || isset($seen[$code])) {
                continue;
            }

            $seen[$code] = true;
            $options[] = (object) ['value' => $code, 'text' => $country->name, 'disable' => false];
        }

        return $options;
    }
}
