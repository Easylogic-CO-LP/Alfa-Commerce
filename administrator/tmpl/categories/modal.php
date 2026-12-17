<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The categories list in a modal, with the list's own search (a category's name, or id:3 for its number), filters,
 * ordering and pages, kept apart from the categories screen's (modal=1). As on the categories screen, published and
 * unpublished categories are listed, and archived or trashed ones through the status filter; a subcategory shows its
 * parents' names under its own. It serves the Category tab of the editor's Link window ({@see EditorLinks}): the name
 * picks the category through Joomla's modal-content-select script, as Joomla's own article picker does, and the Link
 * window puts the category's link (data-uri, EditorLinks::category()) in its address box.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Categories\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()->useScript('core')->useScript('modal-content-select');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
?>
<div class="container-popup">
    <form action="<?php echo Route::_($this->pickAddress()); ?>" method="post" name="adminForm" id="adminForm">

        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <div class="table-responsive">
            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_CATEGORIES_SELECT_A_CATEGORY'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_CATEGORIES_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The category's name in the staff member's language, else its number.
                        $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id;
                        $depth = (int) ($item->depth ?? 0);
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <?php if ($depth > 0) : ?>
                                    <span class="text-muted" aria-hidden="true"><?php echo str_repeat('- ', $depth); ?></span>
                                <?php endif; ?>
                                <a class="select-link" href="javascript:void(0)" data-content-select data-content-type="com_alfa.category"
                                   data-id="<?php echo (int) $item->id; ?>" data-title="<?php echo $this->escape($title); ?>"
                                   data-uri="<?php echo $this->escape(EditorLinks::category(categoryId: (int) $item->id)); ?>">
                                    <?php echo $this->escape($title); ?>
                                </a>
                                <?php if ($depth > 0 && !empty($item->path)) : ?>
                                    <div class="small"><?php echo $this->escape((string) $item->path); ?></div>
                                <?php endif; ?>
                            </th>
                            <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>

        <input type="hidden" name="task" value="">
        <input type="hidden" name="boxchecked" value="0">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
