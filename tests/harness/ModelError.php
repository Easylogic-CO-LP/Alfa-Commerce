<?php

/**
 * A MODEL'S ERROR AS THE SCREEN SHOWS IT.
 *
 * Joomla's controllers print a model's error as markup, so an Alfa model sets it with its names escaped
 * (RefusedException::ofModel(), DeleteRefusedException). A suite that compares it with a sentence of the language file
 * reads it here as the person in front of the page does: its text.
 *
 *   ModelError::shown($model)          // the model's last error
 *   ModelError::shownOf($error)        // one error taken from it, an exception or a text
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

final class ModelError
{
    /**
     * The model's last error, as the screen shows it; '' when it has none.
     *
     * @param object $model The model.
     */
    public static function shown(object $model): string
    {
        return method_exists($model, 'getError') ? self::shownOf($model->getError(null, false)) : '';
    }

    /**
     * One error, as the screen shows it.
     *
     * @param mixed $error An exception or a text; anything else is no error.
     */
    public static function shownOf(mixed $error): string
    {
        $text = $error instanceof Throwable ? $error->getMessage() : (\is_string($error) ? $error : '');

        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
