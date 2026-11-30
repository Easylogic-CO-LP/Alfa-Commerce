<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Card;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use InvalidArgumentException;

/**
 * One tile of the Dashboard's attention strip, declared by whoever owns what it shows through the card event
 * ({@see \Alfa\Component\Alfa\Administrator\Event\Card\CollectCardsEvent::attention()}): core's tiles the same way as
 * a plugin's. Every tile has one shape: what kind of trouble it is, a figure, one sentence, at most three lines of
 * detail, when its data was taken, Check again, and its main link.
 *
 * Declared once: the stored result it reads (reads()), whose state is its "Checked ..." line and whose job its Check
 * again runs, as the Dashboard's Update all does for every tile; who sees it (when()); its place among the tiles
 * (ordering(), ascending; tiles of the same place by contributor, then id); and how it reads the result (shows()).
 * shows() is handed the tile and the result's status (StoredResult::status(): state, summary, failure) and fills the
 * tile with kind(), figure(), sentence(), line() and link(); a tile it gives no kind is not drawn, which is how a result
 * with nothing to act on stays off the strip.
 *
 *     $event->attention('alfa.example', 'lowstock')
 *         ->reads(new LowStockResult())
 *         ->ordering(950)
 *         ->when(static fn (): bool => AlfaHelper::can(section: 'items', action: 'view'))
 *         ->shows(static function (AttentionTile $tile, array $status): void {
 *             $low = LowStockResult::counts(summary: (array) ($status['summary'] ?? []))['low'] ?? 0;
 *
 *             if ($low > 0) {
 *                 $tile->kind(Text::_('PLG_ALFA_EXAMPLE_TILE'))->figure((string) $low)->sentence(...)->link(...);
 *             }
 *         });
 *
 * Bounded: the strip reads each stored result's status once a request, for all the tiles that read it, and shows()
 * reads nothing else. A tile whose shows() or when() throws is left out and logged; the strip is drawn without it.
 *
 * @api HOOK: a tile of the Dashboard's attention strip, declared in onAlfaCollectCards.
 *
 * @since  2.3.0
 */
final class AttentionTile
{
    /**
     * Where a tile lands that names no place: after core's tiles, whose places run from 100 to 1100.
     *
     * @since  2.3.0
     */
    public const ORDERING_DEFAULT = 5000;

    /**
     * The weights a tile may have, as its tint: red, amber, blue.
     *
     * @since  2.3.0
     */
    public const SEVERITIES = ['danger', 'warning', 'info'];

    /**
     * @since  2.3.0
     */
    private ?StoredResult $result = null;

    /**
     * @var callable|null fn(): bool
     *
     * @since  2.3.0
     */
    private $visibility = null;

    /**
     * @var callable|null fn(AttentionTile $tile, array $status): void
     *
     * @since  2.3.0
     */
    private $content = null;

    /**
     * @since  2.3.0
     */
    private int $ordering = self::ORDERING_DEFAULT;

    /**
     * @since  2.3.0
     */
    private string $severity = 'warning';

    /**
     * @since  2.3.0
     */
    private string $kind = '';

    /**
     * @since  2.3.0
     */
    private string $figure = '';

    /**
     * @since  2.3.0
     */
    private string $sentence = '';

    /**
     * @var list<array{text: string, url: string}>
     *
     * @since  2.3.0
     */
    private array $lines = [];

    /**
     * @since  2.3.0
     */
    private string $go = '';

    /**
     * @since  2.3.0
     */
    private string $url = '';

    /**
     * @param string $owner The contributing plugin, group.element (core's tiles: core.com_alfa).
     * @param string $id Stable id, unique within the contributor.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly string $owner, public readonly string $id)
    {
    }

    /**
     * The stored result the tile reads: its state is the tile's "Checked ..." line, and its job is what the tile's Check
     * again and the Dashboard's Update all run.
     *
     * @param StoredResult $result The result.
     *
     * @since  2.3.0
     */
    public function reads(StoredResult $result): static
    {
        $this->result = $result;

        return $this;
    }

    /**
     * Who sees the tile: false hides it from this viewer, who then has no Check again of it either.
     *
     * @param callable $visible fn(): bool
     *
     * @since  2.3.0
     */
    public function when(callable $visible): static
    {
        $this->visibility = $visible;

        return $this;
    }

