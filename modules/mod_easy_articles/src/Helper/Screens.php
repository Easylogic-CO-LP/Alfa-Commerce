<?php

/**
 * @package    Easy Articles
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Easy\Module\EasyArticles\Site\Helper;

use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The screens a module's card settings may be set again for, besides "All screens": the list of its Advanced tab.
 *
 * A row is a name and the widths it covers: a smaller screen ("Up to") its width and every narrower one, a larger
 * screen ("From") its width and every wider one. "All screens" keeps the widths between the two.
 *
 * A row also holds a key, which nobody sees or types: what was set for the screen is stored under it. The name, the
 * width and the place in the list can all change and the key stays, so the settings stay with their screen; a removed
 * row takes its key with it, and a new row gets one no other ever had.
 *
 * @since  3.0.0
 */
final class Screens
{
    /**
     * @var array<int, array{key: string, name: string, side: string, width: int}> The screens of a module that holds no list. The names are language keys.
     * @since  3.0.0
     */
    public const DEFAULTS = [
        ['key' => 'tablet', 'name' => 'MOD_EASY_ARTICLES_LOOK_DEVICE_TABLET', 'side' => 'smaller', 'width' => 1023],
        ['key' => 'mobile', 'name' => 'MOD_EASY_ARTICLES_LOOK_DEVICE_MOBILE', 'side' => 'smaller', 'width' => 767],
    ];

    /**
     * @var array{key: string, side: string, width: int, parent: string, from: int, to: int} "All screens", of a module with no other.
     * @since  3.0.0
     */
    public const ALL = ['key' => '', 'side' => '', 'width' => 0, 'parent' => '', 'from' => 0, 'to' => 0];

    /**
     * @var int The rows a list may have (the field's max).
     * @since  3.0.0
     */
    public const MAX = 6;

    /**
     * @var int[] The narrowest and the widest width a screen may have, in pixels.
     * @since  3.0.0
     */
    public const WIDTHS = [240, 3840];

    /**
     * @var int The longest name kept, in characters.
     * @since  3.0.0
     */
    private const NAME_LENGTH = 40;

    /**
     * The module's screens, each after the one it follows, so a value is carried along in one pass: "All screens"
     * first, then the smaller ones from the widest down, then the larger ones from the narrowest up. A row that
     * cannot be used is left out.
     *
     * `parent` is the key of the screen it follows, '' for "All screens"; `from` and `to` are the widths it has to
     * itself, 0 where it has no limit.
     *
     * @param Registry $params Module parameters.
     *
     * @return list<array{key: string, side: string, width: int, parent: string, from: int, to: int}>
     *
     * @since  3.0.0
     */
    public static function of(Registry $params): array
    {
        [$smaller, $larger] = self::read(self::rows($params));
        $screens = [array_replace(self::ALL, [
            'from' => $smaller === [] ? 0 : $smaller[0]['width'] + 1,
            'to' => $larger === [] ? 0 : $larger[0]['width'] - 1,
        ])];

        foreach ($smaller as $index => $row) {
            $screens[] = [
                'key' => $row['key'],
                'side' => 'smaller',
                'width' => $row['width'],
                'parent' => $smaller[$index - 1]['key'] ?? '',
                'from' => isset($smaller[$index + 1]) ? $smaller[$index + 1]['width'] + 1 : 0,
                'to' => $row['width'],
            ];
        }

        foreach ($larger as $index => $row) {
            $screens[] = [
                'key' => $row['key'],
                'side' => 'larger',
                'width' => $row['width'],
                'parent' => $larger[$index - 1]['key'] ?? '',
                'from' => $row['width'],
                'to' => isset($larger[$index + 1]) ? $larger[$index + 1]['width'] - 1 : 0,
            ];
        }

        return $screens;
    }

    /**
     * Why a list cannot be saved, a sentence for each row that cannot be used, naming it by its place in the list.
     *
     * @param array $rows The rows.
     *
     * @return string[] Plain text; [] for a list that can be saved.
     *
     * @since  3.0.0
     */
    public static function refusals(array $rows): array
    {
        return array_map(static fn (array $refusal): string => Text::sprintf(...$refusal), self::read($rows)[2]);
    }

