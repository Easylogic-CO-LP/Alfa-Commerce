<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A discount rule's Reach list, alone in its document (tmpl=component) for the shared modal the rule's Reach button
 * opens (DiscountReach::listUrl()): the published products the saved rule reaches now, by the reach's own condition
 * (RuleReach, through the list's discount filter), under their count, read live and bounded (DiscountReach::reached())
 * and the rule's standing. The list's own search, filters, ordering and paging, kept apart from the products screen's;
 * the rule and the published state are fixed (ItemsModel::populateState()). A product the rule names by its variants
 * says which ones it alone reaches and which it leaves out. A product's name opens its form in a new tab, so the rule's
 * form behind the modal stays as it is.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Items\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\RulePeriod;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()->useScript('core');

$reach = $this->reach;
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn = $this->escape($this->state->get('list.direction'));
?>
<div class="container-popup">
    <?php if ($reach === null) : ?>
        <div class="alert alert-warning">
            <span class="icon-warning" aria-hidden="true"></span>
            <?php echo Text::_('COM_ALFA_DISCOUNT_REACH_GONE'); ?>
        </div>
    <?php else : ?>
        <div class="mb-3">
            <p class="lead mb-1">
                <?php echo $this->escape($reach['count']['more']
                    ? Text::sprintf('COM_ALFA_DISCOUNT_REACH_PRODUCTS_ABOVE', DiscountReach::DISPLAY_BOUND)
                    : Text::plural('COM_ALFA_DISCOUNT_REACH_PRODUCTS', $reach['count']['count'])); ?>
            </p>
            <?php if (!$reach['standing']['published']) : ?>
                <p class="mb-1"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_UNPUBLISHED'); ?></p>
            <?php elseif ($reach['standing']['period'] === RulePeriod::EXPIRED) : ?>
                <p class="mb-1"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_EXPIRED'); ?></p>
            <?php elseif ($reach['standing']['period'] === RulePeriod::UPCOMING) : ?>
                <p class="mb-1"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_UPCOMING'); ?></p>
            <?php endif; ?>
            <p class="small text-muted mb-0"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_LIST_NOTE'); ?></p>
        </div>

        <form action="<?php echo Route::_('index.php?option=com_alfa&view=items&layout=reach&tmpl=component&discount=' . (int) $reach['id']); ?>"
              method="post" name="adminForm" id="adminForm">

            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

            <?php if (empty($this->items)) : ?>
                <div class="alert alert-info">
                    <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                    <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                </div>
            <?php else : ?>
                <table class="table table-sm">
                    <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH'); ?></caption>
                    <thead>
                        <tr>
                            <th scope="col">
                                <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMS_NAME', 'name', $listDirn, $listOrder); ?>
                            </th>
                            <th scope="col" class="d-none d-md-table-cell">
                                <?php echo HTMLHelper::_('searchtools.sort', 'COM_ALFA_ITEMS_SKU', 'a.sku', $listDirn, $listOrder); ?>
                            </th>
                            <th scope="col" class="w-1 d-none d-md-table-cell">
                                <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($this->items as $i => $item) : ?>
                            <?php $title = trim((string) ($item->name ?? '')) ?: '#' . (int) $item->id; ?>
                            <tr class="row<?php echo $i % 2; ?>">
                                <th scope="row">
                                    <a href="<?php echo Route::_('index.php?option=com_alfa&task=item.edit&id=' . (int) $item->id); ?>" target="_blank" rel="noopener">
                                        <?php echo $this->escape($title); ?>
                                    </a>
                                    <?php if (!empty($item->categories)) : ?>
                                        <div class="small">
                                            <?php echo Text::_('COM_ALFA_ITEMS_CATEGORIES') . ': ' . $this->escape(implode(', ', array_column($item->categories, 'name'))); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php $variants = $this->reachVariants[(int) $item->id] ?? ['only' => [], 'except' => []]; ?>
                                    <?php if ($variants['only'] !== []) : ?>
                                        <div class="small"><?php echo $this->escape(Text::sprintf('COM_ALFA_DISCOUNT_REACH_ONLY_VARIANTS', implode(', ', $variants['only']))); ?></div>
                                    <?php endif; ?>
                                    <?php if ($variants['except'] !== []) : ?>
                                        <div class="small"><?php echo $this->escape(Text::sprintf('COM_ALFA_DISCOUNT_REACH_EXCEPT_VARIANTS', implode(', ', $variants['except']))); ?></div>
                                    <?php endif; ?>
                                </th>
                                <td class="small d-none d-md-table-cell"><?php echo $this->escape((string) ($item->sku ?? '')); ?></td>
                                <td class="small d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php echo $this->pagination->getListFooter(); ?>
            <?php endif; ?>

            <input type="hidden" name="task" value="">
            <input type="hidden" name="boxchecked" value="0">
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    <?php endif; ?>
</div>
