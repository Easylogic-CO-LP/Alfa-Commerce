<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Table;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionType;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PublishPeriod;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;

/**
 * Page section table: one of the sections the product pages show, under the gallery and the buy box or at the place
 * of the page its placement names.
 *
 * @since  2.3.0
 */
class PagesectionTable extends Table
{
    /**
     * Indicates that columns fully support the NULL value in the database
     *
     * @var bool
     * @since  2.3.0
     */
    protected $_supportNullValue = true;

    /**
     * Constructor
     *
     * @param DatabaseDriver $db A database connector object
     *
     * @since  2.3.0
     */
    public function __construct(DatabaseDriver $db)
    {
        $this->typeAlias = 'com_alfa.pagesection';
        parent::__construct(PageSectionRecords::TABLE, 'id', $db);
        $this->setColumnAlias('published', 'state');
    }

    /**
     * The row's contract for every writer, the form and the REST API alike: a type of the four, a field section names
     * an informational item field and no other type names one, a key of its own that the page does not give another
     * section, a placement of the product page's places (the sections under the product when none is given), an access
     * level the site has, and a publishing period that ends after it starts.
     *
     * @return bool True when the row may be stored.
     *
     * @since  2.3.0
     */
    public function check()
    {
        if (!parent::check()) {
            return false;
        }

        $type = PageSectionType::tryOf(isset($this->type) ? (string) $this->type : null);

        if ($type === null) {
            $this->setError(Text::sprintf('COM_ALFA_ERROR_PAGESECTION_TYPE_UNKNOWN', (string) ($this->type ?? '')));

            return false;
        }

        $this->type = $type->value;
        $this->field_id = $type === PageSectionType::Field ? (int) ($this->field_id ?? 0) : 0;

        if ($type === PageSectionType::Field && !$this->informationalField((int) $this->field_id)) {
            $this->setError(Text::_('COM_ALFA_ERROR_PAGESECTION_FIELD_NOT_INFORMATIONAL'));

            return false;
        }

        $key = PageSectionRecords::key((string) ($this->section_key ?? ''));

        if ($key === '') {
            $this->setError(Text::_('COM_ALFA_ERROR_PAGESECTION_KEY_EMPTY'));

            return false;
        }

        if (PageSectionRecords::freeKey(db: $this->getDatabase(), key: $key, id: (int) ($this->id ?? 0)) !== $key) {
            $this->setError(Text::sprintf('COM_ALFA_ERROR_PAGESECTION_KEY_TAKEN', $key));

            return false;
        }

        $this->section_key = $key;

        $placement = PageSectionPlacement::tryOf(isset($this->placement) ? (string) $this->placement : null);

        if ($placement === null) {
            $this->setError(Text::sprintf('COM_ALFA_ERROR_PAGESECTION_PLACEMENT_UNKNOWN', (string) $this->placement));

            return false;
        }

        $this->placement = $placement->value;
        $this->access = (int) ($this->access ?? 0);

        if (!$this->viewLevel((int) $this->access)) {
            $this->setError(Text::sprintf('COM_ALFA_ERROR_PAGESECTION_ACCESS_UNKNOWN', (string) $this->access));

            return false;
        }

        if (!PublishPeriod::endsAfterStart(start: $this->publish_up ?? null, end: $this->publish_down ?? null)) {
            $this->setError(Text::_('COM_ALFA_ERROR_PAGESECTION_PERIOD_END_BEFORE_START'));

            return false;
        }

        return true;
    }

    /**
     * Whether the site has this viewing access level (Users > Access Levels).
     *
     * @param int $level The level.
     *
     * @since  2.3.0
     */
    private function viewLevel(int $level): bool
    {
        if ($level <= 0) {
            return false;
        }

        $db = $this->getDatabase();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__viewlevels'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $level, ParameterType::INTEGER),
        )->loadResult() > 0;
    }

    /**
     * Whether an item field is informational and neither archived nor trashed.
     *
     * @param int $fieldId The field.
     *
     * @since  2.3.0
     */
    private function informationalField(int $fieldId): bool
    {
        if ($fieldId <= 0) {
            return false;
        }

        $db = $this->getDatabase();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_item_fields'))
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('informational') . ' = 1')
                ->where($db->quoteName('state') . ' IN (0, 1)')
                ->bind(':id', $fieldId, ParameterType::INTEGER),
        )->loadResult() > 0;
    }
}
