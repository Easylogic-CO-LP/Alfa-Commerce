<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasFailClosedOptionsTrait;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryPickerPolicy;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Throwable;

class CategoriesField extends ListField
{
    use HasFailClosedOptionsTrait;

    protected $type = 'categories';
    protected $options = [];

    /**
     * Build the category options from the configured model (default 'categories'),
     * rendered as a depth-indented or full-path tree. When 'disableDescendants'
     * is set on a self-referential picker, disables the current node and its
     * descendants to prevent a category from becoming its own parent (cycle).
     *
     * In the administrator a categories picker follows CategoryPickerPolicy: a
     * category that is archived or trashed, or that sits inside an archived or
     * trashed category, is listed only while the field already holds it, and
     * every state other than published (its own or its parents') is named after
     * the category. A list filter (allStates="true") lists every category,
     * unmarked.
     *
     * A places picker (model="places") follows the market rule of
     * CategoryPickerPolicy: a place is listed when it and every parent place
     * are published, or while the field already holds it, and a held place
     * that is not offered is named with its state. allStates="true" lists
     * every place, unmarked (the place form's own parent).
     *
     * @return array The option set keyed by 'cat-<id>'
     * @since  1.0.0
     */
    protected function getOptions()
    {
        // `disableDescendants` is the single switch for self-parent prevention.
        // It is ONLY valid on a self-referential picker (a category/place
        // choosing its own parent), and there it disables the current node
        // itself AND its descendants (so a node can't be its own parent or pick
        // a child as parent -> cycle). On every other consumer (items, payments,
        // ... assigning categories) it is false, so NOTHING is disabled: those
        // forms don't pick a parent, so there is no node to exclude, and the
        // edited record's id isn't even from this tree.
        //
        // Every attribute is read as a string. Joomla gives it as a SimpleXMLElement,
        // which the list model's quoteName() of list.ordering turns into an array: the
        // query failed and the picker listed nothing.
        $disableDescendants = (string) ($this->element['disableDescendants'] ?? '') === 'true';
        $showPath = (string) ($this->element['showPath'] ?? '') === 'true';
        $currentCategoryIdField = (string) ($this->element['currentIdField'] ?? 'id');

        $this->options = parent::getOptions();

        $app = Factory::getApplication();

        // Resolved once: a per-option membership test would be one query per category.
        $siteVisible = $app->isClient('site') ? self::visibleCategoryIds() : null;

        // The administrator's rules for categories and for places (the storefront narrows on its own, below).
        $modelName = (string) ($this->element['model'] ?? 'categories');
        $everyState = (string) ($this->element['allStates'] ?? '') === 'true';
        $stateRule = $siteVisible === null && $modelName === 'categories' && !$everyState;
        $placeRule = $siteVisible === null && $modelName === 'places' && !$everyState;
        $held = $stateRule || $placeRule ? $this->heldIds() : [];
        $parentOf = [];
        $categories = $this->loadModelRows();

        if ($categories === null) {
            $this->reportOptionsNotLoaded();

            return $this->options;
        }

        $currentCategoryId = $disableDescendants
            ? $this->form->getData()->get($currentCategoryIdField)
            : null;

        $disableMode = false;
        $disableParentCategoryLevel = null;

        // Optional subtree scope (catalog filter): when scopeToCurrentCategory is
        // set AND the global category_filter_subtree config is on AND we are
        // browsing inside a category, keep ONLY that category's descendants: a
        // drill-down that lists the current category's subcategories, not the whole
        // tree. Uses the ordered depth walk (no Site CategoryHelper in admin).
        $scopeToCurrent = ((string) ($this->element['scopeToCurrentCategory'] ?? '')) === 'true';
        $scopeCategoryId = ($scopeToCurrent
            && (int) ComponentHelper::getParams('com_alfa')->get('category_filter_subtree', 0) === 1)
            ? (int) RequestScalar::int(Factory::getApplication()->getInput(), 'category_id')
            : 0;

        $scopeMode = false;
        $scopeParentLevel = null;

        // id => parent_id for the whole result set, so an ancestor chain can be
        // walked without a query per category.
        foreach ($categories as $category) {
            $parentOf[(int) $category->id] = (int) ($category->parent_id ?? 0);
        }

        // Every node's parent and state, for the picker rule's walk up the tree.
        $tree = $stateRule || $placeRule ? CategoryPickerPolicy::treeOf(rows: $categories) : [];

        foreach ($categories as $category) {
            // Subtree scope: skip everything outside the current category's subtree
            // (and the current category itself; it is the browsing context).
            if ($scopeCategoryId > 0) {
                if ((int) $category->id === $scopeCategoryId) {
                    $scopeMode = true;
                    $scopeParentLevel = $category->depth;

                    continue;
                }

                if ($scopeMode && $category->depth <= $scopeParentLevel) {
                    $scopeMode = false;
                }

                if (!$scopeMode) {
                    continue;
                }
            }

            $disableCurrent = false;

            if ($disableDescendants) {
                // Disable the current node itself (can't be its own parent) ...
                if ($currentCategoryId == $category->id) {
                    $disableCurrent = true;
                    $disableMode = true;
                    $disableParentCategoryLevel = $category->depth;
                }
                // ... and its descendants (can't pick a child as parent -> cycle).
                elseif ($disableMode) {
                    if ($category->depth > $disableParentCategoryLevel) {
                        $disableCurrent = true;
                    } else {
                        // Moved back up or to the same level: stop disabling.
                        $disableMode = false;
                    }
                }
            }

            // On the SITE this field is a catalogue filter, and it is fed by the
            // ADMIN model with filter.state '*', so without this it publishes the
            // name and full ancestor path of every unpublished AND every restricted
            // category, on every listing page, to anyone. The administrator lists
            // by the picker rule instead, after the walk above has seen every node.
            if ($siteVisible !== null && !isset($siteVisible[(int) $category->id])) {
                continue;
            }

            $reason = match (true) {
                $stateRule => CategoryPickerPolicy::reason(id: (int) $category->id, tree: $tree),
                $placeRule => CategoryPickerPolicy::placeReason(id: (int) $category->id, tree: $tree),
                default => null,
            };

            if ($stateRule && !CategoryPickerPolicy::lists(reason: $reason, held: isset($held[(int) $category->id]))) {
                continue;
            }

            // A market picker offers published places only; a place the record holds stays, named with its state.
            if ($placeRule && !CategoryPickerPolicy::placeLists(reason: $reason, held: isset($held[(int) $category->id]))) {
                continue;
            }

            // A visible category under a hidden parent must not name that parent.
            // `path` is the full ancestor chain, so on the site it is used only when
            // every ancestor is itself visible; otherwise the category stands alone.
            $usePath = $showPath;

            if ($usePath && $siteVisible !== null) {
                $ancestor = (int) ($category->parent_id ?? 0);
                $seen = [];

                while ($ancestor > 0 && !isset($seen[$ancestor])) {
                    $seen[$ancestor] = true;

                    if (!isset($siteVisible[$ancestor])) {
                        $usePath = false;

                        break;
                    }

                    $ancestor = (int) ($parentOf[$ancestor] ?? 0);
                }
            }

            $text = $usePath ? $category->path : str_repeat('-', $category->depth) . $category->name;

            $this->options['cat-' . $category->id] = [
                'value' => $category->id,
                'text' => match (true) {
                    $stateRule => CategoryPickerPolicy::label(text: (string) $text, reason: $reason),
                    $placeRule => CategoryPickerPolicy::placeLabel(text: (string) $text, reason: $reason),
                    default => $text,
                },
                'disable' => $disableCurrent,
            ];
        }

        return $this->options;
    }

