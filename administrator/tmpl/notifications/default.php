<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Actions;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Columns;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

$user = $this->getCurrentUser();

// Dismissing changes the row for every administrator; offered only to who may do it.
$canChange = NotificationHelper::canChangeState(user: $user);

$return = AlfaHelper::returnPage();
$severityLabels = [
    'success' => 'COM_ALFA_NOTIFY_SEVERITY_SUCCESS',
    'info'    => 'COM_ALFA_NOTIFY_SEVERITY_INFO',
    'warning' => 'COM_ALFA_NOTIFY_SEVERITY_WARNING',
    'danger'  => 'COM_ALFA_NOTIFY_SEVERITY_DANGER',
];

$columnsByAnchor = Columns::prepare($this->pluginColumns ?? [], []);   // END-only folding
?>
<form action="<?php echo Route::_('index.php?option=com_alfa&view=notifications'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?><?php echo $this->renderSlot('before-grid'); ?><?php echo Actions::bulkBar($this->pluginBulkActions ?? []); ?>

                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                    <table class="table table-striped" id="notificationList">
                        <thead>
                            <tr>
                                <th class="w-1 text-center"><?php echo Text::_('COM_ALFA_NOTIFY_COL_SEVERITY'); ?></th>
                                <th><?php echo Text::_('COM_ALFA_NOTIFY_COL_TITLE'); ?></th>
                                <th class="d-none d-md-table-cell"><?php echo Text::_('COM_ALFA_NOTIFY_COL_GROUP'); ?></th>
                                <th class="d-none d-md-table-cell"><?php echo Text::_('COM_ALFA_NOTIFY_COL_CREATED'); ?></th>
                                <th class="d-none d-md-table-cell text-center"><?php echo Text::_('COM_ALFA_NOTIFY_COL_STATE'); ?></th>
                                <?php if ($canChange) : ?>
                                <th class="w-5 text-center"><?php echo Text::_('COM_ALFA_NOTIFY_COL_DISMISS'); ?></th>
                                <?php endif; ?><?php echo Columns::heads($columnsByAnchor, Columns::END); ?><?php echo Actions::head($this->pluginRowActions ?? []); ?>

                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($this->items as $i => $item) : ?>
                            <?php
                            // Every row is one the reader may see: the model's query holds the view rules.
                            $severity = \in_array($item->severity, ['success', 'info', 'warning', 'danger'], true) ? $item->severity : 'info';
                            // A record the notification opens goes back to this list.
                            $safeUrl  = AlfaHelper::withReturn(NotificationHelper::safeUrl((string) $item->url), $return);
                            $hasLink  = $safeUrl !== '' && NotificationHelper::canUseLink($item, $user);
                            // In the reader's language: the key, else the snapshot; literal text as written.
                            $title    = NotificationText::title($item);
                            $message  = NotificationText::message($item);
                            ?>
                            <tr>
                                <td class="text-center"><span class="badge text-bg-<?php echo $severity; ?>"><?php echo Text::_($severityLabels[$severity] ?? 'COM_ALFA_NOTIFY_SEVERITY_INFO'); ?></span></td>
                                <td>
                                    <?php if ($hasLink) : ?>
                                        <a href="<?php echo htmlspecialchars($safeUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                            <strong><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></strong>
                                        </a>
                                    <?php else : ?>
                                        <strong><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php endif; ?>
                                    <?php if ($message !== '') : ?>
                                        <div class="small text-muted"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="d-none d-md-table-cell"><?php echo htmlspecialchars(NotificationText::group($item), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="d-none d-md-table-cell">
                                    <?php // A date never breaks inside itself. ?>
                        <span class="text-nowrap"><?php echo $item->created ? HTMLHelper::_('date', $item->created, Text::_('DATE_FORMAT_LC5')) : ''; ?></span>
                                </td>
                                <td class="d-none d-md-table-cell text-center">
                                    <?php if (!empty($item->dismissed)) : ?>
                                        <span class="badge bg-secondary"><?php echo Text::_('COM_ALFA_NOTIFY_STATE_DISMISSED'); ?></span>
                                    <?php elseif (empty($item->readed)) : ?>
                                        <span class="badge bg-primary"><?php echo Text::_('COM_ALFA_NOTIFY_UNREAD'); ?></span>
                                    <?php else : ?>
                                        <span class="badge bg-body-tertiary text-body-emphasis"><?php echo Text::_('COM_ALFA_NOTIFY_STATE_ACTIVE'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canChange) : ?>
                                <td class="text-center">
                                    <?php if (empty($item->dismissed) && (int) $item->dismissible === 1) : ?>
                                        <a class="btn btn-sm btn-outline-secondary"
                                           href="<?php echo Route::_('index.php?option=com_alfa&task=notifications.dismiss&id=' . (int) $item->id . '&' . Session::getFormToken() . '=1'); ?>">
                                            <?php echo Text::_('COM_ALFA_NOTIFY_DISMISS'); ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?><?php echo Columns::cells($columnsByAnchor, Columns::END, $item); ?><?php echo Actions::cell($this->pluginRowActions ?? [], $i, $item); ?>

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
            </div>
        </div>
    </div>
</form>
