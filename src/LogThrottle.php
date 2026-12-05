<?php

declare(strict_types=1);

namespace Logging;

use Illuminate\Cache\NullStore;
use Illuminate\Log\Logger;
use InvalidArgumentException;
use Monolog\Handler\HandlerInterface;
use Monolog\Logger as Monolog;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Throttled log lines. Keep keys code-owned: a key built from request data is unbounded cache
 * cardinality.
 */
final class LogThrottle
{
    private const ONCE_PREFIX = 'reporting:once:';

    /**
     * The default logger once per $seconds for $key, a discarding one after; a null or sub-1 window
     * never throttles. Exactly once, even across workers: the gate is one Cache::add().
     */
    public static function once(string $key, ?int $seconds): LoggerInterface
    {
        $budget = Budget::of(1, $seconds ?? 0);

        // The manager, not Log::driver(): a bare Log::spy() stubs driver() to return null.
        $logger = app('log');

        if ($budget->isUnlimited()) {
            return $logger;
        }

        try {
            $cache = app('cache')->store(config('cache.limiter'));

            // Repository::add() is always false on a NullStore, which would discard every line.
            $passes = $cache->getStore() instanceof NullStore
                || $cache->add(self::cacheKey($key), true, $budget->seconds);

            return $passes ? $logger : self::discard();
        } catch (Throwable) {
            // Fail open: an outage is when this line matters most.
            return $logger;
        }
    }

    /**
     * As a channel's tap, rate-limits the lines it passes on, per level and call site, by the
     * top-level limit and window, read per line.
     */
    public function __invoke(Logger $logger, string ...$arguments): void
    {
        // A bare tap gets one empty argument. A ':limit,window' budget is refused, not dropped silently.
        if (implode('', $arguments) !== '') {
            throw new InvalidArgumentException(sprintf(
                "LogThrottle tap: takes no arguments, got ':%s'.",
                implode(',', $arguments),
            ));
        }

        $logger->setHandlers(array_map(
            static fn (HandlerInterface $handler): HandlerInterface => new ThrottledHandler($handler),
            $logger->getHandlers(),
        ));
    }

    /**
     * A Logger, not a NullLogger, so withContext() and array messages still work. With no handlers
     * or dispatcher it writes nothing and fires no MessageLogged.
     */
    private static function discard(): LoggerInterface
    {
        return new Logger(new Monolog('reporting'));
    }

    private static function cacheKey(string $key): string
    {
        // Hashed: memcached rejects long keys, and a rejected add() reads as already logged.
        return self::ONCE_PREFIX . hash('xxh128', $key);
    }
}
