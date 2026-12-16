<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaCatalog\Site\Field;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Module\AlfaCatalog\Site\Helper\CardLook;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The card settings of one level (the module, or a tab) as one editor: the
 * settings in groups, and a device switch that sets any of them again for one
 * screen. The form submits a single value, the level as CardLook reads it
 * (`{"base": {...}, "bp": {"<screen>": {...}}}`), holding only what is set.
 *
 *     <field name="card" type="cardlook" level="module"/>
 *     <field name="card" type="cardlook" level="tab"/>
 *
 * The markup is the layout's (`layouts/field/cardlook.php`); look-editor.js keeps
 * the controls and the stored value in step.
 *
 * @since  1.0.0
 */
class CardlookField extends FormField
{
    /**
     * @var string
     * @since  1.0.0
     */
    protected $type = 'Cardlook';

    /**
     * @var array<string, string> Each setting's name in the language keys, after MOD_ALFA_CATALOG_CARD_.
     * @since  1.0.0
     */
    private const NAMES = [
        'display' => 'DISPLAY',
        'columns' => 'COLUMNS',
        'gap' => 'GAP',
        'perView' => 'PER_VIEW',
        'spacing' => 'SPACING',
        'autoplay' => 'AUTOPLAY',
        'loop' => 'LOOP',
        'arrows' => 'ARROWS',
        'dots' => 'DOTS',
        'style' => 'STYLE',
        'textPosition' => 'TEXT_POSITION',
        'overlayBackground' => 'OVERLAY_BACKGROUND',
        'imagePosition' => 'IMAGE_POSITION',
        'imageWidth' => 'IMAGE_WIDTH',
        'padding' => 'PADDING',
        'imageHeight' => 'IMAGE_HEIGHT',
        'fit' => 'IMAGE_FIT',
        'ratio' => 'IMAGE_RATIO',
        'focus' => 'IMAGE_FOCUS',
        'imageRadius' => 'IMAGE_RADIUS',
        'titleLines' => 'TITLE_LINES',
        'titleWeight' => 'TITLE_WEIGHT',
        'titleSize' => 'TITLE_SIZE',
        'border' => 'BORDER',
        'radius' => 'RADIUS',
        'shadow' => 'SHADOW',
        'shadowHover' => 'SHADOW_HOVER',
    ];

    /**
     * What an empty setting falls back to, shown in its box on the module's own
     * level: the stylesheet's value, or the language key of a word for it.
     *
     * @var array<string, string>
     * @since  1.0.0
     */
    private const FALLBACKS = [
        'columns' => '4',
        'gap' => '16',
        'perView' => '3',
        'spacing' => '16',
        'autoplay' => 'MOD_ALFA_CATALOG_CARD_HINT_OFF',
        'titleSize' => 'MOD_ALFA_CATALOG_CARD_HINT_INHERITED',
        'overlayBackground' => 'linear-gradient(to top, rgb(0 0 0 / 0.85), rgb(0 0 0 / 0.55) 60%, transparent)',
        'imageWidth' => '40',
        'padding' => '10',
        'imageHeight' => 'MOD_ALFA_CATALOG_CARD_HINT_NO_LIMIT',
        'imageRadius' => '0',
        'titleLines' => 'MOD_ALFA_CATALOG_CARD_HINT_NO_LIMIT',
        'border' => '1',
        'radius' => '0',
        'shadow' => 'none',
        'shadowHover' => 'none',
    ];

    /**
     * @var array<string, string[]> The custom properties behind a setting.
     * @since  1.0.0
     */
    private const VARIABLES = [
        'overlayBackground' => ['--mod-alfa-catalog-overlay-bottom', '--mod-alfa-catalog-overlay-middle', '--mod-alfa-catalog-overlay-top'],
        'padding' => ['--mod-alfa-catalog-card-padding'],
        'imageRadius' => ['--mod-alfa-catalog-card-image-radius'],
        'border' => ['--mod-alfa-catalog-card-border'],
        'radius' => ['--mod-alfa-catalog-card-radius'],
        'shadow' => ['--mod-alfa-catalog-card-shadow'],
        'shadowHover' => ['--mod-alfa-catalog-card-shadow-hover'],
    ];

    /**
     * Render the editor of this level.
     *
     * @return string
     *
     * @since  1.0.0
     */
    protected function getInput()
    {
        $level = (string) ($this->element['level'] ?? '') === 'tab' ? 'tab' : 'module';
        $asked = array_filter(array_map('trim', explode(',', (string) ($this->element['groups'] ?? ''))));
        $groups = $asked === [] ? array_keys(CardLook::GROUPS) : array_values(array_intersect(array_keys(CardLook::GROUPS), $asked));

        return self::editor(
            id:     (string) $this->id,
            name:   (string) $this->name,
            value:  $this->value,
            level:  $level,
            groups: $groups,
        );
    }

