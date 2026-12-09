<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Discount;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Toolbar\CloseButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ReachButton;
use Alfa\Component\Alfa\Administrator\View\AlfaFormView as FormView;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;

/**
 * View class for a single Category.
 *
 * @since  1.0.0
 */
class HtmlView extends FormView
{
    /**
     * @var string The entity a plugin targets with $context->targets('discount').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'discount';

    /**
     * The Try on a product popup's id, the Reach menu item's target.
     *
     * @since  2.3.0
     */
    public const TRIAL_POPUP = 'alfaDiscountTrial';

    /**
     * The saved rule the form's Reach button lists and checks (DiscountReach); 0 for a new rule, which has nothing to
     * reach yet, no Reach button and no reach check card.
     *
     * @since  2.3.0
     */
    public int $reachOf = 0;

    /**
     * The rule's reach check as last done and stored (DiscountReach::stored()), for the card to show with its moment;
     * null when none is stored.
     *
     * @since  2.3.0
     */
    public ?array $reachStored = null;

    /**
     * Whether the screen draws the saved rule's Try on a product popup, which its Reach menu opens: for a user who may
     * edit discounts, as the trial's task asks.
     *
     * @since  2.3.0
     */
    public bool $tryOn = false;

    /**
     * Render the edit form view.
     *
     * @param string|null $tpl The name of the template file to parse
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        parent::display($tpl);
    }

    /**
     * Prepare the view: add the 'task' control field to the form; the form's layout carries the return address.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function initializeView()
    {
        parent::initializeView();

        // Add form control fields
        $this->form
            ->addControlField('task', '');

        // The Reach button and the reach check card are of the saved rule; a rule not saved yet has neither.
        $this->reachOf = (int) ($this->item->id ?? 0);

        if ($this->reachOf > 0) {
            $this->reachStored = (new DiscountReach(db: Factory::getContainer()->get(DatabaseInterface::class)))->stored(discountId: $this->reachOf);
        }
    }

    /**
     * Build the edit toolbar: lock the main menu and add Apply/Save, Save & New,
     * Save as Copy and Cancel buttons according to the current user permissions.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user = $this->getCurrentUser();
        $userId = $user->id;
        $isNew = ($this->item->id == 0);
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $userId);

        $canCreate = AlfaHelper::can(section: 'discounts', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'discounts', action: 'edit', user: $user);

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_DISCOUNT'), 'generic');

        // Apply reopens the saved record, which needs edit even when the record is new.
        if (!$checkedOut && ($isNew ? ($canCreate && $canEdit) : $canEdit)) {
            ToolbarHelper::apply('discount.apply', 'JTOOLBAR_APPLY');
        }

        // If not checked out, can save the item: a new record needs create, an existing one edit.
        if (!$checkedOut && ($isNew ? $canCreate : $canEdit)) {
            ToolbarHelper::save('discount.save', 'JTOOLBAR_SAVE');
        }

        if (!$checkedOut && $canCreate) {
            ToolbarHelper::custom('discount.save2new', 'save-new.png', 'save-new_f2.png', 'JTOOLBAR_SAVE_AND_NEW', false);
        }

        // Save as Copy reopens the new copy, so it needs edit as well as create.
        if (!$isNew && $canCreate && $canEdit) {
            ToolbarHelper::custom('discount.save2copy', 'save-copy.png', 'save-copy_f2.png', 'JTOOLBAR_SAVE_AS_COPY', false);
        }

        if (!$isNew) {
            $this->addReachButton(canCheck: $canEdit);
        }

        CloseButton::add(toolbar: $this->htmlDocument()->getToolbar(), task: 'discount.cancel', isNew: $isNew);
    }

    /**
     * Reach: the one Reach button of a saved discount rule, page section or label (ReachButton), its menu's first item
     * opening the published products the saved rule reaches in the shared window, under their count. Its second, Check
     * again, does the stored reach check the form's card shows (the comparison with the other rules, the products its
     * scope leaves out), and its third, Try on a product, opens the popup (the layout discount.try) that asks whether
     * the saved rule lowers one product's price now and why not; both for a user who may edit discounts, as their
     * actions ask. A user who may not gets the list alone, in the same one dropdown.
     *
     * @param bool $canCheck Whether the user may ask for the check.
     *
     * @since  2.3.0
     */
    private function addReachButton(bool $canCheck): void
    {
        $menu = ReachButton::add(toolbar: $this->htmlDocument()->getToolbar(), kind: Reach::DISCOUNT, id: (int) $this->item->id);

        if ($canCheck) {
            $menu->basicButton('reach-check', 'COM_ALFA_DISCOUNT_REACH_CHECK_AGAIN')
                ->icon('icon-refresh')
                ->attributes(['data-discount-reach-ask' => '']);
            $menu->basicButton('reach-trial', 'COM_ALFA_DISCOUNT_TRIAL')
                ->icon('icon-eye')
                ->attributes(['data-bs-toggle' => 'modal', 'data-bs-target' => '#' . self::TRIAL_POPUP]);
            $this->tryOn = true;
        }
    }
}
