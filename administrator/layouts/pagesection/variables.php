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
 * The search above them hides the variables whose name and token do not hold what is typed.
 * The same panel beside the editor of each row of a product's Sections tab (scope product), in Joomla's details markup,
 * closed until opened, the part that folds one box of its own class: the variables go into that row's editor, the
 * fields are those of the product's categories.
 * Overridable as html/layouts/com_alfa/pagesection/variables.php.
 *
 * @var array{id: string, scope: string, editor: string, editorField: string, isNew: bool, collapsed: bool, help: string, fields: array, payments: list<array{id: int, name: string, show_on_product: bool}>, shipments: list<array{id: int, name: string, show_on_product: bool}>, refresh: string} $displayData
 *      id          The panel's id, '' for the panel of a product's row, which a new row copies.
 *      scope       section (a page section's screen) or product (a row of a product's Sections tab).
 *      editor      The id of the section's editor, without its language (jform_body): the panel puts into the one of
 *                  these whose language tab is open. '' in a product's row, where the editor is the row's.
 *      editorField The name of the editor's field, body.
 *      isNew       Whether the section is new (the starts are offered).
 *      collapsed   Whether the panel is drawn closed, in details.
 *      help        The language key of the panel's intro.
 *      fields      The data of the layout pagesection.variables_fields.
 *      payments    The published payment methods.
 *      shipments   The published shipping methods.
 *      refresh     The address the form asks for the fields (and on a section's screen the reach) again when the
 *                  categories change.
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
<?php // Drawn closed: the panel in the part that folds, one box whose spacing under the summary is padding, so the
      // fold opens and closes without a jump. ?>
<?php if ($displayData['collapsed']) : ?>
<details class="alfa-section-variables-details">
    <summary><?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_VARIABLES'); ?></summary>
    <div class="alfa-section-variables-fold">
<?php endif; ?>
<div class="alfa-section-variables card"<?php echo $id !== '' ? ' id="' . $esc($id) . '"' : ''; ?>
     data-section-variables="<?php echo $esc($displayData['scope']); ?>" data-editor="<?php echo $esc($displayData['editor']); ?>"
     data-editor-field="<?php echo $esc($displayData['editorField']); ?>"
     data-refresh="<?php echo $esc($displayData['refresh']); ?>" data-token="<?php echo $esc(Session::getFormToken()); ?>">
    <div class="card-body">
        <?php if (!$displayData['collapsed']) : ?>
            <h3 class="h6 mb-1"><?php echo Text::_('COM_ALFA_FORM_LBL_PAGESECTION_VARIABLES'); ?></h3>
        <?php endif; ?>
        <p class="small text-muted"><?php echo Text::_($displayData['help']); ?></p>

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

        <input type="search" class="form-control form-control-sm mb-2"<?php echo $displayData['isNew'] ? ' id="' . $esc($id . '_search') . '"' : ''; ?> data-variables-search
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
        </div>
    </div>
</div>
<?php if ($displayData['collapsed']) : ?>
    </div>
</details>
<?php endif; ?>
