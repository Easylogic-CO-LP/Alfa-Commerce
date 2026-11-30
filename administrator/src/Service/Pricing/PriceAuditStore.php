<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceAuditJob;

/**
 * The stored result of the price check: what its job last found ({@see StoredResult}), the only thing the price check
 * page, the dashboard tile and the bell read. The summary holds the moment the check read at, the context, the options,
 * the engine's count, each section's count and the index counters; each section's finding rows are kept compact, the
 * products named only when a page of them is shown.
 *
 * A price row, a discount or a tax saved marks the result out of date with one write (the moment of the change).
 *
 * @since  2.3.0
 */
final class PriceAuditStore extends StoredResult
{
    /** @since 2.3.0 */
    public const META_SUMMARY = 'price_audit.result';

    /** The prefix of a section's kept rows: the section's key and the piece complete it. @since 2.3.0 */
    public const META_ROWS = 'price_audit.rows.';

    /** @since 2.3.0 */
    public const META_STALE = 'price_audit.stale';

    public static function key(): string
    {
        return 'price_audit';
    }

    public static function handler(): string
    {
        return PriceAuditJob::NAME;
    }

    public static function sections(): array
    {
        return PriceAudit::SECTIONS;
    }

    public static function counts(array $summary): array
    {
        return PriceAudit::counts(summary: $summary);
    }
}
