<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Variables panel beside a page section's editor (SectionvariablesField), as the variables of an order status's
 * e-mails: a click puts a variable where the editor's cursor is, and each product fills it with its own. In order:
 *   Start from      on a new section: Shipping methods ({ashipping}), Payment methods ({apayment}), The values of a
 *                   field (the fields below), Weight and dimensions ({aproduct weight}, {aproduct dimensions})
 *   Fields          those that apply to the section's categories (the layout pagesection.variables_fields), drawn
 *                   again when the categories change
 *   Product details weight, dimensions, SKU and the other details that are not fields
 *   Payment methods all of them ({apayment}, the buy box's block), their names, then each method
 *   Shipping methods the same
 *   Products and categories the editor's Alfa Commerce window, opened on its Products or its Categories tab
 * The search above them hides the variables whose name and token do not hold what is typed.
 * Overridable as html/layouts/com_alfa/pagesection/variables.php.
 *
 * @var array{id: string, editor: string, isNew: bool, fields: array, payments: list<array{id: int, name: string, show_on_product: bool}>, shipments: list<array{id: int, name: string, show_on_product: bool}>, pickers: list<array{text: string, icon: string, src: string, action: string}>, refresh: string} $displayData
 *      id         The panel's id.
 *      editor     The id of the section's editor, without its language (jform_body): the panel puts into the one of
 *                 these the operator last wrote in, else the one shown.
 *      isNew      Whether the section is new (the starts are offered).
 *      fields     The data of the layout pagesection.variables_fields.
 *      payments   The published payment methods.
 *      shipments  The published shipping methods.
 *      pickers    The tabs of the editor's Alfa Commerce window the operator may open, each with the button's action.
 *      refresh    The address the form asks for the fields and the reach again when the categories change.
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$options = ['component' => 'com_alfa', 'client' => 1];
$id = $displayData['id'];
$variable = static fn (array $data): string => LayoutHelper::render('pagesection.variable', $data, null, $options);
$insert = static fn (string $token): string => $esc((string) json_encode(['content' => $token], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$methods = [
    'apayment' => ['COM_ALFA_PAGESECTION_VARIABLES_PAYMENT', $displayData['payments']],
    'ashipping' => ['COM_ALFA_PAGESECTION_VARIABLES_SHIPPING', $displayData['shipments']],
];
?>
<div class="alfa-section-variables card" id="<?php echo $esc($id); ?>"
     data-section-variables data-editor="<?php echo $esc($displayData['editor']); ?>"
     data-refresh="<?php echo $esc($displayData['refresh']); ?>" data-token="<?php echo $esc(Session::getFormToken()); ?>">
    <div class="card-body">
        <h3 class="h6 mb-1"><?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_VARIABLES'); ?></h3>
        <p class="small text-muted"><?php echo Text::_('COM_ALFA_PAGESECTION_VARIABLES_HELP'); ?></p>

        <?php if ($displayData['isNew']) : ?>
            <div class="alfa-section-start mb-3">
                <h4 class="h6 mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_START'); ?></h4>
                <p class="small text-muted mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_START_HELP'); ?></p>
                <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-joomla-editor-button-action="insert" data-joomla-editor-button-options="<?php echo $insert('<p>{ashipping}</p>'); ?>"><?php echo Text::_('COM_ALFA_PAGESECTION_START_SHIPPING'); ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-joomla-editor-button-action="insert" data-joomla-editor-button-options="<?php echo $insert('<p>{apayment}</p>'); ?>"><?php echo Text::_('COM_ALFA_PAGESECTION_START_PAYMENT'); ?></button>
                <label class="btn btn-sm btn-outline-secondary mb-0" for="<?php echo $esc($id . '_search'); ?>"><?php echo Text::_('COM_ALFA_PAGESECTION_START_FIELD'); ?></label>
                <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-joomla-editor-button-action="insert" data-joomla-editor-button-options="<?php echo $insert('<p>{aproduct weight}</p><p>{aproduct dimensions}</p>'); ?>"><?php echo Text::_('COM_ALFA_PAGESECTION_START_WEIGHT'); ?></button>
            </div>
        <?php endif; ?>

        <input type="search" class="form-control form-control-sm mb-2" id="<?php echo $esc($id . '_search'); ?>" data-variables-search
               placeholder="<?php echo $esc(Text::_('COM_ALFA_PAGESECTION_VARIABLES_SEARCH')); ?>"
               aria-label="<?php echo $esc(Text::_('COM_ALFA_PAGESECTION_VARIABLES_SEARCH')); ?>">

        <div class="alfa-section-variables-groups">
            <section class="mb-3">
                <h4 class="h6 mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_VARIABLES_FIELDS'); ?></h4>
                <div data-section-fields>
                    <?php echo LayoutHelper::render('pagesection.variables_fields', $displayData['fields'], null, $options); ?>
                </div>
            </section>

            <section class="mb-3">
                <h4 class="h6 mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_VARIABLES_PRODUCT'); ?></h4>
                <?php foreach (SectionVariables::DETAILS as $detail => $label) : ?>
                    <?php echo $variable([
                        'label' => Text::_($label),
                        'token' => '{aproduct ' . $detail . '}',
                        'forms' => [
                            ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_VALUE'), 'token' => '{aproduct ' . $detail . ' show=value}'],
                            ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_LABEL'), 'token' => '{aproduct ' . $detail . ' show=label}'],
                        ],
                    ]); ?>
                <?php endforeach; ?>
            </section>

            <?php foreach ($methods as $name => [$heading, $list]) : ?>
                <section class="mb-3">
                    <h4 class="h6 mb-1"><?php echo Text::_($heading); ?></h4>
                    <?php echo $variable([
                        'label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_ALL_METHODS'),
                        'token' => '{' . $name . '}',
                        'forms' => [
                            ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_NAMES'), 'token' => '{' . $name . ' show=label}'],
                        ],
                    ]); ?>
                    <?php foreach ($list as $method) : ?>
                        <?php echo $variable([
                            'label' => $method['name'],
                            'token' => '{' . $name . ' ' . $method['id'] . '}',
                            'forms' => [
                                ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_LABEL'), 'token' => '{' . $name . ' ' . $method['id'] . ' show=label}'],
                                ['label' => Text::_('COM_ALFA_PAGESECTION_VARIABLES_SHOW_CONTENT'), 'token' => '{' . $name . ' ' . $method['id'] . ' show=content}'],
                            ],
                        ]); ?>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>

            <?php if ($displayData['pickers'] !== []) : ?>
                <section>
                    <h4 class="h6 mb-1"><?php echo Text::_('COM_ALFA_PAGESECTION_VARIABLES_CARDS'); ?></h4>
                    <?php foreach ($displayData['pickers'] as $picker) : ?>
                        <button type="button" class="btn btn-sm btn-outline-primary"
                                data-joomla-editor-button-action="<?php echo $esc($picker['action']); ?>"
                                data-joomla-editor-button-options="<?php echo $esc((string) json_encode(['src' => $picker['src'], 'popupType' => 'iframe', 'textHeader' => $picker['text'], 'iconHeader' => 'icon-' . $picker['icon']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?>">
                            <span class="icon-<?php echo $esc($picker['icon']); ?>" aria-hidden="true"></span>
                            <?php echo $esc($picker['text']); ?>
                        </button>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
