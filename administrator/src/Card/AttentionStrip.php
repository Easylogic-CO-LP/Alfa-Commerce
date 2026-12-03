<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Card;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Throwable;

/**
 * The Dashboard's attention strip read from its tiles ({@see AttentionTile}), core's and the plugins' alike: the tiles
 * this viewer may see, in their order, each read from its stored result's status, with the line that says when its
 * data was taken and its Check again. What the strip reads is bounded: one status a stored result, however many tiles
 * read it. A tile that fails is left out and logged, never the strip.
 *
 * @since  2.3.0
 */
final class AttentionStrip
{
    /**
     * The most lines of detail a tile shows, a display limit: the largest, then "and N more" leading to the tile's link,
     * so every tile keeps one shape.
     *
     * @since  2.3.0
     */
    public const LINES = 3;

    /**
     * The address the strip's actions return to: the Dashboard.
     *
     * @since  2.3.0
     */
    public const PAGE = 'index.php?option=com_alfa&view=dashboard';

    /**
     * The tiles failed this request, by owner:id, so each is logged once.
     *
     * @var array<string, true>
     *
     * @since  2.3.0
     */
    private static array $logged = [];

    /**
     * The strip's rows for this viewer: each tile it may see whose result has something to act on, in the tiles' order,
     * with its "Checked ..." line and its Check again (Check now while its check waits for a start ahead; none while it
     * runs or is due: the line says so instead); empty when no tile shows, which the card reads as no card.
     *
     * @param list<AttentionTile> $tiles The tiles declared.
     *
     * @return array{rows?: list<array>}
     *
     * @since  2.3.0
     */
    public static function rows(array $tiles): array
    {
        $statuses = [];
        $rows = [];

        foreach (self::visible(tiles: $tiles) as $tile) {
            $result = $tile->result();
            $class = $result::class;

            try {
                $statuses[$class] ??= $result->status();
                $row = $tile->resolve(status: $statuses[$class]);
            } catch (Throwable $e) {
                self::failed(tile: $tile, e: $e);

                continue;
            }

            if ($row === null) {
                continue;
            }

            $status = $statuses[$class];
            // A check whose job waits for a start ahead can be started now: the same action joins the waiting job,
            // which makes it due now. One running, or due already, offers nothing.
            $waiting = StoredResult::startsAt(status: $status) !== null;
            $running = ($status['state'] ?? '') === StoredResult::STATE_RUNNING && !$waiting;
            $row['tile'] = $tile->key();
            $row['lines'] = self::firstLines(lines: $row['lines'], page: $row['url']);
            $row['when'] = self::when(status: $status);
            $row['action'] = $running ? [] : [
                'url' => Route::link('administrator', 'index.php?option=com_alfa&task=dashboard.recheck&tile=' . rawurlencode($tile->key()), false),
                'label' => Text::_($waiting ? 'COM_ALFA_STORED_CHECK_NOW' : 'COM_ALFA_STORED_RECHECK'),
                'return' => base64_encode(self::PAGE),
            ];
            $rows[] = $row;
        }

        return $rows === [] ? [] : ['rows' => $rows];
    }

    /**
     * The stored results the tiles this viewer may see read, one each, by class: what the Dashboard's Update all runs.
     *
     * @param list<AttentionTile> $tiles The tiles declared.
     *
     * @return array<class-string<StoredResult>, StoredResult>
     *
     * @since  2.3.0
     */
    public static function sources(array $tiles): array
    {
        $sources = [];

        foreach (self::visible(tiles: $tiles) as $tile) {
            $sources[$tile->result()::class] ??= $tile->result();
        }

        return $sources;
    }

    /**
     * The tile of an owner:id among those this viewer may see, or null.
     *
     * @param list<AttentionTile> $tiles The tiles declared.
     * @param string $key owner:id.
     *
     * @since  2.3.0
     */
    public static function find(array $tiles, string $key): ?AttentionTile
    {
        foreach (self::visible(tiles: $tiles) as $tile) {
            if ($tile->key() === $key) {
                return $tile;
            }
        }

        return null;
    }

