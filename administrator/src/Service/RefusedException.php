<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use RuntimeException;
use Throwable;

/**
 * A service's refusal, thrown to the screen or the REST route that asked: the message is its sentence, plain text, and
 * the REST API answers its status with the sentence at its pointer ({@see Refusal}). Nothing was done. Set as a model's
 * error ({@see self::ofModel()}) its message is the sentence as a page prints it.
 *
 * @since  3.0.0
 */
final class RefusedException extends RuntimeException
{
    /**
     * @param Refusal $refusal The refusal.
     * @param string|null $markup The message as a page prints it; null for the sentence, plain text.
     *
     * @since  3.0.0
     */
    public function __construct(public readonly Refusal $refusal, ?string $markup = null)
    {
        parent::__construct($markup ?? $refusal->sentence, $refusal->status);
    }

    /**
     * A refusal as a model's error. Joomla's controllers print a model's error as markup, so the message is the
     * sentence escaped once; the REST API reads the refusal itself, plain text, as of a
     * {@see \Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException}.
     *
     * @param Refusal $refusal The refusal.
     *
     * @since  3.0.0
     */
    public static function ofModel(Refusal $refusal): self
    {
        return new self(refusal: $refusal, markup: $refusal->markup());
    }

    /**
     * What a model's error says, as text, for an answer that shows text: a script's toast, the REST API, a log. A
     * model's error is written for a page (Joomla's controllers print it as markup): a refusal is read at its own
     * sentence, any other message at its words.
     *
     * @param mixed $error The model's error, as getError(null, false) or getErrors() gives it: a sentence, a failure or
     *                     false for none.
     *
     * @return string The text; empty when the model gave none.
     *
     * @since  3.0.0
     */
    public static function textOf(mixed $error): string
    {
        return match (true) {
            $error instanceof self => $error->refusal->sentence,
            $error instanceof DeleteRefusedException => $error->plain,
            $error instanceof FailedException => $error->sentence,
            $error instanceof Throwable => Refusal::fromMarkup(code: 'refused', markup: ErrorText::of($error))->sentence,
            default => Refusal::fromMarkup(code: 'refused', markup: \is_scalar($error) ? (string) $error : '')->sentence,
        };
    }

    /**
     * What a model's error says, for a page: a refusal as it was written for one, any other message with nothing of the
     * database's or the server's own in it ({@see ErrorText}).
     *
     * @param mixed $error The model's error, as getError(null, false) gives it: a sentence, a failure, false for none.
     *
     * @return string The sentence; empty when the model gave none.
     *
     * @since  3.0.0
     */
    public static function markupOf(mixed $error): string
    {
        return match (true) {
            $error instanceof self, $error instanceof DeleteRefusedException, $error instanceof FailedException => $error->getMessage(),
            $error instanceof Throwable => ErrorText::of($error),
            default => ErrorText::of(\is_scalar($error) ? (string) $error : ''),
        };
    }

    /**
     * A refusal of the request itself (422), at its pointer.
     *
     * @param string $code The stable code.
     * @param string $sentence What staff and the API client read.
     * @param string $pointer The JSON pointer of the value, or empty.
     *
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
     */
    public static function conflict(string $code, string $sentence, string $pointer = ''): self
    {
        return new self(new Refusal(code: $code, sentence: $sentence, pointer: $pointer, status: Refusal::CONFLICT));
    }
}
