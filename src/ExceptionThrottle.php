<?php

declare(strict_types=1);

namespace Logging;

use Illuminate\Cache\RateLimiting\Limit;
use Throwable;
use WeakMap;

/**
 * @internal
 *
 * The handler's throttle callback: it gates in shouldntReport(), ahead of the log write and every
 * reportable.
 */
final class ExceptionThrottle
{
    /** @var WeakMap<Throwable, Limit>|null */
    private static ?WeakMap $overrides = null;

    /** The handler matches throttle callbacks on this parameter's type, so keep it Throwable. */
    public static function for(Throwable $e): Limit
    {
        $config = app(ThrottleConfig::class);

        if (! $config->throttles()) {
            return Limit::none();
        }

        $override = self::takeOverride($e);

        if ($override instanceof Limit) {
            return $override;
        }

        return $config->for($e)->toLimit();
    }

    public static function override(Throwable $e, Limit $limit): void
    {
        self::overrides()[$e] = $limit;
    }

    /**
     * Consumed on read, so it caps one report. Walks getPrevious(): $exceptions->map() replaces the
     * throwable before shouldntReport() runs.
     */
    private static function takeOverride(Throwable $e): ?Limit
    {
        $overrides = self::overrides();

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if (isset($overrides[$current])) {
                $limit = $overrides[$current];
                unset($overrides[$current]);

                return $limit;
            }
        }

        return null;
    }

    /** @return WeakMap<Throwable, Limit> */
    private static function overrides(): WeakMap
    {
        return self::$overrides ??= new WeakMap;
    }
}
