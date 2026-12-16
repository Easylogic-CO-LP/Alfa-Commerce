<?php

/**
 * TEST ONLY: the two stand-in payment gateways of tests/checkout/pay-again-suite.php, declared by its pa_stubs() once
 * Joomla and Alfa's namespaces are loaded (they extend the component's PaymentsPlugin), in the suite's process and in
 * each of its page processes.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

/**
 * A gateway of the run's own that declares it opens a new payment for an existing order. Asked for its process view,
 * it records the order it was asked for and sends the buyer to an address of the run's own naming that order and the
 * request's language, as a gateway sends the buyer to the payment page it made for the new attempt.
 */
final class PayAgainOpenStub extends \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin
{
    /** The run's mark, in the address of its payment page. */
    public static string $run = '';

    /** @var int[] The orders its process view was asked for. */
    public static array $asked = [];

    public function supportsPayAgain(): bool
    {
        return true;
    }

    public function onOrderProcessView($event): void
    {
        $orderId = $event->getOrder()->id();
        self::$asked[] = $orderId;
        $event->setRedirectUrl('https://pay.invalid/' . self::$run . '/order-' . $orderId . '/' . \Joomla\CMS\Factory::getApplication()->getLanguage()->getTag());
    }

    public function onOrderCompleteView($event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }
}

/** A gateway of the run's own that does not override supportsPayAgain(); it records the orders it was asked for. */
final class PayAgainPlainStub extends \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin
{
    /** @var int[] The orders its process view was asked for. */
    public static array $asked = [];

    public function onOrderProcessView($event): void
    {
        self::$asked[] = $event->getOrder()->id();
    }

    public function onOrderCompleteView($event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }
}