    /**
     * The editor's markup for one level, with its assets.
     *
     * @param string $id The id of the input holding the value.
     * @param string $name The name it is submitted under.
     * @param mixed $value The level as stored.
     * @param string $level module | tab: what an empty setting follows, and how much the editor explains.
     * @param string[] $groups The groups of settings to show (CardLook::GROUPS).
     *
     *
     * @since  1.0.0
     */
    public static function editor(string $id, string $name, mixed $value, string $level, array $groups): string
    {
        $app = WebApp::of(Factory::getApplication());

        $wa = $app->getDocument()->getWebAssetManager();

        // The module manager does not load this module's registry.
        $wa->getRegistry()->addExtensionRegistryFile('mod_alfa_catalog');
        $wa->useStyle('mod_alfa_catalog.look-editor')
            ->useScript('mod_alfa_catalog.look-editor');

        $stored = CardLook::fromValue($value);
        $keys = array_merge(...array_values(array_intersect_key(CardLook::GROUPS, array_flip($groups))));
        // A switch is a choice between '1' and '0' in the editor.
        $forEditor = static fn (array $settings): array => array_map(static fn ($setting) => \is_bool($setting) ? ($setting ? '1' : '0') : $setting, array_intersect_key($settings, array_flip($keys)));
        $inherit = Text::_('MOD_ALFA_CATALOG_LOOK_INHERIT_' . strtoupper($level));

        return (new FileLayout('field.cardlook', JPATH_ROOT . '/modules/mod_alfa_catalog/layouts'))->render([
            'id' => $id,
            'name' => $name,
            'level' => $level,
            'groups' => $groups,
            'controls' => self::controls($level),
            'inherit' => $inherit,
            'value' => json_encode(['base' => (object) $forEditor($stored['base']), 'bp' => (object) array_filter(array_map($forEditor, $stored['bp']))]),
            'config' => [
                'level' => $level,
                'defaults' => array_map(static fn ($default): string => \is_bool($default) ? ($default ? '1' : '0') : ($default === null ? '' : (string) $default), CardLook::DEFAULTS),
                'numbers' => CardLook::NUMBERS,
                'sides' => CardLook::SIDES,
                'texts' => CardLook::TEXTS,
                'baseOnly' => CardLook::BASE_ONLY,
                'perDevice' => CardLook::PER_DEVICE,
                'groups' => CardLook::GROUPS,
                'when' => CardLook::WHEN,
                'labels' => [
                    'inherit' => $inherit,
                    'wider' => Text::_('MOD_ALFA_CATALOG_LOOK_INHERIT_WIDER'),
                    'narrower' => Text::_('MOD_ALFA_CATALOG_LOOK_INHERIT_NARROWER'),
                    'everyScreen' => Text::_('MOD_ALFA_CATALOG_LOOK_NOTE_EVERY_SCREEN'),
                    'upTo' => Text::_('MOD_ALFA_CATALOG_LOOK_NOTE_UP_TO'),
                    'from' => Text::_('MOD_ALFA_CATALOG_LOOK_NOTE_FROM'),
                    'fixed' => Text::_('MOD_ALFA_CATALOG_LOOK_FIXED'),
                ],
            ],
        ]);
    }

    /**
     * Every setting as the layout draws it: its label and description, its kind of
     * control with what that needs, what an empty box falls back to and the custom
     * properties behind it.
     *
     * @param string $level module | tab.
     *
     * @return array<string, array{label: string, description: string, type: string, options?: array<string, string>, min?: int, max?: int, edges?: string, units?: string[], fallback: string, variables: string[]}> type: choice | switch | number | sides | size | text
     *
     * @since  1.0.0
     */
    private static function controls(string $level): array
    {
        $controls = [];

        foreach (self::NAMES as $key => $name) {
            $prefix = 'MOD_ALFA_CATALOG_CARD_' . $name;
            $fallback = self::FALLBACKS[$key] ?? '';
            $control = [
                'label' => Text::_($prefix . '_LBL'),
                'description' => Text::_($prefix . '_DESC'),
                'type' => 'choice',
                // Only the module's own level falls back to the stylesheet; the others follow the level above.
                'fallback' => $level !== 'module' ? '' : (str_starts_with($fallback, 'MOD_') ? Text::_($fallback) : $fallback),
                'variables' => $level === 'module' ? (self::VARIABLES[$key] ?? []) : [],
            ];

            if (\in_array($key, CardLook::SIZES, true)) {
                $control['type'] = 'size';
                $control['units'] = CardLook::UNITS;
            } elseif (isset(CardLook::TEXTS[$key])) {
                $control['type'] = 'text';
                $control['max'] = CardLook::TEXTS[$key];
            } elseif (isset(CardLook::SIDES[$key])) {
                $control['type'] = 'sides';
                [$control['min'], $control['max']] = CardLook::SIDES[$key];
                $control['edges'] = \in_array($key, ['radius', 'imageRadius'], true) ? 'corners' : 'sides';
            } elseif (isset(CardLook::NUMBERS[$key])) {
                $control['type'] = 'number';
                [$control['min'], $control['max']] = CardLook::NUMBERS[$key];
            } elseif (\in_array($key, CardLook::SWITCHES, true)) {
                // The arrows and the dots are shown or hidden; a loop is on or off.
                $control['type'] = 'switch';
                $control['options'] = $key === 'loop' ? ['1' => Text::_('JYES'), '0' => Text::_('JNO')] : ['1' => Text::_('JSHOW'), '0' => Text::_('JHIDE')];
            } else {
                $control['options'] = [];

                foreach (CardLook::CHOICES[$key] as $value) {
                    $control['options'][$value] = Text::_($prefix . '_' . strtoupper(str_replace('-', '_', $value)));
                }
            }

            $controls[$key] = $control;
        }

        return $controls;
    }
}
