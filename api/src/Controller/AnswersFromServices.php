<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Service\BatchRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentWords;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Document\JsonapiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Router\ApiRouter;
use Joomla\CMS\Serializer\JoomlaSerializer;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Throwable;
use Tobscure\JsonApi\Collection;
use Tobscure\JsonApi\Resource;

/**
 * The answers of a REST controller that writes through a core service: the record or the list as a JSON:API document,
 * the service's refusals as errors (each with its JSON pointer, the first refusal's status), its failures as a 500 in
 * plain words with the reason in the log ({@see self::attempt()}), the keys a body does not take as meta.warnings
 * (code not_a_field), the ids the route names, a 202 naming the task it queued, and a page's text as plain words.
 *
 * @since  3.0.0
 */
trait AnswersFromServices
{
    /**
     * Put a record or a list in the answer, with its status and the warnings of the request.
     *
     * @param array<string, mixed>|list<array<string, mixed>> $data A record's attributes (with its id), or a list of them.
     * @param list<array<string, string>> $warnings The warnings: code, title and pointer.
     *
     * @return static
     *
     * @since  3.0.0
     */
    protected function answer(array $data, int $status = 200, array $warnings = [])
    {
        $document = $this->app->getDocument();

        if (!$document instanceof JsonapiDocument) {
            throw new Save('The answer could not be written.', 500);
        }

        $serializer = new JoomlaSerializer($this->contentType);
        $document->setData(array_is_list($data) && ($data === [] || \is_array($data[0]))
            ? new Collection(array_map(static fn (array $row): object => (object) $row, $data), $serializer)
            : new Resource((object) $data, $serializer));
        $this->app->setHeader('status', (string) $status, true);

        if ($warnings !== []) {
            $this->app->getDocument()->addMeta('warnings', $warnings);
        }

        return $this;
    }

    /**
     * Answer the refusals: the first refusal's status, one error each with its JSON pointer. Nothing was written, and a
     * request that could have saved something says so after each sentence (one that says nothing was saved or changed
     * already, as a failure's does, stands as it is); a read (GET, HEAD) saves nothing, so its sentences stand alone. A
     * refusal that waits for a confirmation ends with how to send it ({@see Refusal::$confirm}), after everything else.
     * Where no JSON:API document can carry them (the controller driven outside the API's own request), the refusals are
     * raised as a refused save with the same status and words.
     *
     * @param list<Refusal> $refusals The refusals.
     *
     * @return static
     *
     * @since  3.0.0
     */
    protected function refuse(array $refusals)
    {
        $document = $this->app->getDocument();
        $errors = [];
        $reads = \in_array(strtoupper((string) $this->input->getMethod()), ['GET', 'HEAD'], true);

        foreach ($refusals as $refusal) {
            // A sentence the page shows inside another may have no full stop of its own (The item no longer exists).
            $sentence = rtrim($refusal->placed());
            $sentence = preg_match('/[.!?:]$/u', $sentence) === 1 ? $sentence : $sentence . '.';
            $said = $reads || $refusal->status === Refusal::FAILED || str_ends_with($sentence, 'Nothing was saved.') || str_ends_with($sentence, 'Nothing was changed.');
            $title = $said ? $sentence : $sentence . ' Nothing was saved.';
            $errors[] = ['title' => $refusal->confirm === '' ? $title : $title . ' ' . $refusal->confirm, 'code' => $refusal->status]
                + ($refusal->pointer === '' ? [] : ['source' => ['pointer' => $refusal->pointer]]);
        }

        if (!$document instanceof JsonapiDocument) {
            throw new Save(implode(' ', array_column($errors, 'title')), $refusals[0]->status ?? Refusal::INVALID);
        }

        $document->setErrors($errors);
        $this->app->setHeader('status', (string) ($refusals[0]->status ?? Refusal::INVALID), true);

        return $this;
    }

