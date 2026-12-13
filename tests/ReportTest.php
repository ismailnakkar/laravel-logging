<?php

declare(strict_types=1);

namespace Logging\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Context;
use Logging\Report;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Throwable;

class ReportTest extends TestCase
{
    #[Test]
    public function it_adds_context_for_that_report_only(): void
    {
        $seen = null;
        app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$seen): bool {
            $seen = Context::all();

            return false;
        });

        Report::exception(new RuntimeException('boom'), ['analyzer' => 'NetworkAnalyzer']);

        $this->assertSame(['analyzer' => 'NetworkAnalyzer'], $seen);
        $this->assertSame([], Context::all(), 'context must be restored, or a loop leaks it');
    }

    #[Test]
    public function it_restores_context_even_when_reporting_throws(): void
    {
        Context::add('outer', 'kept');

        app(ExceptionHandler::class)->reportable(function (Throwable $e): never {
            throw new RuntimeException('reporting blew up');
        });

        try {
            Report::exception(new RuntimeException('boom'), ['inner' => 'scoped']);
        } catch (RuntimeException) {
            // The handler rethrows.
        }

        $this->assertSame(['outer' => 'kept'], Context::all());
    }

    #[Test]
    public function without_context_it_is_just_report(): void
    {
        config(['reporting.limit' => 2, 'reporting.window' => 300]);
        $this->captureReports();

        foreach (range(1, 4) as $i) {
            Report::exception(new RuntimeException("boom {$i}"));
        }

        $this->assertCount(2, $this->reported);
    }
}
