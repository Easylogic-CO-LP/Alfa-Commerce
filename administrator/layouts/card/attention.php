<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * What the shop needs a decision about: one tile per finding, every finding on the
 * table, in the tiles' order (AttentionStrip: core's and the plugins' tiles alike).
 *
 * EVERY TILE HAS ONE SHAPE: what kind of trouble it is (the eyebrow), how much (the
 * figure; none when a failure is all there is to tell), what that means (one sentence),
 * at most a few lines of detail (the kinds of a finding, each a link of its own, with
 * "and N more" leading to the page that lists them all), when its data was taken (its
 * stored result's state: checked how long ago, running, failed), and its foot: Check
 * again first (a form posting to the task named, with the form token and the page to
 * return to; none while its check runs), then where to go and deal with it (the verb,
 * with its arrow), last and in the same place on every tile. A tile with neither lines
 * nor an action is the link as a whole and lands on the list ALREADY NARROWED to the
 * finding; any other tile is a block whose lines, action and verb are its own controls,
 * never an anchor around them. A tile whose url its reader blanked (the viewer may not
 * open the target) has no verb. The tint is the weight: red, amber, blue. The strip is
 * one even grid of equal tiles (charts.css): no tile spans a row, so none leaves a hole
 * beside it.
 * The strip carries its number of tiles (data-tiles) and the counts a row may hold that
 * keep its rows balanced (data-columns, AttentionColumns::choices()); the stylesheet
 * shows the most of these that fit the strip's width.
 *
 * IT RENDERS NOTHING WHEN THERE IS NOTHING WRONG. Its provider returns an empty array
 * once every signal is quiet, and an empty return here is what the registry reads as
 * "no card", so the card removes itself rather than reporting daily that all is well.
 *
 * @var array $displayData One resolved card. data:
 *   ['rows' => [['tile', 'severity', 'kind', 'value', 'text', 'go', 'url', 'lines' => [['text', 'url']], 'when', 'action' => ['url', 'label', 'return']]]]
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Card\AttentionColumns;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

$data = (array) ($displayData['data'] ?? []);
$rows = (array) ($data['rows'] ?? []);

if ($rows === []) {
    return;
}

$e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<span class="dash-card-head">
    <span class="dash-card-title"><?php echo Text::_($displayData['title']); ?></span>
    <span class="dash-card-sub"><?php echo $e(Text::plural('COM_ALFA_DASHCARD_ATTENTION_COUNT', \count($rows))); ?></span>
</span>

<?php // The number of tiles, and the counts a row may hold that keep the rows balanced for it: the stylesheet shows the
      // most of these that fit the strip's width (charts.css), for any number of tiles. ?>
<div class="attention" data-tiles="<?php echo \count($rows); ?>" data-columns="<?php echo implode(' ', AttentionColumns::choices(tiles: \count($rows))); ?>">
    <?php foreach ($rows as $row) : ?>
        <?php
        $row = (array) $row;
        $url = (string) ($row['url'] ?? '');
        $lines = array_values(array_filter((array) ($row['lines'] ?? []), static fn ($line): bool => \is_array($line) && (string) ($line['text'] ?? '') !== ''));
        $action = (array) ($row['action'] ?? []);
        $action = (string) ($action['url'] ?? '') !== '' ? $action : [];
        $when = (string) ($row['when'] ?? '');
        // A tile with lines or an action holds controls of its own, so it is a block and its verb is a link; any other
        // tile is the link.
        $tag = $lines === [] && $action === [] && $url !== '' ? 'a' : 'div';
        ?>
        <<?php echo $tag; ?> class="attention-tile" data-severity="<?php echo $e((string) ($row['severity'] ?? 'warning')); ?>" data-tile="<?php echo $e((string) ($row['tile'] ?? '')); ?>"<?php if ($tag === 'a') : ?> href="<?php echo $e($url); ?>"<?php endif; ?>>
            <span class="attention-kind"><?php echo $e((string) ($row['kind'] ?? '')); ?></span>
            <span class="attention-figure"><?php echo $e((string) ($row['value'] ?? '')); ?></span>
            <?php if ((string) ($row['text'] ?? '') !== '') : ?>
                <span class="attention-text"><?php echo $e((string) $row['text']); ?></span>
            <?php endif; ?>
            <?php if ($lines !== []) : ?>
                <ul class="attention-lines">
                    <?php foreach ($lines as $line) : ?>
                        <li>
                            <?php if ((string) ($line['url'] ?? '') !== '') : ?>
                                <a href="<?php echo $e((string) $line['url']); ?>"><?php echo $e((string) $line['text']); ?></a>
                            <?php else : ?>
                                <?php echo $e((string) $line['text']); ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($when !== '' || $action !== [] || $url !== '') : ?>
                <?php // At the bottom of every tile: when its data was taken, then Check again, then the verb. ?>
                <div class="attention-foot">
                    <?php if ($when !== '') : ?>
                        <span class="attention-when"><?php echo $e($when); ?></span>
                    <?php endif; ?>
                    <?php if ($action !== []) : ?>
                        <form method="post" action="<?php echo $e((string) $action['url']); ?>" class="attention-action">
                            <input type="hidden" name="<?php echo Session::getFormToken(); ?>" value="1">
                            <?php if ((string) ($action['return'] ?? '') !== '') : ?>
                                <input type="hidden" name="return" value="<?php echo $e((string) $action['return']); ?>">
                            <?php endif; ?>
                            <button type="submit" class="attention-recheck"><?php echo $e((string) ($action['label'] ?? '')); ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($url !== '' && $tag === 'a') : ?>
                        <span class="attention-go"><?php echo $e((string) ($row['go'] ?? '')); ?></span>
                    <?php elseif ($url !== '') : ?>
                        <a class="attention-go" href="<?php echo $e($url); ?>"><?php echo $e((string) ($row['go'] ?? '')); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </<?php echo $tag; ?>>
    <?php endforeach; ?>
</div>
