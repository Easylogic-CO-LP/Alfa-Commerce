<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The shop's specification fields in a modal, to put one in a text: an editor's Product field button
 * (plg_editors-xtd_alfafields) opens it. A field's name puts {alfafield key} where the editor's cursor is, through
 * Joomla's modal-content-select script, as Joomla's own Fields button does; the content plugin
 * plg_content_alfafields shows the values in its place. Only the informational fields are listed (the model keeps the
 * modal to them), published and unpublished as on the item fields screen; the list's own search, ordering and pages
 * are kept apart from that screen's (modal=1).
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Itemfields\HtmlView $this
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

$this->getDocument()->getWebAssetManager()
    ->useScript('core')
    ->useScript('modal-content-select');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
$iconStates = [-2 => 'icon-trash', 0 => 'icon-unpublish', 1 => 'icon-publish', 2 => 'icon-archive'];
?>
<div class="container-popup">
    <form action="<?php echo Route::_('index.php?option=com_alfa&view=itemfields&layout=modal&tmpl=component&modal=1&' . Session::getFormToken() . '=1'); ?>"
          method="post" name="adminForm" id="adminForm">

        <p><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_NOTE'); ?></p>

        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <table class="table table-sm">
                <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_ITEMFIELDS_MODAL_CAPTION'); ?></caption>
                <thead>
                    <tr>
                        <th scope="col" class="w-1 text-center">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.state', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMFIELDS_NAME', 'name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col">
                            <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMFIELDS_FIELD_NAME', 'a.field_name', $listDirn, $listOrder); ?>
                        </th>
                        <th scope="col" class="w-1 d-none d-md-table-cell">
                            <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($this->items as $i => $item) : ?>
                        <?php
                        // The field as staff know it: its name in their language, else its key.
                        $key = (string) $item->field_name;
                        $title = trim((string) ($item->name ?? '')) ?: $key;
                        $attributes = 'data-content-select data-content-type="com_alfa.itemfield"'
                            . ' data-id="' . (int) $item->id . '"'
                            . ' data-title="' . $this->escape($title) . '"'
                            . ' data-html="' . $this->escape('{alfafield ' . $key . '}') . '"';
                        ?>
                        <tr class="row<?php echo $i % 2; ?>">
                            <td class="text-center">
                                <span class="tbody-icon">
                                    <span class="<?php echo $iconStates[(int) $item->state] ?? 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                </span>
                            </td>
                            <th scope="row">
                                <button type="button" class="btn btn-sm btn-success w-100" <?php echo $attributes; ?>>
                                    <?php echo $this->escape($title); ?>
                                </button>
                            </th>
                            <td><code><?php echo $this->escape($key); ?></code></td>
                            <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>

        <?php echo $this->filterForm->renderControlFields(); ?>
    </form>
</div>
