<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Prepare For Cart Event (onPrepareForCart)
 *
 * Dispatched by the cart add and the order-line editor for every field that takes
 * a composition and was sent one, AFTER validation and BEFORE the line is
 * written. The plugin "materialises" its payload for storage: it persists any
 * uploaded files (so the stored payload references PATHS, never a base64 blob)
 * and returns the trimmed, storable payload. A plugin refuses a composition via
 * setError(); a plugin that throws refuses it too.
 *
 * Implementing onPrepareForCart is how a field plugin declares that its field
 * takes a composition at all: a field whose plugin has no such method takes none,
 * and a composition posted for it is refused before anything is stored.
 *
 *   // Boot-direct (item-fields-only, never globally subscribed) -> type the param,
 *   // no instanceof guard needed.
 *   public function onPrepareForCart(PrepareForCartEvent $event): void
 *   {
 *       $payload = json_decode($event->getPayload(), true) ?: [];
 *       foreach ($event->getFiles() as $slot => $file) {
 *           $payload['images'][$slot] = $this->store($file);  // -> path
 *       }
 *       $event->setStoredPayload($payload);
 *       $event->setWords($payload['text']);               // what the customer chose, in words
 *   }
 *
 * The words are what the cart, the order's pages, its e-mails and its documents
 * print for the choice. A composition stored without them is printed by the
 * field's name alone: the shop never reads a payload.
 *
 * @since  2.0.0
 */

namespace Alfa\Component\Alfa\Administrator\Event\ItemFields;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\Concern\HasSelections;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Event\AbstractImmutableEvent;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

class PrepareForCartEvent extends AbstractImmutableEvent
{
    use HasSelections;

    /**
     * The customer's choice in words, by language tag.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private array $words = [];

    /**
     * The item being added to the cart.
     *
     * @since  2.0.0
     */
    public function getItem(): object
    {
        return $this->arguments['item'];
    }

    /**
     * The field definition row.
     *
     * @since  2.0.0
     */
    public function getField(): object
    {
        return $this->arguments['field'];
    }

    /**
     * The RAW full client payload for this field (untrusted): the composition to
     * be stored on the cart line, BEFORE files are turned into paths.
     *
     * @since  2.0.0
     */
    public function getPayload(): string
    {
        return (string) ($this->arguments['payload'] ?? '');
    }

    /**
     * Files uploaded for THIS field, normalised to slot => single-file array
     * (['name','type','tmp_name','error','size']). Empty when none were sent.
     *
     * @return array<int|string, array>
     *
     * @since  2.0.0
     */
    public function getFiles(): array
    {
        return (array) ($this->arguments['files'] ?? []);
    }

    /**
     * The per-item plugin config of this field.
     *
     * @since  2.0.0
     */
    public function getConfig(): Registry
    {
        return $this->arguments['config'] ?? new Registry();
    }

    /**
     * Reject the add with a buyer-facing message (hard failure).
     *
     * @param string $message Translated error message.
     *
     * @since  2.0.0
     */
    public function setError(string $message): void
    {
        $this->arguments['errorMessage'] = $message;
    }

    /**
     * @since  2.0.0
     */
    public function getError(): string
    {
        return $this->arguments['errorMessage'] ?? '';
    }

    /**
     * @since  2.0.0
     */
    public function isValid(): bool
    {
        return $this->getError() === '';
    }

    /**
     * Set the storable payload (files already turned into paths) persisted on the
     * cart line (#__alfa_cart_item_fields.payload).
     *
     * @param array|string $payload The data to persist (array is JSON-encoded).
     *
     * @since  2.0.0
     */
    public function setStoredPayload(array|string $payload): void
    {
        $this->arguments['storedPayloadResult'] = is_array($payload) ? json_encode($payload) : $payload;
    }

    /**
     * The payload to persist: the prepared one when set, else the raw payload
     * (a plain field that contributed nothing).
     *
     * @since  2.0.0
     */
    public function getStoredPayload(): string
    {
        return (string) ($this->arguments['storedPayloadResult'] ?? $this->getPayload());
    }

    /**
     * Say in words what the customer chose: plain text, kept with the cart's line and frozen with the order. One text
     * is the same in every language; a map gives one a language, as the catalogue's names are kept
     * (['en-GB' => '3 letters', 'el-GR' => '3 γράμματα']), and a language it does not hold reads the default
     * language's. The text is printed as it is, never as HTML. Calling it again replaces what was said.
     *
     * @param string|array<string, string> $words The text, or a text by language tag.
     *
     * @since  2.3.0
     */
    public function setWords(string|array $words): void
    {
        $this->words = [];

        foreach (\is_string($words) ? [MultilingualHelper::getDefaultLanguageTag() => $words] : $words as $language => $text) {
            if (trim((string) $text) !== '') {
                $this->words[MultilingualHelper::normaliseTag(tag: (string) $language)] = trim((string) $text);
            }
        }
    }

    /**
     * What the customer chose in words, by language tag (en_gb); empty when the plugin said nothing.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    public function getWords(): array
    {
        return $this->words;
    }
}
