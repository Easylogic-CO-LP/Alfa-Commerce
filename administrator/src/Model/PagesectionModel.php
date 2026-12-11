<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use RuntimeException;
use Throwable;

/**
 * One of the shop's page sections: a section the product pages show under the gallery and the buy box, or at the place
 * of the page its placement names, with its title and body per language, its key, the categories it applies to and
 * whether they reach their subcategories, the categories it is not shown in, its publishing dates and its access level
 * ({@see PageSectionRecords}). Its body is a text with variables each product fills with its own ({@see TextTokens}).
 * Its place in the list is its place on the page, among the sections shown at the same place.
 *
 * @since  2.3.0
 */
class PagesectionModel extends AlfaAdminModel
{
    /**
     * The records carry an edit lock: their form takes it and the list's Check-in releases it.
     *
     * @var bool
     * @since  2.3.0
     */
    protected $checks_out = true;

    /**
     * @var string The entity a plugin targets with $context->targets('pagesection').
     * @since  2.3.0
     */
    protected string $alfaEntity = 'pagesection';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  2.3.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /**
     * @var string The prefix to use with controller messages.
     * @since  2.3.0
     */
    protected $text_prefix = 'COM_ALFA';

    /**
     * @var string Alias to manage history control
     * @since  2.3.0
     */
    public $typeAlias = 'com_alfa.pagesection';

    /**
     * @var object|bool|null The record the form was filled from, as getItem() gave it; null until read.
     * @since  2.3.0
     */
    protected $item = null;

