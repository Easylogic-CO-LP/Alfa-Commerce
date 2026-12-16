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
 * A failure in the words of the service or the model it happened in: a plain sentence, with nothing of the database's
 * or the server's in it, that says what was left done where that is known. Whoever throws it, or sets it as a model's
 * error, has written the reason to the log. The REST API answers it 500 with the sentence; the back office prints the
 * message, which may name the reason for staff. A refusal is a {@see RefusedException}.
 *
 * @since  3.0.0
 */
final class FailedException extends RuntimeException
{
    /**
     * @param string $sentence What the API client reads, plain text.
     * @param Throwable|null $previous What failed.
     * @param string|null $markup The message as a page prints it; null for the sentence.
     *
     * @since  3.0.0
     */
    public function __construct(public readonly string $sentence, ?Throwable $previous = null, ?string $markup = null)
    {
        parent::__construct($markup ?? $sentence, 0, $previous);
    }
}
