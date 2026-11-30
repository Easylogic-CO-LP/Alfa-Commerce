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
 * The countries as earlier Alfa Commerce installations wrote them, where that is not the list's name and codes.
 *
 * Before the list, the install wrote each country with ISO's English short name ("Korea, Republic of"), and the
 * first releases with older names and a few older codes ("Czech Republic"; East Timor as TP). A shop that updates
 * holds those rows. The first import recognises a row still exactly as an installation wrote it, name and codes
 * compared byte for byte, and gives it the list's names in every language and the list's codes; any other text is
 * the shop's own and stays ({@see PlaceImport}). A row whose codes changed since (East Timor, TP) is found by that
 * exact row only.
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
        'AG' => [['Antigua and Barbuda', 'AG', 'ATG']],
        'BA' => [['Bosnia and Herzegovina', 'BA', 'BIH'], ['Bosnia and Herzegowina', 'BA', 'BIH']],
        'BL' => [['Saint Barthélemy', 'BL', 'BLM'], ['St. Barthelemy', 'XB', 'XSB']],
        'BN' => [['Brunei Darussalam', 'BN', 'BRN']],
        'BQ' => [['Bonaire, Sint Eustatius and Saba', 'BQ', 'BES']],
        'CD' => [['Congo, Democratic Republic of the', 'CD', 'COD'], ['The Democratic Republic of Congo', 'DC', 'DRC']],
        'CG' => [['Congo', 'CG', 'COG']],
        'CI' => [['Côte d\'Ivoire', 'CI', 'CIV'], ['Cote D\'Ivoire', 'CI', 'CIV']],
        'CV' => [['Cabo Verde', 'CV', 'CPV']],
        'CZ' => [['Czech Republic', 'CZ', 'CZE']],
        'FK' => [['Falkland Islands (Malvinas)', 'FK', 'FLK']],
        'FM' => [['Micronesia, Federated States of', 'FM', 'FSM']],
        'GS' => [['South Georgia and the South Sandwich Islands', 'GS', 'SGS']],
        'GW' => [['Guinea-bissau', 'GW', 'GNB']],
        'HK' => [['Hong Kong', 'HK', 'HKG']],
        'HM' => [['Heard Island and McDonald Islands', 'HM', 'HMD'], ['Heard and Mc Donald Islands', 'HM', 'HMD']],
        'IR' => [['Iran (Islamic Republic of)', 'IR', 'IRN']],
        'KN' => [['Saint Kitts and Nevis', 'KN', 'KNA']],
        'KP' => [['Korea, Democratic People\'s Republic of', 'KP', 'PRK']],
        'KR' => [['Korea, Republic of', 'KR', 'KOR']],
        'LA' => [['Lao People\'s Democratic Republic', 'LA', 'LAO']],
        'LC' => [['Saint Lucia', 'LC', 'LCA']],
        'MD' => [['Moldova, Republic of', 'MD', 'MDA']],
        'MF' => [['Saint Martin (French part)', 'MF', 'MAF'], ['Sint Maarten (French Antilles)', 'MF', 'MAF']],
        'MK' => [['Macedonia, The Former Yugoslav Republic of', 'MK', 'MKD']],
        'MM' => [['Myanmar', 'MM', 'MMR']],
        'MO' => [['Macao', 'MO', 'MAC'], ['Macau', 'MO', 'MAC']],
        'PM' => [['Saint Pierre and Miquelon', 'PM', 'SPM'], ['St. Pierre and Miquelon', 'PM', 'SPM']],
        'PN' => [['Pitcairn', 'PN', 'PCN']],
        'PS' => [['Palestine, State of', 'PS', 'PSE'], ['Palestinian Territory, occupied', 'PS', 'PSE']],
        'RE' => [['Reunion', 'RE', 'REU']],
        'RO' => [['Romania', 'RO', 'ROM']],
        'RU' => [['Russian Federation', 'RU', 'RUS']],
        'SH' => [['Saint Helena, Ascension and Tristan da Cunha', 'SH', 'SHN'], ['St. Helena', 'SH', 'SHN']],
        'SJ' => [['Svalbard and Jan Mayen', 'SJ', 'SJM'], ['Svalbard and Jan Mayen Islands', 'SJ', 'SJM']],
        'ST' => [['Sao Tome and Principe', 'ST', 'STP']],
        'SX' => [['Sint Maarten (Dutch part)', 'SX', 'SXM'], ['Sint Maarten (Netherlands Antilles)', 'SX', 'SXM']],
        'SY' => [['Syrian Arab Republic', 'SY', 'SYR']],
        'SZ' => [['Swaziland', 'SZ', 'SWZ']],
        'TC' => [['Turks and Caicos Islands', 'TC', 'TCA']],
        'TF' => [['French Southern Territories', 'TF', 'ATF']],
        'TL' => [['East Timor', 'TP', 'TMP']],
        'TR' => [['Turkey', 'TR', 'TUR']],
        'TT' => [['Trinidad and Tobago', 'TT', 'TTO']],
        'TZ' => [['Tanzania, United Republic of', 'TZ', 'TZA']],
        'UM' => [['United States Minor Outlying Islands', 'UM', 'UMI']],
        'VA' => [['Holy See', 'VA', 'VAT'], ['Vatican City State (Holy See)', 'VA', 'VAT']],
        'VC' => [['Saint Vincent and the Grenadines', 'VC', 'VCT']],
        'VG' => [['Virgin Islands (British)', 'VG', 'VGB']],
        'VI' => [['Virgin Islands (U.S.)', 'VI', 'VIR']],
        'VN' => [['Viet Nam', 'VN', 'VNM']],
        'WF' => [['Wallis and Futuna', 'WF', 'WLF'], ['Wallis and Futuna Islands', 'WF', 'WLF']],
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
