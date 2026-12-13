<?php

declare(strict_types=1);

namespace Logging;

use Illuminate\Support\Facades\Context;
use Throwable;

/** report() with scoped context; messages bucketed per call site. */
final class Report
{
    private const ERROR_BUCKET = 'reporting:error';

    /** @param  array<string, mixed>  $context  Scoped to this report. */
    public static function exception(Throwable $e, array $context = []): void
    {
        $context === []
            ? report($e)
            : Context::scope(fn () => report($e), $context);
    }

    /**
     * Reports $message as an OperationalError, bucketed per call site so one noisy caller cannot
     * spend another's budget.
     *
     * @param  array<string, mixed>  $context  Scoped to this report.
     */
    public static function error(string $message, array $context = []): void
    {
        $e = new OperationalError($message);

        ExceptionThrottle::override($e, app(ThrottleConfig::class)->for($e)->toLimit(self::callSite()));

        self::exception($e, $context);
    }

    /** The caller's file and line: bounded by the source, unlike the message. */
    private static function callSite(): string
    {
        $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];

        // eval()'d or native code has no file. One shared bucket beats keying on the message.
        return isset($frame['file'])
            ? self::ERROR_BUCKET . ':' . hash('xxh128', $frame['file'] . ':' . ($frame['line'] ?? 0))
            : self::ERROR_BUCKET;
    }
}