    /**
     * When a tile's data was taken, in one line, from its result's status: checked how long ago and when, with the
     * changes since when it is out of date; a check running, with how far; the last check failed, with its reason in
     * short; or not checked yet.
     *
     * @param array $status The result's status (StoredResult::status()).
     *
     * @since  2.3.0
     */
    public static function when(array $status): string
    {
        $finished = (string) ($status['summary']['finished_at'] ?? '');

        return match ((string) ($status['state'] ?? '')) {
            StoredResult::STATE_RUNNING => self::runWords(status: $status),
            StoredResult::STATE_FAILED => Text::sprintf('COM_ALFA_STORED_STATE_FAILED', TaskDocument::shortError(error: (string) ($status['failure'] ?? ''))),
            StoredResult::STATE_STALE => Text::sprintf('COM_ALFA_STORED_CHECKED_CHANGED', StoredMoment::when(utc: $finished)),
            StoredResult::STATE_NEVER => Text::_('COM_ALFA_STORED_STATE_NEVER'),
            default => Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $finished)),
        };
    }

    /**
     * A tile's line while its check's job is on: waiting for its start, with when that is; waiting to be picked up; or
     * running, with how far. A job that waits is never said to run.
     *
     * @param array $status The result's status (StoredResult::status()).
     *
     * @since  2.3.0
     */
    private static function runWords(array $status): string
    {
        $startsAt = StoredResult::startsAt(status: $status);

        return match (true) {
            $startsAt !== null => Text::sprintf('COM_ALFA_STORED_STATE_WAITING_AT', StoredMoment::date(utc: $startsAt)),
            (string) ($status['job']['state'] ?? '') === Tasks::STATE_PENDING => Text::_('COM_ALFA_STORED_STATE_WAITING'),
            default => Text::sprintf('COM_ALFA_STORED_STATE_RUNNING_PERCENT', (int) ($status['job']['percent'] ?? 0)),
        };
    }

    /**
     * The tiles that complete their declaration and that this viewer sees, in their order: ascending place, then
     * contributor, then id. A tile whose when() throws is left out, logged.
     *
     * @param list<AttentionTile> $tiles The tiles declared.
     *
     * @return list<AttentionTile>
     *
     * @since  2.3.0
     */
    private static function visible(array $tiles): array
    {
        $shown = [];

        foreach ($tiles as $tile) {
            try {
                if ($tile->isValid() && $tile->isVisible()) {
                    $shown[] = $tile;
                }
            } catch (Throwable $e) {
                self::failed(tile: $tile, e: $e);
            }
        }

        usort($shown, static fn (AttentionTile $a, AttentionTile $b): int => [$a->place(), $a->owner, $a->id] <=> [$b->place(), $b->owner, $b->id]);

        return $shown;
    }

    /**
     * A tile's lines as every tile holds them: at most LINES, and "and N more" leading to the tile's link when there are
     * more, so one result's many kinds never make its tile another shape.
     *
     * @param list<array{text: string, url: string}> $lines The tile's lines, the largest first.
     * @param string $page Where every line is listed: the tile's link.
     *
     * @return list<array{text: string, url: string}>
     *
     * @since  2.3.0
     */
    private static function firstLines(array $lines, string $page): array
    {
        if (\count($lines) <= self::LINES) {
            return $lines;
        }

        return [
            ...\array_slice($lines, 0, self::LINES),
            ['text' => Text::plural('COM_ALFA_DASHCARD_ATTENTION_LINES_MORE', \count($lines) - self::LINES), 'url' => $page],
        ];
    }

    /**
     * A tile left out: said once a request, with its owner and what failed.
     *
     * @param AttentionTile $tile The tile.
     * @param Throwable $e What failed.
     *
     * @since  2.3.0
     */
    private static function failed(AttentionTile $tile, Throwable $e): void
    {
        if (isset(self::$logged[$tile->key()])) {
            return;
        }

        self::$logged[$tile->key()] = true;
        Log::add('Attention tile ' . $tile->key() . ' is left out: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa.cards');
    }
}
