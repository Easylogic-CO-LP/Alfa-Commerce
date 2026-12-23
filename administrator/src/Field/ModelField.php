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
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ListModel;
use Throwable;

class ModelField extends ListField
{
    use HasFailClosedOptionsTrait;

    protected $type = 'model';

    protected $options = [];

    /**
     * Per-request static cache, shared across all instances of this field.
     * Keyed by every XML attribute that affects the output, so different
     * field configurations on the same page don't collide.
     */
    protected static $cache = [];

    /**
     * Build options from an arbitrary component model, configurable via the
     * component / model / column_value / column_text / orderBy / orderDir XML
     * attributes. Results are cached per attribute combination for the request.
     *
     * picker="states": the records by the one rule of the record pickers
     * (RecordPickerPolicy), the published ones plainly, the unpublished ones
     * marked, the archived and trashed ones only while the field holds them,
     * marked. The product form's manufacturers, shipping methods and payment
     * methods, and the method of the order screen's payment and shipment forms.
     *
     * @return array The option set keyed by '<model>-<value>'
     * @since  1.0.0
     */
    protected function getOptions()
    {
        [$componentName, $modelName, $columnValue, $columnText, $orderBy, $orderDir] = $this->modelArguments();

        $this->options = parent::getOptions();

        if ((string) $this->getAttribute('picker') === 'states') {
            return $this->pickerOptions(modelName: $modelName, columnValue: $columnValue, columnText: $columnText);
        }

        $cacheKey = $componentName . '|' . $modelName . '|' . $columnValue . '|' . $columnText . '|' . $orderBy . '|' . $orderDir
            . '|' . (string) $this->getAttribute('state', '*');
        $items = $this->loadModelRows();

        if ($items === null) {
            $this->reportOptionsNotLoaded();

            return $this->options;
        }

        // if (!isset(self::$cache[$cacheKey])) {
        self::$cache[$cacheKey] = $items;
        // }

        foreach (self::$cache[$cacheKey] as $item) {
            $this->options[$modelName . '-' . $item['value']] = $item;
        }

        foreach ($this->heldOptions() as $item) {
            $this->options[$modelName . '-' . $item['value']] ??= $item;
        }

        // only="3,7": the records given alone, as a bar that shows what a request holds and offers nothing more.
        $only = array_filter(array_map('trim', explode(',', (string) $this->getAttribute('only', ''))), static fn (string $value): bool => $value !== '');

        if ($only !== []) {
            $this->options = array_filter($this->options, static fn ($item): bool => \in_array((string) (((array) $item)['value'] ?? ''), $only, true));
        }

        return $this->options;
    }

    /**
     * The records the field's value holds that the listed state leaves out (held="marked" on a field that lists one
     * state): offered after the others with their state said in words, so a form that is saved keeps what the record
     * holds, and the operator sees it and may take it off. A record whose state changed is not a record the form
     * may drop by not listing it.
     *
     * @return list<array{value: mixed, text: string, disable: bool}>
     *
     * @since  3.0.0
     */
    protected function heldOptions(): array
    {
        $state = (string) $this->getAttribute('state', '*');

        if ((string) $this->getAttribute('held') !== 'marked' || $state === '*') {
            return [];
        }

        $held = array_map('strval', array_filter((array) $this->value, static fn ($value): bool => \is_scalar($value) && (string) $value !== ''));

        if ($held === []) {
            return [];
        }

        $listed = array_map(static fn (array $item): string => (string) $item['value'], $this->loadModelRows() ?? []);
        $missing = array_diff($held, $listed);

        if ($missing === []) {
            return [];
        }

        $options = [];

        foreach ($this->loadItems(...[...$this->modelArguments(), '*']) ?? [] as $item) {
            if (\in_array((string) $item['value'], $missing, true)) {
                $item['text'] = Text::sprintf((string) $this->getAttribute('held_label', '%s'), (string) $item['text']);
                $options[] = $item;
            }
        }

        return $options;
    }