    /**
     * The rows of the configured model (default 'categories'), in the order the form asks for.
     *
     * @return array|null The rows, empty when there are none; null when they could not be loaded.
     *
     * @since  2.1.0
     */
    protected function loadModelRows(): ?array
    {
        $modelName = (string) ($this->element['model'] ?? 'categories');
        $orderBy = (string) ($this->element['orderBy'] ?? 'name');
        $orderDir = (string) ($this->element['orderDir'] ?? 'ASC');

        try {
            // Without the request: the field is drawn on other screens (the products list's filters, a product's form),
            // and a model that read the request would keep that screen's filters and page as the categories (or
            // places) list's own, and would narrow the field by the filters that list holds.
            $model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel($modelName, 'Administrator', ['ignore_request' => true]);

            if (!$model) {
                return null;
            }

            $model->setState('filter.state', '*');
            $model->setState('filter.search', '');
            $model->setState('list.limit', '0');
            // The whole tree from its first row: core getStart() divides by the limit when the start is above 0.
            $model->setState('list.start', 0);
            $model->setState('list.ordering', $orderBy);
            $model->setState('list.direction', $orderDir);

            $rows = $model->getItems();
        } catch (Throwable) {
            return null;
        }

        // A list model answers false when its query failed.
        return \is_array($rows) ? $rows : null;
    }

    /**
     * The categories or places the field already holds (the record's own value), as a lookup map.
     *
     * @return array<int, true>
     *
     * @since  2.1.1
     */
    private function heldIds(): array
    {
        $ids = array_filter(array_map('intval', (array) $this->value), static fn (int $id): bool => $id > 0);

        return array_fill_keys($ids, true);
    }

    /**
     * Ids of the published categories the current visitor may see, as a lookup map.
     *
     * @return array<int, true>
     *
     * @since  2.0.0
     */
    private static function visibleCategoryIds(): array
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_categories', 'a'))
            ->where($db->quoteName('a.state') . ' = 1');

        (new CatalogAccessPolicy())->applyToCategories($query, 'a');

        return array_fill_keys(array_map('intval', (array) $db->setQuery($query)->loadColumn()), true);
    }
}
