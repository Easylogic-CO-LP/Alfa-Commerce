<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Reach list of a discount rule, a page section or a label, one for the three (Reach), alone in its document
 * (tmpl=component) for the shared window the record's Reach button opens (ReachButton): the published products the
 * saved record applies to, by the products list's own filter of its kind (Reach::FILTERS). The heading counts them with
 * the list's own total, the count its pages are made of, exact; with a search or a filter it counts those that match.
 * It says where the record stands: not published, its dates ended or not started, and where it is not shown
 * automatically, with the way it is placed by hand there: a page section's code in a product's text or its call in a
 * template override, a label printed by a template override from the product's labels. The list's own search,
 * filters, ordering and paging, kept apart from the products screen's; the record and the published state are fixed
 * (ItemsModel::populateState()). A product a discount rule names by its variants says which ones it alone reaches and
 * which it leaves out. A product's name opens its form in a new tab, so the record's form behind the window stays as
 * it is.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Items\HtmlView $this
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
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
            <?php echo Text::_('COM_ALFA_REACH_GONE'); ?>
        </div>
    <?php else : ?>
        <?php
        $kind = $reach['kind'];
        $standing = $reach['standing'];
        $manual = $standing['manual'];
        $copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
        // The count: the list's own total. A section shown only where it is placed by hand applies to its products
        // without being shown on them.
        $counted = $reach['narrowed'] ? 'COM_ALFA_REACH_FILTERED' : match ($kind) {
            Reach::DISCOUNT => 'COM_ALFA_DISCOUNT_REACH_PRODUCTS',
            Reach::SECTION => $manual === [] ? 'COM_ALFA_REACH_SECTION_PRODUCTS' : 'COM_ALFA_REACH_SECTION_APPLIES',
            default => 'COM_ALFA_REACH_LABEL_PRODUCTS',
        };
        // Why it shows on none of them now: not published, its dates ended or not started yet.
        $stands = (match (true) {
            !$standing['published'] => [Reach::DISCOUNT => 'COM_ALFA_DISCOUNT_REACH_UNPUBLISHED', Reach::SECTION => 'COM_ALFA_REACH_SECTION_UNPUBLISHED', Reach::LABEL => 'COM_ALFA_REACH_LABEL_UNPUBLISHED'],
            $standing['period'] === RulePeriod::EXPIRED => [Reach::DISCOUNT => 'COM_ALFA_DISCOUNT_REACH_EXPIRED', Reach::SECTION => 'COM_ALFA_REACH_SECTION_EXPIRED', Reach::LABEL => 'COM_ALFA_REACH_LABEL_EXPIRED'],
            $standing['period'] === RulePeriod::UPCOMING => [Reach::DISCOUNT => 'COM_ALFA_DISCOUNT_REACH_UPCOMING', Reach::SECTION => 'COM_ALFA_REACH_SECTION_UPCOMING', Reach::LABEL => 'COM_ALFA_REACH_LABEL_UPCOMING'],
            default => [],
        })[$kind] ?? '';
        ?>
        <div class="mb-3" data-reach="<?php echo $this->escape($kind); ?>">
            <p class="lead mb-1" data-reach-count="<?php echo (int) $reach['total']; ?>">
                <?php echo $this->escape(Text::plural($counted, (int) $reach['total'])); ?>
            </p>
            <?php if ($stands !== '') : ?>
                <p class="mb-1"><?php echo Text::_($stands); ?></p>
            <?php endif; ?>
            <?php if ($kind === Reach::SECTION && $manual !== []) : ?>
                <p class="mb-1" data-reach-manual="page"><?php echo Text::sprintf('COM_ALFA_REACH_SECTION_MANUAL', $copyable($standing['printed']['code']), $copyable($standing['printed']['call'])); ?></p>
            <?php elseif ($kind === Reach::LABEL && $manual !== []) : ?>
                <p class="mb-1" data-reach-manual="<?php echo $this->escape(implode(' ', $manual)); ?>">
                    <?php echo Text::_(\count($manual) === 2 ? 'COM_ALFA_REACH_LABEL_MANUAL' : ($manual === [Reach::ON_CARDS] ? 'COM_ALFA_REACH_LABEL_MANUAL_CARDS' : 'COM_ALFA_REACH_LABEL_MANUAL_PAGE')); ?>
                </p>
            <?php endif; ?>
            <p class="small text-muted mb-0"><?php echo Text::_(match ($kind) {
                Reach::DISCOUNT => 'COM_ALFA_DISCOUNT_REACH_LIST_NOTE',
                Reach::SECTION => 'COM_ALFA_REACH_SECTION_NOTE',
                default => 'COM_ALFA_REACH_LABEL_NOTE',
            }); ?></p>
        </div>

        <form action="<?php echo Route::_('index.php?option=com_alfa&view=items&layout=reach&tmpl=component&reach=' . $kind . '&id=' . (int) $reach['id']); ?>"
              method="post" name="adminForm" id="adminForm">

            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

            <?php if (empty($this->items)) : ?>
                <div class="alert alert-info">
                    <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                    <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                <table class="table table-sm">
                    <caption class="visually-hidden"><?php echo Text::_('COM_ALFA_REACH'); ?></caption>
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
                </div>

                <?php echo $this->pagination->getListFooter(); ?>
            <?php endif; ?>

            <input type="hidden" name="task" value="">
            <input type="hidden" name="boxchecked" value="0">
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    <?php endif; ?>
</div>
