<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Why a write was refused, as a value: a stable code, the sentence staff and API clients read, where in the request it
 * points (a JSON pointer, /lines/0/sku; empty for the request as a whole) and the HTTP status an API answers it with
 * (409 when the shop's data stands in the way, 422 when the request itself is wrong, 404 for a record the caller may
 * not see). A service returns its refusals; the administrator's screens show the sentence, the REST API answers the
 * status with the sentence and the pointer. A refusal that waits for a confirmation carries how the request confirms
 * it (force=1), which an API answer says last.
 *
 * @since  3.0.0
 */
final class Refusal
{
    /**
     * The shop's data stands in the way: a SKU in use, a figure below what is reserved.
     *
     * @since  3.0.0
     */
    public const CONFLICT = 409;

    /**
     * The request is wrong: a value missing, malformed or naming nothing.
     *
     * @since  3.0.0
     */
    public const INVALID = 422;

    /**
     * A record the caller may not see, or that does not exist.
     *
     * @since  3.0.0
     */
    public const NOT_FOUND = 404;

    /**
     * @param string $code The stable code (taken, reserved_floor).
     * @param string $sentence What staff and the API client read: plain text, a name in it as it was typed. A page
     *                         prints {@see self::markup()}; a sentence written for a page comes in by
     *                         {@see self::fromMarkup()}.
     * @param string $pointer Where in the request: a JSON pointer, or empty for the request as a whole.
     * @param int $status The HTTP status an API answers it with.
     * @param string $confirm How the request confirms what the refusal waits for (Send the change again with force=1 to
     *                        confirm.); empty for a refusal no confirmation lifts.
     *
     * @since  3.0.0
     */
    public function __construct(
        public readonly string $code,
        public readonly string $sentence,
        public readonly string $pointer = '',
        public readonly int $status = self::INVALID,
        public readonly string $confirm = '',
    ) {
    }

    /**
     * A refusal whose sentence was written for a page, its names escaped: the sentence is kept as plain text.
     *
     * @param string $code The stable code.
     * @param string $markup The sentence, its names escaped once.
     * @param string $pointer Where in the request: a JSON pointer, or empty for the request as a whole.
     * @param int $status The HTTP status an API answers it with.
     *
     * @since  3.0.0
     */
    public static function fromMarkup(string $code, string $markup, string $pointer = '', int $status = self::INVALID): self
    {
        return new self(code: $code, sentence: html_entity_decode($markup, ENT_QUOTES | ENT_HTML5, 'UTF-8'), pointer: $pointer, status: $status);
    }

    /**
     * The sentence as a page prints it: escaped once, so a name in it is read as it was typed. Joomla shows its
     * messages as markup.
     *
     * @since  3.0.0
     */
    public function markup(): string
    {
        return htmlspecialchars($this->sentence, ENT_QUOTES, 'UTF-8');
    }

    /**
     * The same refusal at another place in the request.
     *
     * @param string $pointer The JSON pointer.
     *
     * @since  3.0.0
     */
    public function at(string $pointer): self
    {
        return new self(code: $this->code, sentence: $this->sentence, pointer: $pointer, status: $this->status, confirm: $this->confirm);
    }

    /**
     * The sentence led by its place in the request, as an API answer reads it: "lines[1]: ...". The place leads once: a
     * sentence written to be read on its own already leads with it ("note: send text, or leave it out.", "quantity
     * must be a whole number of 1 or more"), and is not led again.
     *
     * @since  3.0.0
     */
    public function placed(): string
    {
        if ($this->pointer === '') {
            return $this->sentence;
        }

        $parts = explode('/', ltrim($this->pointer, '/'));
        $place = (string) array_shift($parts);

        foreach ($parts as $part) {
            $place .= ctype_digit($part) ? '[' . $part . ']' : '.' . $part;
        }

        $lead = $place . ': ';

        return str_starts_with($this->sentence, $lead) || str_starts_with($this->sentence, $place . ' ') ? $this->sentence : $lead . $this->sentence;
    }
}
