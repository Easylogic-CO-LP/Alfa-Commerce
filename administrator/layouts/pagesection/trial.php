<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The answer of a page section's Try on a product (the task pagesection.trial, SectionTrial): whether the product's
 * page, in the language tried, shows the section to the visitor and every reason it does not; and, only when it shows
 * it, the section as it stands there (its title and its body as the page draws the shop's variables), each method its
 * text names with whether the page shows it and why not, and what the administrator does not draw. A section the page
 * does not show has nothing under its reasons. Whatever its placement, the answer gives the section's code and the call
 * for a template override, each selected whole by a click so it can be copied: the code prints the section where a
 * product's text writes it. A section placed Not shown automatically is placed by no page: the answer says whether it
 * applies to the product and that it is not placed by itself.
 * Overridable as html/layouts/com_alfa/pagesection/trial.php.
 *
 * @var array{product: string, visitor: string, language: string, opened: bool, shown: bool, reasons: list<string>, title: string, body: string, methods: list<array{kind: string, name: string, shown: bool, reasons: list<string>}>, notes: list<string>, code: array{id: int, code: string, call: string}, manual: bool} $displayData
 *      product  The product's name.
 *      visitor  The visitor: Not logged in, or the user group's name.
 *      language The language tried, the editor tab's, named for the administrator (Αγγλικά (English) on a Greek
 *               screen): Language: Αγγλικά (English).
 *      opened   Whether the visitor can open the product's page at all.
 *      shown    Whether the page shows the section to him.
 *      reasons  Why not, each in a sentence; empty when it is shown.
 *      title    The section's title on the page; '' when it is not shown.
 *      body     Its body as the page draws the shop's variables, HTML; '' when it is not shown.
 *      methods  The methods its text names: kind (payment or shipment), name, shown, reasons; none when it is not shown.
 *      notes    What the administrator does not draw, a product's own text in the section's place, each code of the
 *               section a text of the product writes, and each section's code that prints nothing and why; none when
 *               it is not shown.
 *      code     The section's ID (0 before its first save), its code, {asection 164}, and the call for a template
 *               override; code and call '' before the first save.
 *      manual   Whether the section is placed Not shown automatically.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$who = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_WHO', $esc($displayData['product']), $esc($displayData['visitor']));
$manual = (bool) $displayData['manual'];
$code = $displayData['code'];
$copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
?>
<div class="alert <?php echo $displayData['shown'] ? 'alert-success' : 'alert-warning'; ?> small mb-2">
    <p class="mb-1"><strong><?php echo Text::_(match (true) {
        !$displayData['opened'] => 'COM_ALFA_PAGESECTION_TRIAL_NOT_OPENED',
        $manual && $displayData['shown'] => 'COM_ALFA_PAGESECTION_TRIAL_APPLIES',
        $manual => 'COM_ALFA_PAGESECTION_TRIAL_NOT_APPLIES',
        $displayData['shown'] => 'COM_ALFA_PAGESECTION_TRIAL_SHOWN',
        default => 'COM_ALFA_PAGESECTION_TRIAL_NOT_SHOWN',
    }); ?></strong></p>
    <p class="mb-1"><?php echo (int) $code['id'] > 0
        ? Text::sprintf($manual ? 'COM_ALFA_PAGESECTION_TRIAL_MANUAL' : 'COM_ALFA_PAGESECTION_TRIAL_CODE', $copyable($code['code']), $copyable($code['call']))
        : Text::_($manual ? 'COM_ALFA_PAGESECTION_TRIAL_MANUAL_NEW' : 'COM_ALFA_PAGESECTION_TRIAL_CODE_NEW'); ?></p>
    <p class="mb-1"><?php echo $who; ?></p>
    <p class="mb-1"><?php echo Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_LANGUAGE_IS', $esc($displayData['language'])); ?></p>
    <?php if ($displayData['reasons'] !== []) : ?>
        <ul class="mb-0 ps-3">
            <?php foreach ($displayData['reasons'] as $reason) : ?>
                <li><?php echo $esc($reason); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php if ($displayData['shown']) : ?>
    <div class="card card-body small mb-2">
        <?php if ($displayData['title'] !== '') : ?>
            <h4 class="h6"><?php echo $esc($displayData['title']); ?></h4>
        <?php endif; ?>
        <div><?php echo $displayData['body']; ?></div>
    </div>
<?php endif; ?>

<?php if ($displayData['methods'] !== []) : ?>
    <ul class="list-unstyled small mb-2">
        <?php foreach ($displayData['methods'] as $method) : ?>
            <li class="mb-1">
                <span class="icon-<?php echo $method['shown'] ? 'check text-success' : 'times text-danger'; ?>" aria-hidden="true"></span>
                <?php echo Text::sprintf($method['kind'] === 'shipment' ? 'COM_ALFA_PAGESECTION_TRIAL_METHOD_SHIPMENT' : 'COM_ALFA_PAGESECTION_TRIAL_METHOD_PAYMENT', $esc($method['name'])); ?>:
                <?php echo Text::_($method['shown'] ? 'COM_ALFA_PAGESECTION_TRIAL_METHOD_SHOWN' : 'COM_ALFA_PAGESECTION_TRIAL_METHOD_LEFT_OUT'); ?>
                <?php if ($method['reasons'] !== []) : ?>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($method['reasons'] as $reason) : ?>
                            <li><?php echo $esc($reason); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php foreach ($displayData['notes'] as $note) : ?>
    <p class="small text-muted mb-1"><?php echo $esc($note); ?></p>
<?php endforeach; ?>