    /**
     * Do a service's work, and tell its refusal from its failure: the one way a route answers what a service throws.
     *
     * A refusal is the service's answer to the request, and the caller reads it: it is known by its type
     * ({@see RefusedException}, {@see DeleteRefusedException}, {@see OrderCurrencyException}, Joomla's own 403, 404 and
     * refused save) or by the domain's own reading ($refusal), and keeps its words and its 4xx. Everything else is a
     * failure: a 500 in plain words, its reason in the log ({@see self::failed()}), because the text of a failure is
     * the database's or the server's.
     *
     * @param callable(): mixed $work The work.
     * @param string $what What was not done, for the log ("Discount #5: its reach was not checked over REST").
     * @param (callable(Throwable): string)|string $failed The failure's sentence, as a language key: one that says
     *                                                     nothing was done only where that is so.
     * @param (callable(Throwable): ?Throwable)|null $refusal The domain's own reading of what was thrown: the refusal
     *                                                        to answer, or null for a failure.
     * @param string $category The log's category.
     *
     * @return mixed What the work answers.
     *
     * @throws Throwable The refusal, or the failure as a {@see Save} of status 500.
     *
     * @since  3.0.0
     */
    protected function attempt(callable $work, string $what, callable|string $failed = 'COM_ALFA_API_NOT_FINISHED', ?callable $refusal = null, string $category = 'com_alfa'): mixed
    {
        try {
            return $work();
        } catch (Throwable $e) {
            throw ($refusal === null ? null : $refusal($e)) ?? match (true) {
                $e instanceof Save, $e instanceof RefusedException, $e instanceof OrderCurrencyException, $e instanceof NotAllowed, $e instanceof ResourceNotFound => $e,
                $e instanceof DeleteRefusedException => new Save($e->plain, Refusal::CONFLICT, $e),
                default => $this->failed(failure: $e, what: $what, sentence: StaffWords::of(\is_string($failed) ? $failed : $failed($e)), category: $category),
            };
        }
    }

    /**
     * Do a document's work ({@see self::attempt()}): a refusal of the issuer, of the stock or of a plugin that answers
     * onDocumentBeforeIssue is 409 in its own words; a failure is 500 in a sentence that sends the caller to the
     * order's documents, since the document may be there.
     *
     * @param callable(): mixed $work The work.
     * @param string $what What was not done, for the log.
     *
     * @return mixed What the work answers.
     *
     * @throws Throwable The refusal, or the failure as a {@see Save} of status 500.
     *
     * @since  3.0.0
     */
    protected function attemptDocument(callable $work, string $what): mixed
    {
        return $this->attempt(
            work: $work,
            what: $what,
            failed: static fn (Throwable $e): string => match (true) {
                MysqlError::stopped($e) => 'COM_ALFA_DOCUMENTS_FAILED_DATABASE',
                DocumentWords::own($e) === '' => 'COM_ALFA_DOCUMENTS_FAILED_UNKNOWN',
                default => 'COM_ALFA_API_NOT_FINISHED',
            },
            refusal: static function (Throwable $e): ?Save {
                $words = DocumentWords::refused($e);

                return $words === '' ? null : new Save($words, Refusal::CONFLICT, $e);
            },
            category: 'com_alfa.documents',
        );
    }

    /**
     * The failure a model's error holds, or null when it is a refusal or none. A model refuses with an exception made
     * for it ({@see RefusedException}, {@see DeleteRefusedException}, {@see BatchRefusedException}) or with a sentence,
     * as Joomla's models and the plugins write one; any other exception in its place is what stopped the work, and is
     * answered as {@see self::attempt()} answers one thrown.
     *
     * @param mixed $error The model's error, as getError(null, false) gives it.
     *
     * @since  3.0.0
     */
    protected static function failureOf(mixed $error): ?Throwable
    {
        return match (true) {
            $error instanceof RefusedException, $error instanceof DeleteRefusedException, $error instanceof BatchRefusedException => null,
            default => $error instanceof Throwable ? $error : null,
        };
    }

