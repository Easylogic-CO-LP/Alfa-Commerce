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

/**
 * A service's refusal, thrown to the screen or the REST route that asked: the screen shows its sentence (the message),
 * the REST API answers its status with the sentence at its pointer ({@see Refusal}). Nothing was done.
 *
 * @since  2.3.0
 */
final class RefusedException extends RuntimeException
{
    /**
     * @param Refusal $refusal The refusal.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly Refusal $refusal)
    {
        parent::__construct($refusal->sentence, $refusal->status);
    }

    /**
     * A refusal of the request itself (422), at its pointer.
     *
     * @param string $code The stable code.
     * @param string $sentence What staff and the API client read.
     * @param string $pointer The JSON pointer of the value, or empty.
     *
     * @since  2.3.0
     */
    public static function invalid(string $code, string $sentence, string $pointer = ''): self
    {
        return new self(new Refusal(code: $code, sentence: $sentence, pointer: $pointer, status: Refusal::INVALID));
    }

    /**
     * A refusal of a record the request names that is not there (404), said in its own words: which record, or why it
     * is gone.
     *
     * @param string $code The stable code.
     * @param string $sentence What staff and the API client read.
     * @param string $pointer The JSON pointer of the value, or empty.
     *
     * @since  2.3.0
     */
    public static function notFound(string $code, string $sentence, string $pointer = ''): self
    {
        return new self(new Refusal(code: $code, sentence: $sentence, pointer: $pointer, status: Refusal::NOT_FOUND));
    }

    /**
     * A refusal the shop's data stands behind (409).
     *
     * @param string $code The stable code.
     * @param string $sentence What staff and the API client read.
     * @param string $pointer The JSON pointer of the value, or empty.
     *
     * @since  2.3.0
     */
    public static function conflict(string $code, string $sentence, string $pointer = ''): self
    {
        return new self(new Refusal(code: $code, sentence: $sentence, pointer: $pointer, status: Refusal::CONFLICT));
    }
}
