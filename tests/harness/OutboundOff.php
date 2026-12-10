<?php

/**
 * TEST ONLY: no webhook's request of a test process leaves this machine, whatever the suite does and whatever the
 * runner's gates say.
 *
 * WHY THIS EXISTS. The shop's outbound feed posts the changes it owes a webhook to the webhook's address. A process of a
 * suite that runs the delivery (the job, Send test, a tick of the runner) would post to whatever address the webhook
 * holds: one of the run's own, or, from a process whose copies held the shop's receivers, a receiver of the shop's with
 * its secret. The seam and a run keep the shop's receivers out and the runner's gates shut; this keeps the request
 * itself from leaving, in one place, as MailOff keeps a message from leaving.
 *
 * WHAT IT DOES. A webhook's request leaves through one call: WebhookClient::post(), the one transport of the outbound
 * delivery (OutboundDelivery's default, which the delivery job and Send test use), and its request is sent by curl_exec()
 * in the Outbound namespace. This file defines curl_exec() in that namespace, which PHP calls in place of the global one
 * for every unqualified call made there: it sends nothing, records the address (OutboundOff::refused()), and answers
 * false, so the client reports no answer (status 0) and the delivery keeps the change owed. The rule is that no request
 * leaves this machine: a request whose address is a loopback address written as a literal (127.0.0.0/8, ::1) does not
 * leave it, and goes as it is (a suite's own receiver, as tests/outbound/receiver-suite.php proves the client against;
 * the shop's address guard refuses such an address for every real delivery). A name is never taken for this machine,
 * localhost among them: where a name leads is not read here, so a request to one is stopped and recorded as every other
 * is. The address guard's lookup of a name is not a request and is left as it is, and no other namespace's curl is
 * touched (the media fetched by address among them). With a record file, the refusals of every process that names it are kept there together (RECORD,
 * in the environment, which the processes a process starts inherit).
 *
 * WHO LOADS IT. Every PHP process of a suite that SuiteRun runs, first (tests/harness/SuiteStart.php), before any class of
 * the product is loaded: the function must stand before the client's first request. A REST request loads it in its own
 * process (tests/harness/ApiCallWorker.php). tests/setup/outbound-off-suite.php proves it.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound {
    /**
     * In place of curl_exec() for the outbound feed's requests: a request that would leave this machine is not sent, its
     * address recorded; one to a loopback address written as a literal does not leave it, and goes as it is.
     *
     * @param \CurlHandle $handle The request, as WebhookClient::post() made it.
     *
     * @return string|bool False when it was not sent: no answer came.
     */
    function curl_exec(\CurlHandle $handle): string|bool
    {
        $url = (string) \curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if (filter_var($host, FILTER_VALIDATE_IP) !== false && (str_starts_with($host, '127.') || $host === '::1')) {
            return \curl_exec($handle);
        }

        \OutboundOff::refuse(url: $url);

        return false;
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;

    final class OutboundOff
    {
        /** The environment variable that names the record file to the processes this one starts. */
        public const RECORD = 'ALFA_OUTBOUND_OFF_RECORD';

        /** @var list<string> The requests refused in this process, when no record file is named. */
        private static array $refused = [];

        /**
         * A request refused: kept in the record file the environment names, or in this process.
         *
         * @param string $url The address it was for.
         */
        public static function refuse(string $url): void
        {
            $line = 'a webhook\'s request refused, outbound off: POST ' . $url . ', in process ' . getmypid();
            $record = getenv(self::RECORD);

            if (\is_string($record) && $record !== '') {
                file_put_contents($record, $line . "\n", FILE_APPEND | LOCK_EX);

                return;
            }

            self::$refused[] = $line;
        }

        /**
         * Every request refused: those of every process that named the record file, or this process's own.
         *
         * @return list<string>
         */
        public static function refused(): array
        {
            $record = getenv(self::RECORD);

            if (\is_string($record) && $record !== '') {
                return is_file($record) ? (file($record, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
            }

            return self::$refused;
        }
    }
}