    /**
     * The options of a field that follows the one rule of the record pickers (picker="states"): every record of the
     * model whatever its state, listed and marked by RecordPickerPolicy, a record the field does not hold and may not
     * take drawn disabled.
     *
     * @param string $modelName The list model.
     * @param string $columnValue The record property of the option's value.
     * @param string $columnText The record property of the option's text.
     *
     * @return array The option set keyed by '<model>-<value>'
     *
     * @since  3.0.0
     */
    private function pickerOptions(string $modelName, string $columnValue, string $columnText): array
    {
        [$componentName, , , , $orderBy, $orderDir] = $this->modelArguments();
        $records = $this->loadRecords(componentName: $componentName, modelName: $modelName, orderBy: $orderBy, orderDir: $orderDir, state: '*');

        if ($records === null) {
            $this->reportOptionsNotLoaded();

            return $this->options;
        }

        $held = array_fill_keys(array_map('strval', array_filter((array) $this->value, static fn ($value): bool => \is_scalar($value) && (string) $value !== '')), true);

        foreach ($records as $record) {
            $value = (string) ($record->{$columnValue} ?? '');
            $reason = RecordPickerPolicy::stateReason(
                state: (int) ($record->state ?? 1),
                publishUp: $record->publish_up ?? null,
                publishDown: $record->publish_down ?? null,
            );

            if (!RecordPickerPolicy::lists(reason: $reason, held: isset($held[$value]))) {
                continue;
            }

            $this->options[$modelName . '-' . $value] = [
                'value' => $record->{$columnValue} ?? '',
                'text' => RecordPickerPolicy::label(text: (string) ($record->{$columnText} ?? ''), reason: $reason),
                'disable' => !RecordPickerPolicy::choosable(reason: $reason, held: isset($held[$value])),
            ];
        }

        return $this->options;
    }

    /**
     * The options of the configured model, or null when they could not be loaded.
     *
     * @return array|null List of ['value' => ..., 'text' => ..., 'disable' => false], empty when there are none.
     *
     * @since  2.1.0
     */
    protected function loadModelRows(): ?array
    {
        return $this->loadItems(...$this->modelArguments());
    }

    /**
     * The XML attributes that choose and order the model, as strings.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}
     *                                                                                 The component, model, value column, text column, ordering column and direction.
     *
     * @since  2.1.0
     */
    private function modelArguments(): array
    {
        return [
            (string) ($this->element['component'] ?? 'com_alfa'),
            (string) ($this->element['model'] ?? 'places'),
            (string) ($this->element['column_value'] ?? 'id'),
            (string) ($this->element['column_text'] ?? 'name'),
            (string) ($this->element['orderBy'] ?? 'name'),
            strtoupper((string) ($this->element['orderDir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC',
        ];
    }

    /**
     * Boot the given component, load its list model with state forced to return
     * every record unfiltered and ordered, and map each row to a value/text/disable option.
     *
     * @param string $componentName The component to boot (e.g. 'com_alfa')
     * @param string $modelName The list model name to instantiate
     * @param string $columnValue Record property used as the option value
     * @param string $columnText Record property used as the option label
     * @param string $orderBy Column to order by
     * @param string $orderDir Order direction ('ASC' or 'DESC')
     * @param string|null $state The state of the records to read; the field's own (its state attribute) when omitted
     *
     * @return array|null List of ['value' => ..., 'text' => ..., 'disable' => false]; null when the
     *                    model could not be created or its rows could not be loaded
     * @since  1.0.0
     */
    protected function loadItems(string $componentName, string $modelName, string $columnValue, string $columnText, string $orderBy, string $orderDir, ?string $state = null): ?array
    {
        $modelItems = $this->loadRecords(componentName: $componentName, modelName: $modelName, orderBy: $orderBy, orderDir: $orderDir, state: $state);

        if ($modelItems === null) {
            return null;
        }

        $items = [];

        foreach ($modelItems as $modelItem) {
            $items[] = [
                'value' => $modelItem->{$columnValue} ?? '',
                'text' => $modelItem->{$columnText} ?? '',
                'disable' => false,
            ];
        }

        return $items;
    }

    /**
     * The rows of the configured list model, of one state or of every state, in the order asked.
     *
     * @param string $componentName The component to boot (e.g. 'com_alfa')
     * @param string $modelName The list model name to instantiate
     * @param string $orderBy Column to order by
     * @param string $orderDir Order direction ('ASC' or 'DESC')
     * @param string|null $state The state of the records to read; the field's own (its state attribute) when omitted
     *
     * @return list<object>|null The rows; null when the model could not be created or its rows could not be loaded.
     *
     * @since  3.0.0
     */
    private function loadRecords(string $componentName, string $modelName, string $orderBy, string $orderDir, ?string $state = null): ?array
    {
        try {
            $model = Models::factory($componentName)->createModel($modelName, 'Administrator');

            if (!$model instanceof ListModel) {
                return null;
            }

            // Force populateState() to run before our setState() calls,
            // otherwise it fires later inside getItems() and overwrites them
            // (especially list.limit, which falls back to the component default: 20).
            $model->getState('list.ordering');

            // The records of one state when the field asks (state="1": the published ones); every record otherwise.
            $model->setState('filter.state', $state ?? (string) $this->getAttribute('state', '*'));
            $model->setState('filter.search', '');
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);
            $model->setState('list.ordering', $orderBy);
            $model->setState('list.direction', $orderDir);

            $modelItems = $model->getItems();
        } catch (Throwable) {
            return null;
        }

        // A list model answers false when its query failed: not the same as no records.
        return \is_array($modelItems) ? array_values($modelItems) : null;
    }
}
