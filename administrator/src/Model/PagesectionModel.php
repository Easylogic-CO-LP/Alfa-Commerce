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
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Alfa\Component\Alfa\Site\Helper\PageCache;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * One of the shop's page sections: a section the product pages show under the gallery and the buy box, or at the place
 * of the page its placement names, with its title and body per language, its key, its type, the informational field a
 * field section shows, the categories it applies to, its publishing dates and its access level
 * ({@see PageSectionRecords}). Its place in the list is its place on the page, among the sections shown at the same
 * place.
 *
 * @since  2.3.0
 */
class PagesectionModel extends AlfaAdminModel
{
    /**
     * @var string The entity a plugin targets with $context->targets('pagesection').
     * @since  2.3.0
     */
    protected string $alfaEntity = 'pagesection';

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
     * @var null Item data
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

        // The key is set once: the product page's link to a section (#section-key) and a template override name it by
        // its key, so from the section's first save on it is read only (save() keeps it).
        if ((int) $this->getState($this->getName() . '.id', RequestScalar::int(input: Factory::getApplication()->getInput(), name: 'id')) > 0) {
            $form->setFieldAttribute('section_key', 'readonly', 'true');
        }

        return $form;
    }

    /**
     * The section with the categories it applies to.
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
        }

        return $item;
    }

    /**
     * Method to save the form data: the row, its title and body per language and its categories, in one transaction.
     * A new section's key is made from the title in the shop's default language when none is given, and a key another
     * section holds is given -2, -3 ... and the operator told; a section saved before keeps its key, and a save that
     * sends another is refused. A text section needs a title in the default language.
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
        $type = PageSectionType::tryOf((string) ($data['type'] ?? PageSectionType::Text->value)) ?? PageSectionType::Text;
        $defaultTag = MultilingualHelper::getDefaultLanguageTag();

        // A text section is drawn under its title, and the page leaves a section without one out. A write that leaves
        // the title out (a REST PATCH of another field) keeps the stored one.
        $titleKey = MultilingualHelper::buildLangFieldKey('title', $defaultTag);
        $title = \array_key_exists($titleKey, $data) || $isNew
            ? (string) ($data[$titleKey] ?? '')
            : (string) (MultilingualHelper::getMultilingualDataFlat(currentId: $pk, primaryColumnName: PageSectionRecords::LANG_PK, tableName: PageSectionRecords::TABLE)[$titleKey] ?? '');

        if ($type === PageSectionType::Text && trim(strip_tags($title)) === '') {
            $code = MultilingualHelper::getDefaultLanguageCode();
            $this->setError(Text::sprintf('COM_ALFA_ERROR_PAGESECTION_TEXT_NEEDS_TITLE', (string) (LanguageHelper::getLanguages('lang_code')[$code]->title ?? $code)));

            return false;
        }

        // The key: the one given, else made from the title; never another section's. It is set once: a section saved
        // before keeps the key it was first saved with, a save that sends none or the same keeps it, and one that sends
        // another is refused before anything is written.
        $givenKey = PageSectionRecords::key((string) ($data['section_key'] ?? ''));
        $storedKey = $isNew ? '' : $this->storedKey(id: $pk);

        if ($storedKey !== '') {
            if ($givenKey !== '' && $givenKey !== $storedKey) {
                $this->setError(Text::sprintf('COM_ALFA_PAGESECTION_KEY_KEPT', $storedKey));

                return false;
            }

            $data['section_key'] = $storedKey;
            $givenKey = '';
        } else {
            $key = $givenKey !== '' ? $givenKey : $this->keyFromData(data: $data, type: $type);
            $data['section_key'] = PageSectionRecords::freeKey(db: $this->alfaDriver(), key: $key, id: $isNew ? 0 : $pk);
        }

        // A NEW category must be available (not archived or trashed, not inside an archived or trashed category); one
        // the section already names is kept. Refused before anything is written.
        $categoryRefusal = CategoryPickerPolicy::refusalForSave(
            recordId:     $isNew ? 0 : $pk,
            posted:       (array) ($data['categories'] ?? []),
            table:        PageSectionRecords::CATEGORIES,
            recordColumn: 'page_section_id',
        );

        if ($categoryRefusal !== null) {
            $this->setError($categoryRefusal);

            return false;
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

            // The categories it applies to: no row is every product, so an empty choice writes none.
            AlfaHelper::setAssocsToDb($currentId, $data['categories'] ?? [], PageSectionRecords::CATEGORIES, 'page_section_id', 'category_id', false);

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        PageSectionRecords::forget();

        if ($givenKey !== '' && $givenKey !== $data['section_key']) {
            $app->enqueueMessage(Text::sprintf('COM_ALFA_PAGESECTION_KEY_GIVEN_OTHER', $givenKey, $data['section_key']), 'warning');
        }

        return true;
    }

    /**
     * Method to delete one or more records, with their texts, their categories and the products' sections that replace
     * them, in one transaction.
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

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName(PageSectionRecords::CATEGORIES))
                    ->whereIn($db->quoteName('page_section_id'), $pks),
            )->execute();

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

        return parent::prepareTable($table);
    }

    /**
     * Joomla's cache clean after a write of the sections (a save, a change of state or of order, a delete), and with it
     * the pages Joomla's page cache stored, dropped once the write has committed. A section is shown on many product
     * pages, and a stored page is served to the next visitors as it was drawn: a page stored before the write would go
     * on showing a section its new dates have ended or its new access level withholds, or hiding one they now allow,
     * until it expires.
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

        PostCommit::defer(db: $this->alfaDriver(), label: PageSectionRecords::STORED_PAGES_DROPPED, work: static function (): void {
            PageCache::forget();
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
     * language first, then any other language's, transliterated in its language; else the machine name of the field a
     * field section shows; else the type's own name.
     *
     * @param array $data The form data (title_<language> keys).
     * @param PageSectionType $type The section's type.
     *
     * @since  2.3.0
     */
    private function keyFromData(array $data, PageSectionType $type): string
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

        $fieldId = (int) ($data['field_id'] ?? 0);

        if ($type === PageSectionType::Field && $fieldId > 0) {
            $db = $this->alfaDriver();
            $fieldName = (string) $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('field_name'))
                    ->from($db->quoteName('#__alfa_item_fields'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $fieldId, ParameterType::INTEGER),
            )->loadResult();
            $key = PageSectionRecords::key($fieldName);

            if ($key !== '') {
                return $key;
            }
        }

        return $type === PageSectionType::Text ? 'section' : $type->value;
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