    /**
     * The tile's place among the tiles, ascending. Core's run from 100 to 1100 in hundreds
     * ({@see \Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider::TILES}); a number between two of them
     * places a tile between them.
     *
     * @param int $ordering The place.
     *
     * @since  2.3.0
     */
    public function ordering(int $ordering): static
    {
        $this->ordering = $ordering;

        return $this;
    }

    /**
     * How the tile reads its result: fn(AttentionTile $tile, array $status): void, filling the tile from the status
     * (StoredResult::status()) alone; a tile left without a kind is not drawn.
     *
     * @param callable $content The reader.
     *
     * @since  2.3.0
     */
    public function shows(callable $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Its weight, as its tint: danger (red), warning (amber, the default) or info (blue).
     *
     * @param string $severity danger, warning or info.
     *
     * @throws InvalidArgumentException For any other weight.
     *
     * @since  2.3.0
     */
    public function severity(string $severity): static
    {
        if (!\in_array($severity, self::SEVERITIES, true)) {
            throw new InvalidArgumentException('A tile is danger, warning or info (given: ' . $severity . ').');
        }

        $this->severity = $severity;

        return $this;
    }

    /**
     * What kind of trouble it is, in a few words: the line above the figure. A tile without it is not drawn.
     *
     * @param string $kind Plain text, already in the reader's language.
     *
     * @since  2.3.0
     */
    public function kind(string $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    /**
     * How much: the figure, as the reader reads numbers (StatsCards::count() groups a count so).
     *
     * @param string $figure Plain text.
     *
     * @since  2.3.0
     */
    public function figure(string $figure): static
    {
        $this->figure = $figure;

        return $this;
    }

    /**
     * What the figure means, in one sentence.
     *
     * @param string $sentence Plain text.
     *
     * @since  2.3.0
     */
    public function sentence(string $sentence): static
    {
        $this->sentence = $sentence;

        return $this;
    }

    /**
     * One line of detail, the largest first: the strip shows three and "and N more", leading to the tile's link.
     *
     * @param string $text Plain text.
     * @param string $url Where the line leads, routed; '' for none.
     *
     * @since  2.3.0
     */
    public function line(string $text, string $url = ''): static
    {
        if ($text !== '') {
            $this->lines[] = ['text' => $text, 'url' => $url];
        }

        return $this;
    }

    /**
     * Where to go and deal with it: the tile's main link, last in its foot with an arrow.
     *
     * @param string $label The verb, plain text.
     * @param string $url Routed; '' leaves the tile without a link (a viewer who may not open the page).
     *
     * @since  2.3.0
     */
    public function link(string $label, string $url): static
    {
        $this->go = $label;
        $this->url = $url;

        return $this;
    }

    /**
     * The tile's owner and id, owner:id, as the Dashboard's Check again names it.
     *
     * @since  2.3.0
     */
    public function key(): string
    {
        return $this->owner . ':' . $this->id;
    }

    /**
     * The stored result it reads, or null before reads().
     *
     * @since  2.3.0
     */
    public function result(): ?StoredResult
    {
        return $this->result;
    }

    /**
     * Its place among the tiles.
     *
     * @since  2.3.0
     */
    public function place(): int
    {
        return $this->ordering;
    }

    /**
     * Whether it says what it reads and how: a tile without both is never drawn.
     *
     * @since  2.3.0
     */
    public function isValid(): bool
    {
        return $this->result !== null && $this->content !== null;
    }

    /**
     * Whether this viewer sees it. A throwing when() is the caller's to catch: the strip leaves the tile out, logged.
     *
     * @since  2.3.0
     */
    public function isVisible(): bool
    {
        return $this->visibility === null || (bool) ($this->visibility)();
    }

    /**
     * The tile read from its result's status, as the strip draws it: null when shows() gave it no kind. Read on a copy,
     * so the declaration stays as it was declared. A throwing shows() is the caller's to catch.
     *
     * @param array $status The result's status (StoredResult::status()).
     *
     * @return array{severity: string, kind: string, value: string, text: string, lines: list<array{text: string, url: string}>, go: string, url: string}|null
     *
     * @since  2.3.0
     */
    public function resolve(array $status): ?array
    {
        if ($this->content === null) {
            return null;
        }

        $tile = clone $this;
        ($this->content)($tile, $status);

        if ($tile->kind === '') {
            return null;
        }

        return [
            'severity' => $tile->severity,
            'kind' => $tile->kind,
            'value' => $tile->figure,
            'text' => $tile->sentence,
            'lines' => $tile->lines,
            'go' => $tile->go,
            'url' => $tile->url,
        ];
    }
}