    /**
     * Method to get the record form.
     *
     * @param array $data An optional array of data for the form to interogate.
     * @param bool $loadData True if the form is to load its own data (default case), false if not.
     *
     * @return Form|bool A Form object on success, false on failure
     *
     * @since  2.3.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm(
            'com_alfa.pagesection',
            'pagesection',
            [
                'control' => 'jform',
                'load_data' => $loadData,
            ],
        );

        if (empty($form)) {
            return false;
        }

        return $form;
    }

    /**
     * The section with the categories it applies to and those it is not shown in.
     *
     * @param int|null $pk The record id.
     *
     * @return object|bool The record, false on failure.
     *
     * @since  2.3.0
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && !empty($item->id)) {
            $item->categories = array_map('intval', AlfaHelper::getAssocsFromDb((int) $item->id, PageSectionRecords::CATEGORIES, 'page_section_id', 'category_id'));
            $item->excluded_categories = array_map('intval', AlfaHelper::getAssocsFromDb((int) $item->id, PageSectionRecords::EXCLUDED, 'page_section_id', 'category_id'));
        }

        return $item;
    }

    /**
     * Method to save the form data: the row, its title and body per language, its categories and those it is not shown
     * in, in one transaction. The key is the one given, else the stored one, else made from the title in the shop's
     * default language; a key another section holds is given -2, -3 ... and the operator told. A section needs a title
     * in the default language, but for a body there that is one variable the page names (Shipping methods for
     * {ashipping}, the field's name for {afield 3}). A variable of a body that is not recognised is told after the
     * save, which it does not stop: the page prints nothing for it, or prints it as typed.
     *
     * @param array $data The form data.
     *
     * @return bool True on success, False on error.
     *
     * @throws Throwable What ended the transaction; nothing of the save is kept.
     *
     * @since  2.3.0
     */
    public function save($data)
    {
        $app = Factory::getApplication();
        $input = $app->getInput();

        // Recover the per-language flat keys (title_en_gb) and other undeclared keys the form filter drops, without
        // overwriting any validated field or resurrecting the housekeeping fields the form unsets.
        $rawData = $input->post->get('jform', [], 'array');
        $data = MultilingualHelper::mergeValidatedFormData($data, $rawData, $this->getForm($data, false));

        $pk = (int) ($data['id'] ?? (int) $this->getState($this->getName() . '.id'));
        $isNew = $pk <= 0;
        $defaultTag = MultilingualHelper::getDefaultLanguageTag();

        // The title and the body in the default language; a write that leaves one out (a REST PATCH of another field)
        // keeps the stored one.
        $stored = $isNew ? [] : MultilingualHelper::getMultilingualDataFlat(currentId: $pk, primaryColumnName: PageSectionRecords::LANG_PK, tableName: PageSectionRecords::TABLE);
        $titleKey = MultilingualHelper::buildLangFieldKey('title', $defaultTag);
        $bodyKey = MultilingualHelper::buildLangFieldKey('body', $defaultTag);
        $title = (string) (\array_key_exists($titleKey, $data) || $isNew ? ($data[$titleKey] ?? '') : ($stored[$titleKey] ?? ''));
        $body = (string) (\array_key_exists($bodyKey, $data) || $isNew ? ($data[$bodyKey] ?? '') : ($stored[$bodyKey] ?? ''));

        // A section is drawn under its title, and the page leaves a section without one out: one variable alone is
        // titled with its own name.
        if (trim(strip_tags($title)) === '' && !SectionVariables::namesItself(body: $body)) {
            $code = MultilingualHelper::getDefaultLanguageCode();

            return $this->refuseField(pointer: '/translations/' . MultilingualHelper::normaliseTag(tag: $code) . '/title', sentence: Text::sprintf('COM_ALFA_ERROR_PAGESECTION_NEEDS_TITLE', (string) (LanguageHelper::getLanguages('lang_code')[$code]->title ?? $code)));
        }

        // The key: a label of the section the shop may change at any time (a link and a template name the section by
        // its number): the one given, else the stored one, else made from the title; never another section's. Never
        // digits alone either, which a text's code reads as a number: 164 given is kept as section-164.
        $typedKey = trim((string) ($data['section_key'] ?? ''));
        $givenKey = PageSectionRecords::key($typedKey);
        $key = $givenKey !== '' ? $givenKey : ($isNew ? '' : $this->storedKey(id: $pk));
        $data['section_key'] = PageSectionRecords::freeKey(db: $this->alfaDriver(), key: $key !== '' ? $key : $this->keyFromData(data: $data, body: $body), id: $isNew ? 0 : $pk);

        // A NEW category, of either list, must be available (not archived or trashed, not inside an archived or trashed
        // category); one the section already names is kept. Refused before anything is written.
        foreach (['categories' => PageSectionRecords::CATEGORIES, 'excluded_categories' => PageSectionRecords::EXCLUDED] as $field => $table) {
            $categoryRefusal = RecordPickerPolicy::categoryRefusalForSave(
                recordId:     $isNew ? 0 : $pk,
                posted:       (array) ($data[$field] ?? []),
                table:        $table,
                recordColumn: 'page_section_id',
            );

            if ($categoryRefusal !== null) {
                return $this->refuseField(pointer: '/' . $field, sentence: $categoryRefusal);
            }
        }

        // Alfa's before-save is asked before the transaction: no plugin code runs under it.
        $asked = $this->alfaAskSave(data: $data);

        if ($asked === null) {
            return false;
        }

        // The language tables are extended BEFORE the transaction opens: DDL commits implicitly, and inside it that
        // would commit the section's row without its texts.
        MultilingualHelper::ensureLangSchemaForData(tableName: PageSectionRecords::TABLE, primaryColumnName: PageSectionRecords::LANG_PK, data: $data);

        // ONE TRANSACTION for the section's row, its texts per language and its categories: a save that ends between
        // them leaves none of it. onAlfaAdminAfterSave and onContentAfterSave wait for its commit.
        $db = $this->alfaDriver();
        $db->transactionStart(true);

        try {
            $this->alfaSaveAsked = $asked;

            if (!parent::save($data)) {
                TransactionState::rollBackLevel(db: $db);

                return false;
            }

            $currentId = $isNew ? (int) $this->getState($this->getName() . '.id') : $pk;

            // MULTILINGUAL: the title and the body per language. A section has no alias.
            MultilingualHelper::saveMultilingualData(
                currentId:         $currentId,
                primaryColumnName: PageSectionRecords::LANG_PK,
                tableName:         PageSectionRecords::TABLE,
                data:              $data,
                aliasFields:       [],
            );

            // The categories it applies to (no row is every product, so an empty choice writes none) and those it is not
            // shown in. A form that chose none posts none; a REST PATCH that leaves a list out is given the stored one.
            foreach (['categories' => PageSectionRecords::CATEGORIES, 'excluded_categories' => PageSectionRecords::EXCLUDED] as $field => $table) {
                AlfaHelper::setAssocsToDb($currentId, $data[$field] ?? [], $table, 'page_section_id', 'category_id', false);
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        PageSectionRecords::forget();

        if ($givenKey !== '' && $givenKey !== $data['section_key']) {
            $app->enqueueMessage(Text::sprintf('COM_ALFA_PAGESECTION_KEY_GIVEN_OTHER', $givenKey, $data['section_key']), 'warning');
        } elseif (PageSectionRecords::readsAsNumber($typedKey)) {
            $app->enqueueMessage(Text::sprintf('COM_ALFA_PAGESECTION_KEY_NOT_A_NUMBER', $typedKey, $data['section_key']), 'warning');
        }

        foreach ($this->variableNotices(data: $data) as $notice) {
            $app->enqueueMessage($notice, 'warning');
        }

        return true;
    }

    /**
     * Method to delete one or more records, with their texts, their categories of both lists and the products' sections
     * that replace them, in one transaction.
     *
     * @param array &$pks An array of record primary keys.
     *
     * @return bool True on success.
     *
     * @since  2.3.0
     */
    public function delete(&$pks)
    {
        // ApiController::delete() hands the model a SCALAR id; only parent::delete() normalises, and everything below
        // runs before it.
        $pks = array_values(array_filter(array_map('intval', (array) $pks), static fn (int $id): bool => $id > 0));

        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser())) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            $pks = [];

            return false;
        }

