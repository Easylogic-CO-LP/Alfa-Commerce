<?php
    /**
     * @package    Alfa Commerce
     * @author     Agamemnon Fakas <info@easylogic.gr>
     * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
     * @license    GNU General Public License version 3 or later; see LICENSE
     *
     * The product page. What an override of this file (html/com_alfa/item/default.php) can read:
     *
     *   $this->item->fields          the product's fields, each an ItemField, by number; an override finds one by its
     *                                number (ItemFieldsHelper::find($this->item, 3)), which never changes:
     *                                  ->label        the field's name in the page's language
     *                                  ->value        the pool values the item carries for it (objects with
     *                                                 display_name), [] when none
     *                                  ->placement    where the shop placed an informational field (a
     *                                                 FieldPlacement value), null for a field the customer chooses
     *                                  ->render()     the field as the page draws it, with its visibility rules and
     *                                                 any template override of the field
     *                                  ...            every property of the definition (id, type, values, ...)
     *                                A field the customer chooses has no placement: it is drawn in the buy form
     *                                while the shop sells online, and in catalogue-only mode its values are a
     *                                read-only row of the Specifications section. An informational field placed as
     *                                Not shown automatically is drawn nowhere by this file then:
     *                                  echo ItemFieldsHelper::find($this->item, 3)?->render();
     *                                prints it where the override wants. Any field prints the same way.
     *   Surface::render($this->item, ItemSurface::Title, only: [3])
     *                                one slot's contributions, or some fields of it (only / except), see Surface.
     *   $this->item->surfaces        every slot's contributions, read-only (SurfaceMap).
     *   $this->sectionsMode          how the page sections are drawn: stacked, tabs or accordion (the product's
     *                                choice, else its default category's, the menu item's, the Options'), '' on a
     *                                buy-form reload. The sections themselves are the layout
     *                                item.sections (PageSections::collect builds them, common/sections.php draws).
     *                                A section placed elsewhere (its Placement on the product page) is a contribution
     *                                of that place's slot, the layout item.section_block, drawn where this file prints
     *                                the slot with Surface::render(): an override that leaves a slot out shows no
     *                                section placed there.
     *
     * A single field's markup is overridden without touching this file: html/layouts/com_alfa/item/field/<field
     * number>.php (item/field/3.php), or item/field/<field type>.php for every field of a type (see
     * layouts/item/field.php). A section is linked to by its number: #section-12 for page section 12.
     */

    // No direct access
    defined('_JEXEC') or die;


    use Alfa\Component\Alfa\Site\Helper\Layout;
    use \Joomla\CMS\HTML\HTMLHelper;
    use \Joomla\CMS\Factory;
    use \Joomla\CMS\Uri\Uri;
    use \Joomla\CMS\Router\Route;
    use \Joomla\CMS\Language\Text;
    use \Joomla\CMS\Session\Session;
    use Joomla\Utilities\ArrayHelper;
    use \Alfa\Component\Alfa\Site\Helper\AlfaHelper;
    use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
    use Alfa\Component\Alfa\Site\Helper\Surface;
    use Alfa\Component\Alfa\Site\Helper\PageSections;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;

    // Whether the shop sells online: in catalogue-only mode the item says so, and the page draws no buy form and
    // asks for none of its scripts. An override reads the same property.
    $sellsOnline = (bool) ($this->item->sellsOnline ?? true);

    // Import CSS
    $wa = $this->document->getWebAssetManager();

    $wa->useStyle('com_alfa.item');
    $wa->useScript('com_alfa.item');

    // The gallery's words (item.js): the slider's arrows and dots, and the lightbox, a dialog with its buttons.
    foreach (['COM_ALFA_CARD_IMAGES_PREVIOUS', 'COM_ALFA_CARD_IMAGES_NEXT', 'COM_ALFA_CARD_IMAGES_SHOW', 'COM_ALFA_CLOSE', 'COM_ALFA_LIGHTBOX_LABEL'] as $galleryWord) {
        Text::script($galleryWord);
    }

    if ($sellsOnline) {
        \Alfa\Component\Alfa\Site\Helper\CardAssets::buy(document: $this->document);
        $wa->useScript('com_alfa.validate.engine')
            ->useStyle('com_alfa.validate');
    }

    $priceSettings = $this->priceSettings;
    $medias = $this->item->medias;
?>

