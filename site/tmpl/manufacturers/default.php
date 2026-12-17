<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
// No direct access
defined('_JEXEC') or die;

use \Joomla\CMS\Language\Text;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\Layout;

// Import CSS
$wa = $this->document->getWebAssetManager();
$wa->useStyle('com_alfa.list');
?>

<?php if ($this->showFilters): ?>
<?php echo Layout::render('list.filter_form', ['view' => $this]); ?>
<?php endif; ?>

<section>
    <div class="manufacturer-list list-container">
		<?php foreach ($this->items as $item) : ?>
            <article>
                <div class="manufacturer-item list-item">
                    <a href="<?php echo $this->escape($item->link); ?>">
                        <?php if (!empty($item->medias[0])): ?>
                            <?php // The logo is this link's only content: it names the link and says whose it is, by its own
                                  // description, else the manufacturer's name. ?>
                            <img src="<?php echo htmlspecialchars((string) $item->medias[0]->thumbnail_url, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars(trim((string) ($item->medias[0]->alt ?? '')) ?: (string) ($item->name ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <?php endif; ?>
                    </a>

                    <div class="manufacturer-title item-title">
                        <h3><?php echo $this->escape($item->name); ?></h3>
                    </div>

                    <div class="manufacturer-description">
                        <?php // The editor's HTML as saved, without its content plugins' tokens: the list never shows one as typed. ?>
                        <?php echo AlfaHelper::withoutPluginTokens(html: (string) ($item->desc ?? '')); ?>
                    </div>
                    <div class="manufacturer-products">
                        <a href="<?php echo $this->escape($item->link); ?>">
                            <?php echo Text::_('COM_ALFA_MANUFACTURER_SHOW_ALL_PRODUCTS'); ?> </a>
                    </div>

                    <div class="manufacturer-url">
                        <a href="<?php echo $this->escape($item->details_link); ?>">
                            <?php echo Text::_('COM_ALFA_MANUFACTURER_DETAILS'); ?> </a>
                    </div>
                </div>
            </article>
		<?php endforeach; ?>
    </div>
</section>
