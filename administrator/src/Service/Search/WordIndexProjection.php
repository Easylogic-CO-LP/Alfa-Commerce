<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Keeps the shop's word index ({@see WordIndex}) in step with the catalogue, a product at a time: registered with the
 * ProjectionManager beside the price index and the field values, so every save, publish, delete, batch change and
 * background rebuild that rebuilds a product's projections writes its words too, under the product's lock.
 *
 * A product's words are written in every content language from its search document, whatever its state, and stamped
 * with the index's current build. A product no longer in the shop loses its words. Taking a product out of the
 * catalogue (unpublish, trash, archive) changes none of its words: the storefront reads the state live, and the admin's
 * product list still finds it.
 *
 * @since  2.3.0
 */
final class WordIndexProjection implements ProjectionInterface
{
    /**
     * @since  2.3.0
     */
    private readonly DatabaseInterface $db;

    /**
     * @since  2.3.0
     */
    private readonly SearchDocumentBuilder $builder;

    /**
     * What the shop's search covers, read once per instance.
     *
     * @since  2.3.0
     */
    private ?SearchScope $scope = null;

    /**
     * The content languages, read once per instance.
     *
     * @var string[]|null
     *
     * @since  2.3.0
     */
    private ?array $languages = null;

    /**
     * @param DatabaseInterface|null $db Injected for testing; defaults to the container driver.
     * @param SearchDocumentBuilder|null $builder Injected for testing; defaults to a new builder.
     *
     * @since  2.3.0
     */
    public function __construct(?DatabaseInterface $db = null, ?SearchDocumentBuilder $builder = null)
    {
        $this->db = $db ?? Factory::getContainer()->get('DatabaseDriver');
        $this->builder = $builder ?? new SearchDocumentBuilder($this->db);
    }

    /**
     * @inheritDoc
     * @since  2.3.0
     */
    public function syncItem(int $itemId): void
    {
        $this->syncItems([$itemId]);
    }

    /**
     * @inheritDoc
     * @since  2.3.0
     */
    public function syncItems(array $itemIds): void
    {
        foreach (self::ids(itemIds: $itemIds) as $itemId) {
            try {
                $this->writeItem(itemId: $itemId);
            } catch (Throwable $e) {
                Log::add('[WordIndexProjection] The search words of product ' . $itemId . ' were not written: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.search');
            }
        }
    }

    /**
     * @inheritDoc
     * @since  2.3.0
     */
    public function syncItemsOrFail(array $itemIds): void
    {
        foreach (self::ids(itemIds: $itemIds) as $itemId) {
            $this->writeItem(itemId: $itemId);
        }
    }

    /**
     * @inheritDoc
     * @since  2.3.0
     */
    public function deleteForItem(int $itemId): void
    {
        $this->deleteForItems([$itemId]);
    }

    /**
     * The words of the products no longer in the shop removed; a product still there (unpublished, trashed, archived)
     * keeps its words.
     *
     * @param int[] $itemIds The products.
     *
     * @throws Throwable What the database met.
     *
     * @since  2.3.0
     */
    public function deleteForItems(array $itemIds): void
    {
        $itemIds = self::ids(itemIds: $itemIds);

        if ($itemIds === []) {
            return;
        }

        WordIndex::remove(itemIds: array_values(array_diff($itemIds, $this->existing(itemIds: $itemIds))));
    }

    /**
     * Write one product's words in every content language, or remove them when the product is no longer in the shop.
     *
     * @param int $itemId The product.
     *
     * @throws RuntimeException When the product is there and its document could not be read: its words stay as they
     *                          were and its rebuild stays owed.
     * @throws Throwable What the database met.
     *
     * @since  2.3.0
     */
    private function writeItem(int $itemId): void
    {
        if ($this->existing(itemIds: [$itemId]) === []) {
            WordIndex::remove(itemIds: [$itemId]);

            return;
        }

        $this->scope ??= SearchScope::fromConfig();
        $this->languages ??= WordIndex::languages();
        $byLanguage = [];

        // An index never begun (a shop whose installation did not begin it) begins with this product's words, and its
        // job is asked to write every other product.
        if (WordIndex::state()['build'] < 1) {
            WordIndex::advance();
            WordIndex::requestBuild();
        }

        foreach ($this->languages as $language) {
            $document = $this->builder->buildDocument($itemId, $language, anyState: true);

            if ($document === null) {
                throw new RuntimeException('The search document of product ' . $itemId . ' could not be read in ' . $language . '.');
            }

            $byLanguage[$language] = WordIndex::wordsOf(document: $document, scope: $this->scope);
        }

        WordIndex::write(itemId: $itemId, byLanguage: $byLanguage, build: WordIndex::state()['build']);
    }

    /**
     * The products of a list that are in the shop.
     *
     * @param int[] $itemIds The products.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private function existing(array $itemIds): array
    {
        $db = $this->db;

        return array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items')
            . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $itemIds) . ')',
        )->loadColumn() ?: []);
    }

    /**
     * Unique positive ids, ascending.
     *
     * @param array<int|string> $itemIds Raw ids.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private static function ids(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        sort($itemIds);

        return $itemIds;
    }
}