    /**
     * A failure as the answer says it: 500 with a plain sentence, the reason in the log. A failure that brings its own
     * sentence ({@see FailedException}) is answered with that one, its reason being in the log already.
     *
     * @param Throwable $failure What was thrown, or what a model gave as its error.
     * @param string $what What was not done, for the log.
     * @param string $sentence What the answer says.
     * @param string $category The log's category.
     *
     * @since  3.0.0
     */
    protected function failed(Throwable $failure, string $what, string $sentence, string $category = 'com_alfa'): Save
    {
        if ($failure instanceof FailedException) {
            return new Save($failure->sentence, 500, $failure);
        }

        try {
            AlfaLog::register();
            Log::add(
                $what . ': ' . $failure::class . ' at ' . basename($failure->getFile()) . ':' . $failure->getLine() . ': ' . ErrorText::of($failure),
                Log::ERROR,
                $category,
            );
        } catch (Throwable) {
            // A log that cannot be written leaves the answer as it is.
        }

        return new Save($sentence, 500, $failure);
    }

    /**
     * The JSON object the request sent; a body of another shape answers 422.
     *
     * @param string $example A body the route takes, for the sentence.
     *
     * @throws Save When the body is not a JSON object (422).
     *
     * @since  3.0.0
     */
    protected function bodyObject(string $example): array
    {
        $body = json_decode((string) $this->input->json->getRaw(), true);

        if (!\is_array($body) || ($body !== [] && array_is_list($body))) {
            throw new Save('Send a JSON object, ' . $example . '. Nothing was saved.', 422);
        }

        return $body;
    }

    /**
     * The warnings of the keys a body sends that the route does not take: they are left out.
     *
     * @param array $body The body.
     * @param list<string> $keys The keys the route takes.
     * @param string $what What the body is, for the sentence ("a value").
     *
     * @return list<array<string, string>>
     *
     * @since  3.0.0
     */
    protected function unknownKeys(array $body, array $keys, string $what, string $pointer = ''): array
    {
        $warnings = [];

        foreach (array_diff(array_map('strval', array_keys($body)), $keys) as $key) {
            $warnings[] = ['code' => 'not_a_field', 'title' => $key . ' is not a key of ' . $what . '; it was left out.', 'pointer' => $pointer . '/' . $key];
        }

        return $warnings;
    }

    /**
     * A translations object, {"en_gb": {"name": "White"}}, as the flat keys the services take (name_en_gb): a language
     * that is not one of the shop's content languages is refused, a text the object does not take is a warning.
     *
     * @param mixed $translations The object sent.
     * @param list<string> $texts The texts each language takes.
     *
     * @return array{0: array<string, string>, 1: list<Refusal>, 2: list<array<string, string>>} The fields, the refusals, the warnings.
     *
     * @since  3.0.0
     */
    protected function translationFields(mixed $translations, array $texts, string $pointer = '/translations'): array
    {
        if (!\is_array($translations) || ($translations !== [] && array_is_list($translations))) {
            return [[], [new Refusal(code: 'invalid', sentence: 'send an object of language to texts, {"en_gb": {"name": "White"}}.', pointer: $pointer)], []];
        }

        $languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
        $fields = $refusals = $warnings = [];

        foreach ($translations as $tag => $values) {
            $key = MultilingualHelper::normaliseTag(tag: (string) $tag);

            if (!\is_array($values) || !\in_array($key, $languages, true)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send the texts of a content language of the shop (' . implode(', ', $languages) . ').', pointer: $pointer . '/' . $tag);

                continue;
            }

            foreach ($values as $text => $value) {
                if (!\in_array((string) $text, $texts, true)) {
                    $warnings[] = ['code' => 'not_a_field', 'title' => $text . ' is not a text the record takes; it was left out.', 'pointer' => $pointer . '/' . $tag . '/' . $text];
                } elseif (!\is_string($value)) {
                    $refusals[] = new Refusal(code: 'invalid', sentence: 'send text.', pointer: $pointer . '/' . $tag . '/' . $text);
                } else {
                    $fields[$text . '_' . $key] = trim($value);
                }
            }
        }

        return [$fields, $refusals, $warnings];
    }

