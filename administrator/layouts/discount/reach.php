<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The reach check card of a saved discount rule, in the form's side column: the check last done and stored, with its
 * moment (discount.reach_counts), or a line that says it was not done yet. The form's Reach button does it again from
 * its menu (Check again), which asks the rule's own action (task=discount.reach): a small check is done at once, a
 * large one by the rule's job, which the card follows ("being worked out") until the stored check arrives. The check
 * is of the rule as last saved. The answer's markup is rendered on the server. The products the rule reaches are not
 * here: the Reach button lists them live. Read only.
 *
 * @var array $displayData
 *   - int        $id     The saved rule.
 *   - array|null $stored The check as last stored, or null.
 *   - string     $url    The action's address.
 *   - string     $token  The form token's name.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$stored = \is_array($displayData['stored'] ?? null) ? $displayData['stored'] : null;
// com_alfa's asset registry, read here too: a page of another component, or a raw AJAX render, has not read it.
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_alfa');
$assets->useScript('com_alfa.admin.discount-reach');
?>
<fieldset class="adminform" id="discount-reach" data-discount-reach data-id="<?php echo (int) $displayData['id']; ?>" data-url="<?php echo $e((string) $displayData['url']); ?>"
    data-token="<?php echo $e((string) $displayData['token']); ?>" data-failed="<?php echo $e(Text::_('COM_ALFA_DISCOUNT_REACH_FAILED')); ?>"
    data-checking="<?php echo $e(Text::_('COM_ALFA_DISCOUNT_REACH_CHECKING')); ?>" data-working="<?php echo $e(Text::_('COM_ALFA_DISCOUNT_REACH_WORKING')); ?>">
    <legend><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_CHECK'); ?></legend>
    <div data-reach-body>
        <?php if ($stored !== null) : ?>
            <?php echo LayoutHelper::render('discount.reach_counts', ['reach' => $stored], null, ['component' => 'com_alfa', 'client' => 1]); ?>
        <?php else : ?>
            <p class="small text-muted mb-2"><?php echo Text::_('COM_ALFA_DISCOUNT_REACH_CHECK_DESC'); ?></p>
        <?php endif; ?>
    </div>
    <p class="small text-muted mb-0" data-reach-working hidden></p>
</fieldset>