<div class="item-container" data-item-id="<?php echo $this->item->id; ?>">
    <?php if (!empty($medias)): ?>
        <div class="item-images-wrapper">
            <?php echo $this->loadTemplate($this->imagesTpl); ?>
            <?php echo Surface::render($this->item, ItemSurface::Image); ?>
        </div>
    <?php endif; ?>

    <div class="item-info">
        <div>
            <h1 class="item-name">
                <?php echo $this->escape($this->item->name); ?>
            </h1>
        </div>
        <?php echo Surface::render($this->item, ItemSurface::Title); ?>
        <?php if (!empty($this->item->short_desc)): ?>
            <div class="item-short-description">
                <?php echo $this->item->short_desc; ?>
            </div>
        <?php endif; ?>
        <?php echo Surface::render($this->item, ItemSurface::ShortDescription); ?>

        <?php echo Layout::render('item.price', ['item' => $this->item, 'settings' => $priceSettings]); //passed data as $displayData in layout ?>
        <?php echo Surface::render($this->item, ItemSurface::Price); ?>

        <?php echo Layout::render('item.stock_info', ['item' => $this->item]); ?>

        <?php if ($sellsOnline): ?>
        <form class="item-buy-form" data-item-form
              data-action="<?php echo $this->escape($this->item->reloadUrl); ?>"
              action="<?php echo $this->escape($this->item->addToCartUrl); ?>" method="post">
            <input type="hidden" name="item_id" value="<?php echo (int) $this->item->id; ?>">
            <?php echo HTMLHelper::_('form.token'); ?>
            <?php if (!empty($this->item->editLine)): ?>
            <input type="hidden" name="edit_line" value="<?php echo (int) $this->item->editLine; ?>">
            <?php endif; ?>
        <?php else: ?>
        <?php // Catalogue only: a plain block, no form; the values of the fields the customer chooses are read-only
              // rows of the Specifications section. ?>
        <div class="item-catalogue">
        <?php endif; ?>

        <div class="item-fields-surfaces">
            <?php echo Surface::render($this->item, ItemSurface::BuyForm); ?>
        </div>

        <?php if (Surface::has($this->item, ItemSurface::Specifications)): ?>
        <div class="item-specifications">
            <span class="item-specifications-title"><?php echo Text::_('COM_ALFA_ITEM_SPECIFICATIONS'); ?>:</span>

            <div class="item-specifications-inner">
                <?php echo Surface::render($this->item, ItemSurface::Specifications); ?>
            </div>
        </div>
        <?php endif; ?>

        <?php // Payment methods, then shipping methods: two framed blocks (the layout item.methods), each drawn while at
              // least one of its methods is set to show on the product, one method per row (the part its plugin draws,
              // else its image and name). Each method's own switch is the one switch; the menu item (else the Options)
              // may show neither block here. A page section the product shows whose text holds the whole block,
              // {apayment} or {ashipping}, draws it in its place instead. ?>
        <?php if ($this->methodsShown && !PageSections::holds($this->item, TextTokens::PAYMENT)): ?>
        <?php echo Layout::render('item.methods', ['item' => $this->item, 'kind' => 'payment', 'heading' => true]); ?>
        <?php endif; ?>

        <?php if ($this->methodsShown && !PageSections::holds($this->item, TextTokens::SHIPPING)): ?>
        <?php echo Layout::render('item.methods', ['item' => $this->item, 'kind' => 'shipment', 'heading' => true]); ?>
        <?php endif; ?>

        <?php echo Layout::render('cart.wrapper', $this->item); ?>
        <?php echo Surface::render($this->item, ItemSurface::NearAddToCart); ?>

        <?php echo $sellsOnline ? '</form>' : '</div>'; ?>

        <?php echo $this->loadTemplate($this->manufacturersTpl); ?>
        <?php echo $this->loadTemplate($this->categoriesTpl); ?>

    </div>
</div>

<?php // The page sections (the description, the specifications, the shop's page sections, the product's own sections,
      // the plugins' sections), under the two columns and apart from the product's container: a variant change
      // replaces the container and leaves them, and the chosen tab, as they are. ?>
<?php echo Layout::render('item.sections', ['item' => $this->item, 'mode' => $this->sectionsMode]); ?>

<?php // The related products, a part of their own after the product's container: a variant change replaces the
      // container and leaves them as they are. An override of this page shows them where it loads the part. ?>
<?php echo $this->loadTemplate($this->relatedTpl); ?>
