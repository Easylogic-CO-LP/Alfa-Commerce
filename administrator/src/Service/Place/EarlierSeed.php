<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

/**
 * The places as earlier Alfa Commerce installations wrote them, where that is not the list's name and codes.
 *
 * The list's English names of the countries are the ones the installation of 2.2.1 wrote; the first releases wrote a
 * few countries with older names and codes ("Czech Republic"; East Timor as TP). A shop that updates holds those rows.
 * The first import recognises a row still exactly as an installation wrote it, name and codes compared byte for byte,
 * and gives it the list's names in every language and the list's codes; any other text is the shop's own and stays
 * ({@see PlaceImport}). A row whose codes changed since (East Timor, TP) is found by that exact row only.
 *
 * @since  2.3.0
 */
final class EarlierSeed
{
    /**
     * By the key of the country of the list: every [name, code2, code3] an installation wrote for it that is not the
     * list's English name with the list's codes.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string}>>
     *
     * @since  2.3.0
     */
    public const COUNTRIES = [
        'BA' => [['Bosnia and Herzegowina', 'BA', 'BIH']],
        'BL' => [['St. Barthelemy', 'XB', 'XSB']],
        'CD' => [['The Democratic Republic of Congo', 'DC', 'DRC']],
        'CI' => [['Cote D\'Ivoire', 'CI', 'CIV']],
        'CZ' => [['Czech Republic', 'CZ', 'CZE']],
        'GW' => [['Guinea-bissau', 'GW', 'GNB']],
        'HM' => [['Heard and Mc Donald Islands', 'HM', 'HMD']],
        'MF' => [['Sint Maarten (French Antilles)', 'MF', 'MAF']],
        'MK' => [['Macedonia, The Former Yugoslav Republic of', 'MK', 'MKD']],
        'MO' => [['Macau', 'MO', 'MAC']],
        'PM' => [['St. Pierre and Miquelon', 'PM', 'SPM']],
        'PS' => [['Palestinian Territory, occupied', 'PS', 'PSE']],
        'RE' => [['Reunion', 'RE', 'REU']],
        'RO' => [['Romania', 'RO', 'ROM']],
        'SH' => [['St. Helena', 'SH', 'SHN']],
        'SJ' => [['Svalbard and Jan Mayen Islands', 'SJ', 'SJM']],
        'SX' => [['Sint Maarten (Netherlands Antilles)', 'SX', 'SXM']],
        'SZ' => [['Swaziland', 'SZ', 'SWZ']],
        'TL' => [['East Timor', 'TP', 'TMP']],
        'TR' => [['Turkey', 'TR', 'TUR']],
        'VA' => [['Vatican City State (Holy See)', 'VA', 'VAT']],
        'WF' => [['Wallis and Futuna Islands', 'WF', 'WLF']],
    ];

    /**
     * The rows of the earlier seed that are no country of the list, by id: [name, code2, code3] as that seed wrote
     * them. The Netherlands Antilles were dissolved in 2010; the second East Timor, St. Eustatius and the Canary
     * Islands as a country of their own were rows of that seed alone. A row still exactly so (its id, its two letters
     * and its name) is a place the list dropped: it takes its two letters as its key and is marked retired, kept with
     * its names, state and parent. A row the shop renamed is the shop's own.
     *
     * @var array<int, array{0: string, 1: string, 2: string}>
     *
     * @since  2.3.0
     */
    public const DROPPED = [
        151 => ['Netherlands Antilles', 'AN', 'ANT'],
        240 => ['East Timor', 'XE', 'XET'],
        243 => ['St. Eustatius', 'XU', 'XSE'],
        244 => ['Canary Islands', 'XC', 'XCA'],
    ];

    /**
     * The regions the earlier seed wrote, by id: [name, ISO 3166-2 code, the id of the country it sat in], as that seed
     * wrote them. A row still exactly so (its id, code, name and country) is that region of the list: it takes its code
     * as its key with no file needed and keeps its names, state and parent; each content language's names job names it
     * as it names the countries, and loading its country gives it the list's English name, where the name is still the
     * one the seed wrote. A row the shop renamed or moved is the shop's own until its country is loaded, which links it
     * by its code.
     *
     * @var array<int, array{0: string, 1: string, 2: int}>
     *
     * @since  2.3.0
     */
    public const PLACES = [
        257 => ['East Macedonia and Thrace', 'GR-A', 84],
        258 => ['Central Macedonia', 'GR-B', 84],
        259 => ['West Macedonia', 'GR-C', 84],
        260 => ['Epirus', 'GR-D', 84],
        261 => ['Thessaly', 'GR-E', 84],
        262 => ['Ionian Islands', 'GR-F', 84],
        263 => ['West Greece', 'GR-G', 84],
        264 => ['Central Greece', 'GR-H', 84],
        265 => ['Attica', 'GR-I', 84],
        266 => ['Peloponnese', 'GR-J', 84],
        267 => ['North Aegean', 'GR-K', 84],
        268 => ['South Aegean', 'GR-L', 84],
        269 => ['Crete', 'GR-M', 84],
        270 => ['Mount Athos', 'GR-69', 84],
        271 => ['Canary Islands', 'ES-CN', 195],
        272 => ['Ceuta', 'ES-CE', 195],
        273 => ['Melilla', 'ES-ML', 195],
    ];

    /**
     * The names an installation wrote for a country of the list.
     *
     * @param string $key The country's key.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public static function names(string $key): array
    {
        return array_map(static fn (array $row): string => $row[0], self::COUNTRIES[$key] ?? []);
    }
}
