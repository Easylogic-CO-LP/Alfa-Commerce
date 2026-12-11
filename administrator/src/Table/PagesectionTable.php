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
use Alfa\Component\Alfa\Administrator\Service\Catalog\PublishPeriod;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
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
     * The row's contract for every writer, the form and the REST API alike: a key of its own that the page does not
     * give another section, a placement of the product page's places (the sections under the product when none is
     * given), an access level the site has, a publishing period that ends after it starts, and its categories reaching
     * their subcategories or not.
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

        $key = PageSectionRecords::key((string) ($this->section_key ?? ''));

        if ($key === '') {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ERROR_PAGESECTION_KEY_EMPTY'), pointer: '/section_key'));

            return false;
        }

        if (PageSectionRecords::freeKey(db: $this->getDatabase(), key: $key, id: (int) ($this->id ?? 0)) !== $key) {
            $this->setError(RefusedException::invalid(code: 'taken', sentence: Text::sprintf('COM_ALFA_ERROR_PAGESECTION_KEY_TAKEN', $key), pointer: '/section_key'));

            return false;
        }

        $this->section_key = $key;

        $placement = PageSectionPlacement::tryOf(isset($this->placement) ? (string) $this->placement : null);

        if ($placement === null) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_ERROR_PAGESECTION_PLACEMENT_UNKNOWN', (string) $this->placement), pointer: '/placement'));

            return false;
        }

        $this->placement = $placement->value;
        $this->access = (int) ($this->access ?? 0);
        $this->with_subcategories = (int) !empty($this->with_subcategories ?? 1);

        if (!$this->viewLevel((int) $this->access)) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_ERROR_PAGESECTION_ACCESS_UNKNOWN', (string) $this->access), pointer: '/access'));

            return false;
        }

        if (!PublishPeriod::endsAfterStart(start: $this->publish_up ?? null, end: $this->publish_down ?? null)) {
            $this->setError(RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_ERROR_PAGESECTION_PERIOD_END_BEFORE_START'), pointer: '/publish_down'));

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
}
