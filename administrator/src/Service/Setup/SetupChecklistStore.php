<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Setup;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Throwable;

/**
 * The stored result of the store-setup checklist: every step as its job last judged it ({@see StoredResult}), one row
 * a step, as language keys, so one result serves every administrator language. The setup card, the Dashboard's title
 * tick, the `alfa.setup` notification and every administrator page read it (SetupHelper::status()); none of them runs
 * a step. The steps the merchant ignored are applied when it is read, so ignoring a step changes nothing kept.
 *
 * Out of date: a save that can change a step's answer marks it with one write and owes a run of the job; a product save
 * owes it a few minutes later, so a burst of product saves is judged by one run.
 *
 * @since  2.3.0
 */
final class SetupChecklistStore extends StoredResult
{
    /**
     * The one section: the steps.
     *
     * @since  2.3.0
     */
    public const SECTION = 'checks';

    /**
     * The minutes a product save waits before the run it owes, so a burst of saves is judged once.
     *
     * @since  2.3.0
     */
    public const PRODUCT_SAVE_MINUTES = 5;

    public static function key(): string
    {
        return 'setup_checklist';
    }

    public static function handler(): string
    {
        return SetupChecklistJob::NAME;
    }

    public static function sections(): array
    {
        return [self::SECTION];
    }

    /**
     * What there is to act on: the required steps not done, which no ignore takes away.
     *
     * @param array $summary A stored summary.
     *
     * @return array<string, int>
     *
     * @since  2.3.0
     */
    public static function counts(array $summary): array
    {
        $missing = (int) ($summary['required_missing'] ?? 0);

        return $missing > 0 ? ['required_missing' => $missing] : [];
    }

    /**
     * A change that can change a step's answer: the result marked out of date and a run owed, once the transaction it
     * is written in has committed. Logged, never the caller's failure.
     *
     * @param int $minutes Not before this many minutes; 0 for now.
     * @param DatabaseDriver|null $db The connection the change is written on; the site's when omitted.
     *
     * @since  2.3.0
     */
    public static function changed(int $minutes = 0, ?DatabaseDriver $db = null): void
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');

        PostCommit::defer(db: $db, label: 'the setup checklist owed again', work: static function () use ($db, $minutes): void {
            try {
                self::markStale(db: $db);
                self::owe(minutes: $minutes);
            } catch (Throwable $e) {
                Log::add('Setup checklist: the change could not be marked: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.setup');
            }
        });
    }
}
