<?php

declare(strict_types=1);

namespace Modules\Core\Application\Failures;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Modules\Core\Domain\Failures\FailureKind;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Failures as the people using the system see them (user 2026-12-16): each request carries a reference (参照番号,
 * RequestReference) that is written with every log line of it, so an administrator finds the logged error from the
 * number on the screen; an error is classified (FailureKind: whose fault, what to do) — never a stack trace.
 *
 * Livewire requests get the failure as JSON (json()), which Core states.js shows in its error box with 再試行 while
 * the form keeps its input; page requests get the error pages core::errors.* (prepended to the `errors` views).
 */
final class Failures
{
    /** Response header and log context key of the reference. */
    public const HEADER = 'X-Sfk-Ref';

    public const CONTEXT = 'ref';

    /** Outside services: a failure inside them is no fault of the person or of this system's code. */
    private const THIRD_PARTY = [
        'Illuminate\Http\Client\ConnectionException',
        'Illuminate\Http\Client\RequestException',
        'Symfony\Component\Mailer\Exception\TransportExceptionInterface',
        'League\Flysystem\FilesystemException',
        'Aws\Exception\AwsException',
    ];

    /** Characters of a reference: no 0 / O, 1 / I / L, so it can be read out over the phone. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTVWXYZ23456789';

    public static function newReference(): string
    {
        $chars = '';
        for ($i = 0; $i < 8; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return substr($chars, 0, 4).'-'.substr($chars, 4);
    }

    /** The reference of the current request (made by RequestReference; a new one outside a request). */
    public static function reference(): string
    {
        $reference = Context::get(self::CONTEXT);
        if (! is_string($reference) || $reference === '') {
            $reference = self::newReference();
            Context::add(self::CONTEXT, $reference);
        }

        return $reference;
    }

    /** The status the exception is answered with (as Laravel's handler maps it, which runs after the render callbacks). */
    public static function status(Throwable $exception): int
    {
        return match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException => $exception->status() ?? 403,
            $exception instanceof TokenMismatchException => 419,
            $exception instanceof ModelNotFoundException, $exception instanceof RecordsNotFoundException => 404,
            $exception instanceof RequestExceptionInterface => 400,
            default => 500,
        };
    }

    public static function kindOf(Throwable $exception, ?int $status = null): FailureKind
    {
        $status ??= self::status($exception);
        if ($status >= 500 && self::fromOutside($exception)) {
            return FailureKind::ThirdParty;
        }

        return FailureKind::fromStatus($status);
    }

    /**
     * The failure of a Livewire request, for the error box of states.js: what / whose / fix, the reference and whether
     * 再試行 makes sense. null for other requests and for what Livewire handles itself (the inputs' errors).
     */
    public static function json(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->hasHeader('X-Livewire') || $exception instanceof ValidationException || $exception instanceof HttpResponseException) {
            return null;
        }

        $status = self::status($exception);
        $kind = self::kindOf($exception, $status);
        $payload = [...$kind->toArray(), 'status' => $status, 'ref' => self::reference()];
        // for developers only (APP_DEBUG): the message goes to the browser console, never into the page
        if ((bool) config('app.debug')) {
            $payload['debug'] = $exception::class.': '.$exception->getMessage();
        }

        return new JsonResponse(['sfkError' => $payload], $status, [self::HEADER => $payload['ref']]);
    }

    private static function fromOutside(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            foreach (self::THIRD_PARTY as $class) {
                if ($current instanceof $class) {
                    return true;
                }
            }
        }

        return false;
    }
}