        if ($pks === []) {
            return true;
        }

        // Every delete veto, Alfa's and Joomla's, before the transaction: no plugin code runs under its locks.
        if (!$this->alfaAskBeforeDelete(pks: $pks)) {
            return false;
        }

        $db = $this->alfaDriver();
        $db->transactionStart(true);

        try {
            $this->alfaDeleteAsked = true;

            if (!parent::delete($pks)) {
                TransactionState::rollBackLevel(db: $db, failure: new RuntimeException('The page sections were not deleted.'));

                return false;
            }

            foreach ([PageSectionRecords::CATEGORIES, PageSectionRecords::EXCLUDED] as $table) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->whereIn($db->quoteName('page_section_id'), $pks),
                )->execute();
            }

            // MULTILINGUAL: the per-language rows of the deleted sections, with them.
            MultilingualHelper::deleteMultilingualData(
                ids:               $pks,
                primaryColumnName: PageSectionRecords::LANG_PK,
                tableName:         PageSectionRecords::TABLE,
            );

            // The products' sections written in their place: a deleted section leaves no place for them on a page.
            ItemSections::deleteReplacing(db: $db, pageSectionIds: $pks);

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        PageSectionRecords::forget();

        return true;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return mixed The data for the form.
     *
     * @since  2.3.0
     */
    protected function loadFormData()
    {
        // A post kept for another record never fills this one (KeptPost).
        $data = KeptPost::forRecord(
            stateKey: 'com_alfa.edit.pagesection.data',
            recordId: (int) $this->getState($this->getName() . '.id'),
        );

        if (empty($data)) {
            if ($this->item === null) {
                $this->item = $this->getItem();
            }

            $data = $this->item;
        }

        return $data;
    }

    /**
     * Prepare and sanitise the table prior to saving: a new section stands last in the list, so last on the page.
     *
     * @param Table $table Table Object
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function prepareTable($table)
    {
        $table->modified = Factory::getDate()->toSql();

        if (empty($table->id)) {
            $table->ordering = $table->getNextOrder();
        }

        // An empty publishing date is no bound, stored as NULL.
        if (empty($table->publish_up)) {
            $table->publish_up = null;
        }

        if (empty($table->publish_down)) {
            $table->publish_down = null;
        }

        parent::prepareTable($table);
    }

    /**
     * Joomla's cache clean after a write of the sections (a save, a change of state or of order, a delete), and with it
     * the pages Joomla's page cache stored, dropped once the write has committed. A section is shown on many product
     * pages, and a stored page is served to the next visitors as it was drawn: a page stored before the write would go
     * on showing a section its new dates have ended or its new access level withholds, or hiding one they now allow,
     * until it expires. The notice of the places the site template's product pages leave out follows the write too
     * ({@see SectionTemplateCheck::notify()}): a section published at such a place, or taken from it, changes what it
     * says.
     *
     * @param string|null $group The cache group.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function cleanCache($group = null)
    {
        parent::cleanCache($group);

        $db = $this->alfaDriver();

        PostCommit::defer(db: $db, label: PageSectionRecords::STORED_PAGES_DROPPED, work: static function (): void {
            PageCache::forget();
        });

        PostCommit::defer(db: $db, label: SectionTemplateCheck::NOTICE_FOLLOWED, work: static function () use ($db): void {
            PageSectionRecords::forget();
            SectionTemplateCheck::notify(db: $db);
        });
    }

    /**
     * The key a section is stored with, '' when it has none or does not exist.
     *
     * @param int $id The section.
     *
     * @since  2.3.0
     */
    private function storedKey(int $id): string
    {
        $db = $this->alfaDriver();

        return (string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('section_key'))
                ->from($db->quoteName(PageSectionRecords::TABLE))
                ->where($db->quoteName('id') . ' = ' . $id),
        )->loadResult();
    }

    /**
     * The key made from the data, as the item field form makes a field's machine name: the title in the shop's default
     * language first, then any other language's, transliterated in its language; else, for a body of one variable, its
     * name (shipping-methods for {ashipping}); else section.
     *
     * @param array $data The form data (title_<language> keys).
     * @param string $body The body in the shop's default language.
     *
     * @since  2.3.0
     */
    private function keyFromData(array $data, string $body): string
    {
        $defaultTag = MultilingualHelper::getDefaultLanguageTag();
        $titles = [$defaultTag => (string) ($data[MultilingualHelper::buildLangFieldKey('title', $defaultTag)] ?? '')];

        foreach ($data as $name => $value) {
            if (\is_string($value) && str_starts_with((string) $name, 'title_')) {
                $titles[substr((string) $name, 6)] ??= $value;
            }
        }

        foreach ($titles as $tag => $title) {
            $title = trim(strip_tags($title));

            if ($title === '') {
                continue;
            }

            $key = PageSectionRecords::key(OutputFilter::stringURLSafe($title, self::languageCode((string) $tag)));

            if ($key !== '') {
                return $key;
            }
        }

        $key = PageSectionRecords::key(OutputFilter::stringURLSafe(SectionVariables::untitled(db: $this->alfaDriver(), body: $body), self::languageCode($defaultTag)));

        return $key !== '' ? $key : 'section';
    }

    /**
     * What the operator is told of the variables of the section's bodies that are not recognised, each once, in every
     * language the save wrote ({@see TextTokens::notices()}).
     *
     * @param array $data The saved data (body_<language> keys).
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private function variableNotices(array $data): array
    {
        $notices = [];

        foreach ($data as $name => $value) {
            if (\is_string($value) && str_starts_with((string) $name, 'body_')) {
                foreach (TextTokens::notices(text: $value) as $notice) {
                    $notices[$notice] = true;
                }
            }
        }

        return array_keys($notices);
    }

    /**
     * A language tag of the language tables (el_gr) in Joomla's form (el-GR), for its transliteration.
     *
     * @param string $tag The tag.
     *
     * @since  2.3.0
     */
    private static function languageCode(string $tag): string
    {
        $parts = explode('_', strtolower($tag));

        foreach ($parts as $i => $part) {
            if ($i > 0 && \strlen($part) === 2) {
                $parts[$i] = strtoupper($part);
            }
        }

        return implode('-', $parts);
    }
}
