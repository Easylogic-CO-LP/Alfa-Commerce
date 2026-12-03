<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Payments\PaymentCheckupEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\PaymentCheckupHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;

/**
 * A payment method's checkup over the REST API: its Check connection, through the code the button runs and with its
 * permission (Payment Methods: Edit), because it spends the merchant's credentials on a call to the provider.
 *
 * @since  2.3.0
 */
class PaymentcheckupController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the answer.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'paymentcheckup';

    /**
     * The view the answer uses.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'paymentcheckup';

    /**
     * What the task asks: Payment Methods: Edit, as the button.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return $task === 'check' ? ApiTaskAccess::asks(AlfaHelper::permissionName(section: 'payments', action: 'edit')) : null;
    }

    /**
     * POST v1/alfa/paymentmethods/:id/checkup {"variant"?}: the checkup card's Check connection
     * (PaymentCheckupHelper::card()): the method's gateway plugin contacts its provider with the saved settings of the
     * card's credential set (variant: sandbox or live; general, the default, for a method without sets) and answers
     * its steps, each with its title, status (done, todo, failed, manual, unavailable), help as plain text with the
     * site's addresses in place, and detail. The card's progress counts the done steps of those done, todo and failed. The answer carries them with the notice the card shows
     * instead of steps (plugin off, no checkup offered, a failure while answering), whether the plugin offers the
     * check and when it last checked, the webhook and return addresses the provider must know, and whether this set is
     * the one new payments use (active). Refused: a variant that is not one (422 at /variant); a method that does not
     * exist 404.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such method (404).
     *
     * @since  2.3.0
     */
    public function check()
    {
        $methodId = $this->routeId(name: 'id');
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($methodId <= 0 || (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_payments') . ' WHERE ' . $db->quoteName('id') . ' = ' . $methodId)->loadResult() === 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        // The variant is optional: a request with no body checks the general card.
        $body = trim((string) $this->input->json->getRaw()) === '' ? [] : $this->bodyObject(example: '{"variant": "live"}');
        $warnings = $this->unknownKeys(body: $body, keys: ['variant'], what: 'a payment checkup');
        $variant = $body['variant'] ?? 'general';

        if (!\is_string($variant) || !\in_array($variant, PaymentCheckupEvent::VARIANTS, true)) {
            return $this->refuse(refusals: [new Refusal(code: 'invalid', sentence: 'variant: one of ' . implode(', ', PaymentCheckupEvent::VARIANTS) . '.', pointer: '/variant')]);
        }

        $card = PaymentCheckupHelper::card(methodId: $methodId, variant: $variant, check: true);

        return $this->answer(data: [
            'id' => $methodId,
            'variant' => $variant,
            'active' => $card['active'],
            'notice' => $card['notice'] !== '' ? $card['notice'] : null,
            'steps' => array_map(static fn (array $step): array => [
                'title' => self::plain($step['title']),
                'status' => $step['status'],
                'help' => $step['help'] === '' ? null : self::plain(strtr($step['help'], ['{webhook}' => $card['webhook'], '{return}' => $card['return']])),
                'detail' => $step['detail'] === '' ? null : $step['detail'],
            ], array_values($card['steps'])),
            'offered' => $card['offered'],
            'checked' => $card['checked'] !== '' ? $card['checked'] : null,
            'webhook' => $card['webhook'] !== '' ? $card['webhook'] : null,
            'return' => $card['return'] !== '' ? $card['return'] : null,
        ], warnings: $warnings);
    }

    /**
     * A text of the card as plain text: a gateway's step help may carry markup.
     *
     * @param string $text The text, with its markup.
     *
     * @since  2.3.0
     */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
