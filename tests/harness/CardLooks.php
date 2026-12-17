<?php

/**
 * TEST ONLY: what shows on a module's card, measured in headless Chrome.
 *
 * A module's card has three sets of rules: the module's stylesheet, the rules its card settings write for the card's
 * place (data-look), and the merchant's Custom CSS. Each must show over the one before it. Which one wins is the
 * browser's to say, so it is measured:
 *
 *   differences()  every card beside a twin with the same settings written on its own elements, which nothing in a
 *                  stylesheet outweighs: what the two show differently, property by property. None means that every
 *                  card setting shows over the stylesheet.
 *   outweighed()   rules of the Custom CSS for the card and its parts, in the form the setting's help shows: those that
 *                  do not show. None means that the Custom CSS wins over the card settings and the stylesheet.
 *
 * Both at a wide screen and at a phone's width. A suite calls them where HeadlessChrome::binary() names a Chrome.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/HeadlessChrome.php';

final readonly class CardLooks
{
    /** The widths measured, in pixels, the wide one first: a phone's rules lie over the wide screen's. */
    public const WIDTHS = [1400, 500];

    /** What outweighed() asks of the card and of each part. */
    private const WANTED = [
        'font-size' => '33px', 'color' => 'rgb(4, 5, 6)', 'background-color' => 'rgb(1, 2, 3)', 'padding-top' => '7px',
        'display' => 'table', 'opacity' => '0.5', 'align-self' => 'baseline', 'max-height' => '777px',
    ];

    /**
     * @param string $css The module's stylesheet, then the rules of its card settings.
     * @param string $root The module's class, as its root element and a rule of the Custom CSS name it, without the id.
     * @param string $card The card's selector.
     * @param \Closure $draw The card of a place: a string (the place's name) in, its HTML out.
     */
    public function __construct(private string $css, private string $root, private string $card, private \Closure $draw)
    {
    }

    /**
     * What a card under the module's rules shows differently from its twin, the first few.
     *
     * @param array<string, array<int, array<string, array<string, string>>>> $declared Place => width => what the card
     *        settings declare there, by selector (CardLook::declarations()).
     *
     * @return string[] Width, place, element, property, what shows and what the settings say.
     */
    public function differences(array $declared): array
    {
        $cards = [];

        foreach (array_keys($declared) as $place) {
            $cards[] = ($this->draw)($place) . ($this->draw)('twin');
        }

        return $this->each(page: $this->page($cards, ''), script: fn (int $width): string => '((looks, card) => {'
            . ' const told = [], tracks = [...document.querySelectorAll(".track")];'
            . ' const of = (track, selector) => selector === "@track" ? [track] : [...track.querySelectorAll(card + selector)];'
            . ' Object.entries(looks).forEach(([place, look], index) => { const ruled = tracks[index * 2], twin = tracks[index * 2 + 1];'
            . ' for (const [selector, rules] of Object.entries(look)) { for (const element of of(twin, selector)) { for (const [property, value] of Object.entries(rules)) { element.style.setProperty(property, value); } } }'
            . ' const there = [twin, ...twin.querySelectorAll("*")];'
            . ' [ruled, ...ruled.querySelectorAll("*")].forEach((element, at) => { const one = getComputedStyle(element), other = getComputedStyle(there[at]);'
            . ' for (const property of one) { if (!property.startsWith("--") && one.getPropertyValue(property) !== other.getPropertyValue(property)) { told.push([' . $width . ', place, element.className || element.tagName, property, one.getPropertyValue(property), other.getPropertyValue(property)].join(" ")); } } }); });'
            . ' return told.slice(0, 5); })(' . json_encode(array_map(static fn (array $widths): array => $widths[$width], $declared)) . ', ' . json_encode($this->card) . ')');
    }

    /**
     * The rules of the Custom CSS that do not show.
     *
     * @param string[] $places The places to measure.
     * @param string[] $parts The parts' selectors.
     *
     * @return string[] Width, part, property.
     */
    public function outweighed(array $places, array $parts): array
    {
        $rule = implode(';', array_map(static fn (string $property, string $value): string => $property . ':' . $value, array_keys(self::WANTED), self::WANTED));
        $parts = [$this->card, ...$parts];
        $custom = implode('', array_map(fn (string $part): string => '.' . $this->root . '-7 ' . $part . '{' . $rule . '}', $parts));

        return $this->each(page: $this->page(array_map($this->draw, $places), $custom), script: static fn (int $width): string => '(() => { const lost = new Set();'
            . ' for (const part of ' . json_encode($parts) . ') { const elements = document.querySelectorAll(part); if (elements.length === 0) { lost.add(part + " is not drawn"); }'
            . ' for (const element of elements) { const style = getComputedStyle(element);'
            . ' for (const [property, value] of Object.entries(' . json_encode(self::WANTED) . ')) { if (style.getPropertyValue(property) !== value) { lost.add([' . $width . ', part, property].join(" ")); } } } }'
            . ' return [...lost]; })()');
    }

    /**
     * The module's page: its cards, each in a slider's track, under its rules, then the Custom CSS.
     *
     * @param string[] $cards The cards' HTML.
     * @param string $custom The Custom CSS.
     */
    private function page(array $cards, string $custom): string
    {
        return '<!doctype html><meta charset="utf-8"><style>' . $this->css . '</style><style>' . $this->card . ' { transition: none !important; }' . $custom . '</style>'
            . '<div class="' . $this->root . ' ' . $this->root . '-7">' . implode('', $cards) . '</div>';
    }

    /**
     * What a script answers at each width, joined.
     *
     * @param string $page The page.
     * @param \Closure $script The script for a width.
     *
     * @return string[]
     */
    private function each(string $page, \Closure $script): array
    {
        return (array) HeadlessChrome::session($page, static function (HeadlessChromeTab $tab) use ($script): array {
            $told = [];

            foreach (self::WIDTHS as $width) {
                $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
                $tab->wait(100);
                $told = [...$told, ...(array) $tab->evaluate($script($width))];
            }

            return $told;
        });
    }
}
