<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use RuntimeException;
use Throwable;

/**
 * A failure in the words of the service it happened in: the message is a plain sentence, with nothing of the database's
 * or the server's in it, that says what was left done where the service knows it. Whoever throws it, or sets it as a
 * model's error, has written the reason to the log. The REST API answers it 500 with the sentence; a refusal is a
 * {@see RefusedException}.
 *
 * @since  3.0.0
 */
final class FailedException extends RuntimeException
{
    /**
     * @param string $sentence What staff and the API client read.
     * @param Throwable|null $previous What failed.
     *
     * @since  3.0.0
     */
    public function __construct(string $sentence, ?Throwable $previous = null)
    {
        parent::__construct($sentence, 0, $previous);
    }
}
