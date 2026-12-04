<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A section drawn at its place on the product page, outside the sections under the product: a small block of its
 * title and its content (a text, a payment or shipment methods block, a field's values), at the place its Placement
 * on the product page names (Product data > Sections), for example under the price. The tabs and the accordion of the
 * sections under the product are not used here. Its element id is section-<key>, as under the product, so a link to the
 * section is the same wherever it is placed. A section placed Not shown automatically is drawn in it where a product's
 * text writes its code (tokens/asection). A presenter: PageSections decided the section is shown and built its
 * content.
 *
 * Overridable as html/layouts/com_alfa/item/section_block.php.
 *
 * @var array $displayData ['section' => array{key: string, title: string, body: string, source: string}, 'slot' => string (the ItemSurface value of its place, or code where a product's text prints it with {asection 164})]
 */

defined('_JEXEC') or die;

$section = (array) ($displayData['section'] ?? []);
$key = (string) ($section['key'] ?? '');

if ($key === '' || trim((string) ($section['body'] ?? '')) === '') {
    return;
}

$esc = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
?>
<section class="section-block" id="section-<?php echo $esc($key); ?>" data-section-key="<?php echo $esc($key); ?>" data-place="<?php echo $esc($displayData['slot'] ?? ''); ?>">
    <h2 class="section-block-title"><?php echo $esc($section['title'] ?? ''); ?></h2>
    <div class="section-block-body"><?php echo $section['body']; ?></div>
</section>
