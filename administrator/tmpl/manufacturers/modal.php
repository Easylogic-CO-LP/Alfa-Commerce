<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Manufacturers tab of the editor's Alfa Commerce window. On its list, the manufacturers with the list's own
 * search, ordering and pages, kept apart from the manufacturers screen's (modal=1); published and unpublished ones are
 * listed, as on that screen, each with its logo. A manufacturer is ticked, or several, and its settings open in the
 * window's bar at the bottom (editorwindow.choices, as the Categories tab's), the list keeping its place: the ticked
 * ones as chips, and Show, what the text holds:
 *
 *   Card      {amanufacturer 3}, several ticked {amanufacturer 3,5} in the order ticked; Logo unticked logo=0, Name
 *             unticked name=0;
 *   Products  {amanufacturer 3 show=products}, How many count=4, the sort order=price, Link after them No link=0;
 *   Link      a plain link to the manufacturer's page, index.php?option=com_alfa&view=manufacturer&id=3, with the
 *             words, title and tab of the Link panel. The manufacturer's page reads no filter from its address, so the
 *             link takes none.
 *
 * Products and Link take one manufacturer: while one of them is chosen a tick replaces the one before. With one
 * manufacturer ticked for Products, Filters opens the Filters page (filters=3): the choices a shopper has on the list
 * of its products (the layout editorwindow.filters), written into the variable (on_sale=1 price_max=50). The ticks
 * and choices are kept by the window's script (editor-window.js) across the list's pages and the Filters page, and
 * every choice is written into "Will put in the text:". Each option's worked example sits behind its "?".
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Manufacturers\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$layouts = ['component' => 'com_alfa', 'client' => 1];
$onFilters = $this->filtersFor > 0;

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
$shows = $onFilters
    ? ['products' => 'SHOW_PRODUCTS']
    : ['card' => 'SHOW_CARD', 'products' => 'SHOW_PRODUCTS', 'link' => 'SHOW_LINK'];
$root = ' data-ew data-ew-editor="' . $this->escape($this->window->editor) . '"'
    . ($onFilters ? ' data-ew-manufacturer-filters-for="' . $this->filtersFor . '" data-ew-manufacturer-filters-name="' . $this->escape($this->filtersName) . '"' : '');
$help = static fn (string $line, string $more, string $about): string => LayoutHelper::render('editorwindow.help', ['line' => $line, 'more' => $more, 'about' => $about], null, $layouts);
$settings = LayoutHelper::render('editorwindow.choices', [
    'filters' => $onFilters,
    'shows' => array_map(static fn (string $key): string => Text::_('COM_ALFA_EDITOR_WINDOW_' . $key), $shows),
    'ticks' => $onFilters ? [] : [
        ['option' => 'logo', 'text' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LOGO'), 'checked' => true],
        ['option' => 'name', 'text' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_NAME'), 'checked' => true],
    ],
    'ticksFor' => 'card',
    'ticksHelp' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_CARD_DESC'),
    'countDefault' => ProductCards::CATEGORY_COUNT,
    'countMax' => ProductCards::CATEGORY_COUNT_MAX,
    'sorts' => array_map(static fn (array $sort): array => ['label' => $sort['label'], 'ordering' => ''], $this->sorts()),
    'sortOwn' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_SORT_OWN'),
    'sortHelp' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_SORT_DESC'),
    'sortFor' => 'products',
    'linkAfterHelp' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LINK_AFTER_DESC'),
    'filtersGo' => !$onFilters,
    'filtersGoFor' => 'products',
    'filtersGoHelp' => Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_FILTERS_GO_DESC'),
], null, $layouts) . ($onFilters ? '' : LayoutHelper::render('editorwindow.link', [], null, $layouts));
?>
<div class="container-popup"<?php echo $root; ?>>
    <?php echo LayoutHelper::render('editorwindow.tabs', ['tabs' => $this->windowTabs, 'active' => EditorWindow::TAB_MANUFACTURERS], null, $layouts); ?>

    <?php if ($onFilters) : ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h2 class="h5 mb-0"><?php echo Text::sprintf('COM_ALFA_EDITOR_WINDOW_FILTERS_OF', $this->escape($this->filtersName)); ?></h2>
            <a class="btn btn-outline-secondary btn-sm" href="<?php echo Route::_($this->window->manufacturers()); ?>"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_BACK_TO_MANUFACTURERS'); ?></a>
        </div>
        <div class="mb-2"><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_FILTERS_LINE'), Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_FILTERS_DESC'), Text::_('COM_ALFA_EDITOR_WINDOW_FILTERS_GO')); ?></div>
    <?php else : ?>
        <div class="mb-2"><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURERS_LINE'), Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURERS_HELP'), Text::_('COM_ALFA_EDITOR_WINDOW_TAB_MANUFACTURERS')); ?></div>
    <?php endif; ?>

    <?php if ($onFilters) : ?>
        <?php echo LayoutHelper::render('editorwindow.filters', ['choices' => $this->filterChoices], null, $layouts); ?>
    <?php else : ?>
        <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_MANUFACTURERS_MODAL_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1"><span class="visually-hidden"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_TICK_COLUMN'); ?></span></th>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1"><span class="visually-hidden"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_MANUFACTURER_LOGO'); ?></span></th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_MANUFACTURERS_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The manufacturer as staff know it: its name in their language, else its number. The variable and
                        // the link name it by its number, which never changes.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $tickId = 'ew-manufacturer-' . (int) $item->id;
                        $logo = $this->logos[(int) $item->id] ?? '';
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td>
                                <input class="form-check-input" type="checkbox" id="<?php echo $tickId; ?>" value="<?php echo (int) $item->id; ?>" data-ew-manufacturer
                                       data-ew-name="<?php echo $this->escape($title); ?>"
                                       data-ew-filters-address="<?php echo $this->escape(Route::_($this->window->manufacturerFilters((int) $item->id), false)); ?>">
                            </td>
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <td>
                                <?php if ($logo !== '') : ?>
                                    <img src="<?php echo $this->escape($logo); ?>" alt="" width="40" height="40" class="object-fit-contain" loading="lazy">
                                <?php endif; ?>
                            </td>
                            <th scope="row">
                                <label for="<?php echo $tickId; ?>"><?php echo $this->escape($title); ?></label>
                            </th>
                            <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if (empty($this->items)) : ?>
                <div class="alert alert-info">
                    <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                    <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                </div>
            <?php else : ?>
                <?php echo $this->pagination->getListFooter(); ?>
            <?php endif; ?>

            <input type="hidden" name="task" value="">
            <input type="hidden" name="boxchecked" value="0">
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    <?php endif; ?>

    <?php echo LayoutHelper::render('editorwindow.bar', ['settings' => $settings], null, $layouts); ?>
</div>
