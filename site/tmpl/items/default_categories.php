<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

// Check if categories exist
if (empty($this->categories)) return;

?>

<div class="list-container categories-list">

	<?php foreach ($this->categories as $category) { ?>

        <a class="list-item category-item"
           href="<?php echo $this->escape($category->link); ?>">
            <?php if (!empty($category->medias[0])): ?>
                <?php // The image says what it shows, for image search and for a browser that cannot draw it: its own
                      // description, else the category's name. The name follows as this link's text, so the image is
                      // kept out of the accessibility tree: a screen reader announces the category once. ?>
                <img class="category-item-img" src="<?php echo htmlspecialchars((string) $category->medias[0]->thumbnail_url, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars(trim((string) ($category->medias[0]->alt ?? '')) ?: (string) ($category->name ?? ''), ENT_QUOTES, 'UTF-8'); ?>" aria-hidden="true" />
            <?php endif; ?>
            <h3 class="category-item-title"><?php echo htmlspecialchars($category->name, ENT_QUOTES, 'UTF-8'); ?></h3>
        </a>

	<?php } ?>
</div>