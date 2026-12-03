<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The settings of the categories or the manufacturers ticked on the Categories or the Manufacturers tab of the Alfa
 * Commerce editor window, in its bar (editorwindow.bar), the same on both tabs and on their Filters pages:
 *
 *   Selected   the ticked ones as small chips, in the order ticked, each with its x to untick it (not on a Filters
 *              page, which is one category's or manufacturer's), and under them, when a show of one category or
 *              manufacturer unticks the others, a line that says which;
 *   Show       a segmented row (editorwindow.segments): Card, Subcategories, Products, Path, Link for a category;
 *              Card, Products, Link for a manufacturer;
 *   and what the show takes, each shown only for it (data-ew-for-show): the card's ticks (Picture and Product count,
 *   or Logo and Name), How many (a small number box, the default as its placeholder), Link after them (Joomla's
 *   switcher), the sort, and Filters, which opens the Filters page.
 *
 * Every option has its worked example behind a "?" right after its label (editorwindow.help). The window's script (editor-window.js) keeps
 * the ticks and the choices and writes the variable or the link into "Will put in the text:". Overridable as
 * html/layouts/com_alfa/editorwindow/choices.php.
 *
 * @var array{
 *     filters: bool, shows: array<string, string>, ticks: list<array{option: string, text: string, checked: bool}>,
 *     ticksFor: string, ticksHelp: string, countDefault: int, countMax: int, sorts: array<string, array{label: string, ordering: string}>,
 *     sortOwn: string, sortHelp: string, sortFor: string, linkAfterHelp: string, filtersGo: bool, filtersGoFor: string,
 *     filtersGoHelp: string
 * } $displayData
 *      filters        Whether this is a Filters page.
 *      shows          The show => its label, the first chosen first.
 *      ticks          The card's ticks: the option's name (data-ew-option), its label, whether ticked first.
 *      ticksFor       The shows that take the ticks, separated by spaces.
 *      ticksHelp      Their worked example, HTML.
 *      countDefault   How many products a grid shows when left empty: the box's placeholder.
 *      countMax       The most it takes.
 *      sorts          The sort's word => its label and the list's ordering ('' when the link takes none).
 *      sortOwn        The first choice, the list's own sort.
 *      sortHelp       The sort's worked example, HTML.
 *      sortFor        The shows that take the sort, separated by spaces.
 *      linkAfterHelp  The worked example of Link after them, HTML.
 *      filtersGo      Whether Filters is offered (not on a Filters page).
 *      filtersGoFor   The shows Filters is offered for, separated by spaces.
 *      filtersGoHelp  Its worked example, HTML.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$data = $displayData;
$layouts = ['component' => 'com_alfa', 'client' => 1];
$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$help = static fn (string $more, string $about): string => LayoutHelper::render('editorwindow.help', ['more' => $more, 'about' => $about], null, $layouts);
$label = static fn (string $for, string $text): string => '<label class="ew-label" for="' . $for . '">' . $esc($text) . '</label>';
?>
<div class="d-flex flex-column gap-2 mb-2" data-ew-panel="choices" hidden>
    <?php if (!$data['filters']) : ?>
        <div class="d-flex flex-wrap align-items-center gap-2" data-ew-ticked-line>
            <span class="fw-semibold"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_TICKED'); ?></span>
            <span class="d-flex flex-wrap gap-1" data-ew-ticked></span>
        </div>
        <div class="form-text mt-0" data-ew-dropped role="status" hidden></div>
    <?php endif; ?>
    <?php echo LayoutHelper::render('editorwindow.segments', [
        'id' => 'ew-show', 'label' => Text::_('COM_ALFA_EDITOR_WINDOW_SHOW'), 'options' => $data['shows'], 'attribute' => 'data-ew-show',
        'checked' => (string) array_key_first($data['shows']),
    ], null, $layouts); ?>
    <div class="d-flex flex-wrap align-items-start gap-3">
        <?php if ($data['ticks'] !== []) : ?>
            <div data-ew-for-show="<?php echo $esc($data['ticksFor']); ?>">
                <?php echo LayoutHelper::render('editorwindow.ticks', [
                    'label' => Text::_('COM_ALFA_EDITOR_WINDOW_SHOW_CARD'),
                    'id' => 'ew-card-options', 'shown' => true, 'help' => $help($data['ticksHelp'], Text::_('COM_ALFA_EDITOR_WINDOW_SHOW_CARD')),
                    'ticks' => array_map(static fn (array $tick): array => [
                        'id' => 'ew-option-' . $tick['option'], 'text' => $tick['text'],
                        'attribute' => 'data-ew-option="' . $esc($tick['option']) . '"', 'checked' => $tick['checked'],
                    ], $data['ticks']),
                ], null, $layouts); ?>
            </div>
        <?php endif; ?>
        <div data-ew-for-show="products">
            <?php echo $label('ew-number', Text::_('COM_ALFA_EDITOR_WINDOW_HOW_MANY')) . $help(Text::sprintf('COM_ALFA_EDITOR_WINDOW_HOW_MANY_DESC', (int) $data['countDefault'], (int) $data['countMax']), Text::_('COM_ALFA_EDITOR_WINDOW_HOW_MANY')); ?>
            <input type="number" class="form-control form-control-sm ew-number" id="ew-number" min="1" max="<?php echo (int) $data['countMax']; ?>"
                   placeholder="<?php echo (int) $data['countDefault']; ?>" data-ew-number>
        </div>
        <div data-ew-for-show="<?php echo $esc($data['sortFor']); ?>">
            <?php echo $label('ew-order', Text::_('COM_ALFA_EDITOR_WINDOW_SORT')) . $help($data['sortHelp'], Text::_('COM_ALFA_EDITOR_WINDOW_SORT')); ?>
            <select class="form-select form-select-sm w-auto" id="ew-order" data-ew-order>
                <option value="" data-ew-ordering=""><?php echo $esc($data['sortOwn']); ?></option>
                <?php foreach ($data['sorts'] as $word => $sort) : ?>
                    <option value="<?php echo $esc((string) $word); ?>" data-ew-ordering="<?php echo $esc($sort['ordering']); ?>"><?php echo $esc($sort['label']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div data-ew-for-show="products">
            <?php echo LayoutHelper::render('editorwindow.switcher', [
                'id' => 'ew-option-link', 'label' => Text::_('COM_ALFA_EDITOR_WINDOW_LINK_AFTER'), 'name' => 'link', 'on' => true,
                'help' => $help($data['linkAfterHelp'], Text::_('COM_ALFA_EDITOR_WINDOW_LINK_AFTER')),
            ], null, $layouts); ?>
        </div>
        <?php if ($data['filtersGo']) : ?>
            <div class="align-self-center" data-ew-for-show="<?php echo $esc($data['filtersGoFor']); ?>">
                <a class="btn btn-outline-secondary btn-sm" href="#" data-ew-filters-go hidden><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO'); ?></a><?php echo $help($data['filtersGoHelp'], Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO')); ?>
            </div>
        <?php endif; ?>
    </div>
</div>
