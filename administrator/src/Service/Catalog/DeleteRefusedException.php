<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use RuntimeException;

/**
 * A delete a model refused by its own rule, with the sentence that says why.
 *
 * Set as the model's error: the back office prints the message, and the REST
 * delete answers 409 with the plain sentence instead of a bare 500 or a 204
 * for a row that is still there.
 *
 * @since  2.0.0
 */
class DeleteRefusedException extends RuntimeException
{
    /**
     * The sentence as text, without the HTML escaping the message carries for
     * the back office, which prints messages as HTML.
     *
     * @since 2.0.0
     */
    public readonly string $plain;

    /**
     * @param string $message The sentence, safe to print as HTML.
     * @param string|null $plain The same sentence as text; null when the message holds no markup to escape.
     *
     * @since   2.0.0
     */
    public function __construct(string $message, ?string $plain = null)
    {
        parent::__construct($message);
        $this->plain = $plain ?? $message;
    }

    /**
     * A refusal whose sentence is plain text, which may carry a name of the shop's own: escaped once for the page.
     *
     * @param string $sentence The sentence, plain text.
     *
     * @since  3.0.0
     */
    public static function of(string $sentence): self
    {
        return new self(htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'), $sentence);
    }

    /**
     * A refusal in words written for a page by somebody else, plugins or a table: the page prints them as they came,
     * with nothing of the database's or the server's own in them. Several refusals are one, each said once.
     *
     * @param string ...$markup The words of each refusal, as a page prints them.
     *
     * @since  3.0.0
     */
    public static function inWords(string ...$markup): self
    {
        $words = implode(' ', array_filter(array_unique(array_map(ErrorText::of(...), array_values($markup))), static fn (string $said): bool => $said !== ''));

        return new self($words, Refusal::fromMarkup(code: 'refused', markup: $words)->sentence);
    }
}