    /**
     * The rows as they are stored: no more than the list may have, a name within its length, and a key of its own for
     * every row that came without one.
     *
     * @param array $rows The filtered rows of the form.
     *
     * @since  3.0.0
     */
    public static function stored(array $rows): array
    {
        $rows = \array_slice($rows, 0, self::MAX, true);
        $taken = [];

        foreach ($rows as $index => $row) {
            $key = (string) ($row['key'] ?? '');

            if (!self::isKey($key) || isset($taken[$key])) {
                $key = 'screen-' . bin2hex(random_bytes(4));
            }

            $taken[$key] = true;
            $rows[$index] = array_replace((array) $row, ['key' => $key, 'name' => mb_substr(trim((string) ($row['name'] ?? '')), 0, self::NAME_LENGTH)]);
        }

        return $rows;
    }

    /**
     * Rules for a screen and for those that follow it: a smaller one's width and narrower, a larger one's and wider.
     *
     * @param array $screen A screen of the list (of()).
     * @param string $css The rules.
     *
     * @since  3.0.0
     */
    public static function onwards(array $screen, string $css): string
    {
        if ($css === '' || $screen['side'] === '') {
            return $css;
        }

        return '@media (' . ($screen['side'] === 'smaller' ? 'max' : 'min') . '-width:' . $screen['width'] . 'px){' . $css . '}';
    }

    /**
     * Rules for a screen alone: the widths no other screen covers.
     *
     * @param array $screen A screen of the list (of()).
     * @param string $css The rules.
     *
     * @since  3.0.0
     */
    public static function alone(array $screen, string $css): string
    {
        $query = array_merge(
            $screen['to'] > 0 ? ['(max-width:' . $screen['to'] . 'px)'] : [],
            $screen['from'] > 0 ? ['(min-width:' . $screen['from'] . 'px)'] : [],
        );

        return $css === '' || $query === [] ? $css : '@media ' . implode(' and ', $query) . '{' . $css . '}';
    }

    /**
     * The rows a module holds: the defaults when it was never saved with the list, none when the list was emptied.
     *
     * @param Registry $params Module parameters.
     *
     * @since  3.0.0
     */
    private static function rows(Registry $params): array
    {
        return $params->exists('screens') ? (array) $params->get('screens', []) : self::DEFAULTS;
    }

    /**
     * The rows that can be used, one screen per width on each side, and what is wrong with the others.
     *
     * A larger screen starts where "All screens" still has a width of its own below it.
     *
     * @param array $rows The rows.
     *
     * @return array{0: list<array{key: string, width: int}>, 1: list<array{key: string, width: int}>, 2: list<array<int, string|int>>} The smaller screens from the widest down, the larger ones from the narrowest up, and a language key with its values for each row left out.
     *
     * @since  3.0.0
     */
    private static function read(array $rows): array
    {
        [$min, $max] = self::WIDTHS;
        $sides = ['smaller' => [], 'larger' => []];
        $taken = [];
        $refusals = [];

        foreach (array_values(\array_slice($rows, 0, self::MAX)) as $index => $row) {
            $row = (array) $row;
            $place = $index + 1;
            $key = (string) ($row['key'] ?? '');
            $width = (int) ($row['width'] ?? 0);
            $side = ($row['side'] ?? '') === 'larger' ? 'larger' : 'smaller';

            if (trim((string) ($row['name'] ?? '')) === '') {
                $refusals[] = ['MOD_EASY_ARTICLES_SCREENS_ERR_NAME', $place];
            } elseif ($width < $min || $width > $max) {
                $refusals[] = ['MOD_EASY_ARTICLES_SCREENS_ERR_WIDTH', $place, $min, $max];
            } elseif (isset($sides[$side][$width])) {
                $refusals[] = ['MOD_EASY_ARTICLES_SCREENS_ERR_SAME', $place];
            } elseif (self::isKey($key) && !isset($taken[$key])) {
                $taken[$key] = true;
                $sides[$side][$width] = ['key' => $key, 'width' => $width, 'place' => $place];
            }
        }

        krsort($sides['smaller']);
        ksort($sides['larger']);
        $widest = array_key_first($sides['smaller']);

        foreach ($sides['larger'] as $width => $row) {
            if ($widest !== null && $width < $widest + 2) {
                $refusals[] = ['MOD_EASY_ARTICLES_SCREENS_ERR_FROM', $row['place'], $widest, $widest + 2];
                unset($sides['larger'][$width]);
            }
        }

        return [array_values($sides['smaller']), array_values($sides['larger']), $refusals];
    }

    /**
     * Whether a row's key can name its screen in the stored settings, a rule and an attribute. `desktop` names "All
     * screens" in a slider's attributes.
     *
     * @param string $key The key.
     *
     * @since  3.0.0
     */
    private static function isKey(string $key): bool
    {
        return $key !== 'desktop' && preg_match('/^[a-z][a-z0-9-]{0,39}$/', $key) === 1;
    }
}