    /**
     * Name the task of the request in Location, at its full address as a record's ({@see self::routeAddress()}:
     * https://shop.example/api/index.php/v1/alfa/tasks/{id}), and give the answer its status: 202 for work the
     * request queued, whose own work follows; 201 for a task the request made and answers. Retry-After, when given,
     * says in how many seconds to ask the task again. The one way an answer names its task; called after the answer's
     * body is set (answer() or the view), since its status is the one the client gets.
     *
     * @param int $job The task.
     * @param int $status 202 or 201.
     * @param int $retryAfter Seconds before asking the task again; 0 sends none.
     *
     * @since  3.0.0
     */
    protected function acceptedFor(int $job, int $status = 202, int $retryAfter = 0): void
    {
        // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx, and the
        // status set after it puts the answer's own back (the headers go out in the order they were set).
        $this->app->setHeader('Location', $this->routeAddress(route: 'v1/alfa/tasks/' . $job), true);

        if ($retryAfter > 0) {
            $this->app->setHeader('Retry-After', (string) $retryAfter, true);
        }

        $this->app->setHeader('status', (string) $status, true);
    }

    /**
     * Name the record the request created in Location, at its full address ({@see self::routeAddress()}). The one way an
     * answer names a record it created.
     *
     * @param string $route The record's route: v1/alfa/items/12, v1/alfa/items/12/options/40.
     *
     * @since  3.0.0
     */
    protected function createdAt(string $route): void
    {
        $this->app->setHeader('Location', $this->routeAddress(route: $route), true);
    }

    /**
     * A route's full address in the form the request was made in: the request's own address with the route put in
     * place of the request's (a client that called api/index.php/v1/... is answered api/index.php/v1/..., one behind a
     * rewrite that leaves index.php out is answered without it). The one way an answer names an address, a record's
     * and a task's alike.
     *
     * @param string $route The route: v1/alfa/items/12, v1/alfa/tasks/40.
     *
     * @since  3.0.0
     */
    protected function routeAddress(string $route): string
    {
        $address = rtrim(Uri::current(), '/');
        $root = substr($address, 0, \strlen($address) - \strlen($this->requestRoute()));

        return $root . ltrim($route, '/');
    }

    /**
     * The route the request was made to, as the API's router read it: v1/alfa/items/12/copy.
     *
     * @since  3.0.0
     */
    protected function requestRoute(): string
    {
        return trim(Factory::getContainer()->get(ApiRouter::class)->getRoutePath(), '/');
    }

    /**
     * A text written for a page (a language string may carry HTML and entities), as plain words.
     *
     * @param string $text The text.
     *
     * @since  3.0.0
     */
    protected static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * One of the ids the route names.
     *
     * @since  3.0.0
     */
    protected function routeId(string $name): int
    {
        return max(0, (int) RequestScalar::int($this->routeInput(), $name, 0));
    }

    /**
     * One of the words the route names, as a tile's key in v1/alfa/dashboard/tiles/:tile/recheck; '' when it names none.
     *
     * @since  3.0.0
     */
    protected function routeText(string $name): string
    {
        return trim(RequestScalar::string($this->routeInput(), $name));
    }

    /**
     * Where the route's variables are: Joomla's API application hands a POST's route variables over with its posted data,
     * any other request's with the query.
     *
     * @since  3.0.0
     */
    private function routeInput(): Input
    {
        return strtoupper((string) $this->input->getMethod()) === 'POST' ? $this->input->post : $this->input;
    }
}
