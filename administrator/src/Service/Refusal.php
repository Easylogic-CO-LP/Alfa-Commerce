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
 * not see, 500 for a write that failed). A service returns its refusals; the administrator's screens show the sentence,
 * the REST API answers the status with the sentence and the pointer. A refusal that waits for a confirmation carries
 * how the request confirms it (force=1), which an API answer says last.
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
     * Nothing stands in the way and the request is right: the write failed. Nothing of it is kept, its sentence is
     * plain, and its reason is in the log.
     *
     * @since  3.0.0
     */
    public const FAILED = 500;

    /**
     * The markup a sentence written for a page may hold: a link to a screen of the component (an order it names), and
     * the end of a line. Anything else in it is words.
     *
     * @since  3.0.0
     */
    private const MARKUP = '~(<a href="index\.php\?option=com_alfa&amp;[^"<>]*"(?: target="_blank")?(?: rel="noopener")?>|</a>|<br\s*/?>)~';

    /**
     * @param string $code The stable code (taken, reserved_floor).
     * @param string $sentence What staff and the API client read: plain text, a name in it as it was typed. A page
     *                         prints {@see self::markup()}; a sentence written for a page comes in by
     *                         {@see self::fromMarkup()}.
     * @param string $pointer Where in the request: a JSON pointer, or empty for the request as a whole.
     * @param int $status The HTTP status an API answers it with.
     * @param string $confirm How the request confirms what the refusal waits for (Send the change again with force=1 to
     *                        confirm.); empty for a refusal no confirmation lifts.
     * @param string|null $page The sentence as a page prints it, when it was written for one
     *                          ({@see self::fromMarkup()}); null for the sentence escaped.
     *
     * @since  3.0.0
     */
    public function __construct(
        public readonly string $code,
        public readonly string $sentence,
        public readonly string $pointer = '',
        public readonly int $status = self::INVALID,
        public readonly string $confirm = '',
        private readonly ?string $page = null,
    ) {
    }

    /**
     * A refusal whose sentence was written for a page, its names escaped and the orders it names linked: the page keeps
     * the links ({@see self::markup()}), the sentence is the words alone, the names in them as they were typed.
     *
     * The markup is read first, while a name's own angle brackets are still codes, and the codes after it, so a name
     * such as "5 < 6" or "<b>" arrives whole. What is not the component's own markup is words and is printed escaped,
     * so a sentence that came here as plain text makes no element of a page either.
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
        $sentence = '';
        $page = '';

        // Words and the markup between them, in turn.
        foreach (preg_split(self::MARKUP, $markup, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$markup] as $index => $part) {
            if ($index % 2 === 1) {
                $sentence .= str_starts_with($part, '<br') ? ' ' : '';
                $page .= $part;

                continue;
            }

            $words = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $sentence .= $words;
            $page .= htmlspecialchars($words, ENT_QUOTES, 'UTF-8');
        }

        return new self(code: $code, sentence: $sentence, pointer: $pointer, status: $status, page: $page);
    }

    /**
     * The sentence as a page prints it: escaped once, so a name in it is read as it was typed, with the links a
     * sentence written for a page has. Joomla shows its messages as markup.
     *
     * @since  3.0.0
     */
    public function markup(): string
    {
        return $this->page ?? htmlspecialchars($this->sentence, ENT_QUOTES, 'UTF-8');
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
        return new self(code: $this->code, sentence: $this->sentence, pointer: $pointer, status: $this->status, confirm: $this->confirm, page: $this->page);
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
