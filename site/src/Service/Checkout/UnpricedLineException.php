<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Checkout;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A cart line that reached the order with no price: the placement is refused and nothing is written, never an order
 * line at nothing. The cart marks a line it cannot price unavailable and the placement's checks refuse it before the
 * order is begun; this is the same refusal for one that reaches the freeze all the same. The message names the line's
 * product and combination for the log; the shopper reads the unavailable line's sentence.
 *
 * @since  2.3.0
 */
final class UnpricedLineException extends RuntimeException
{
    /**
     * @param object $cartLine The cart line (CartItem wrapper): id_item, combination_id and its product as ->data.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly object $cartLine)
    {
        parent::__construct(sprintf(
            'A cart line reached the order with no price: product #%d, combination #%d. The placement is refused.',
            (int) ($cartLine->id_item ?? 0),
            (int) ($cartLine->combination_id ?? 0),
        ));
    }
}
