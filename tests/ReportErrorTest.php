<?php

declare(strict_types=1);

namespace Logging\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Exceptions;
use Logging\OperationalError;
use Logging\Report;
use Logging\Tests\Fixtures\MappedTo;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

class ReportErrorTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('reporting.limit', 1);
        $app['config']->set('reporting.window', 300);
    }

    /** Separate call sites: the file and line are the bucket. */
    private function fromFirstSite(): void
    {
        Report::error('first site');
    }

    private function fromSecondSite(): void
    {
        Report::error('second site');
    }

    #[Test]
    public function it_reports_the_message_as_a_throwable(): void
    {
        $this->captureReports();

        Report::error('the feed is stale');

        $this->assertCount(1, $this->reported);
        $this->assertInstanceOf(OperationalError::class, $this->reported[0]);
        $this->assertSame('the feed is stale', $this->reported[0]->getMessage());
    }

    #[Test]
    public function it_still_reports_when_the_limiter_store_throws(): void
    {
        $this->captureReports();
        $this->breakRateLimiter();

        Report::error('the feed is stale');

        $this->assertCount(1, $this->reported);
    }

    #[Test]
    public function one_call_site_shares_one_budget(): void
    {
        $this->captureReports();

        foreach (range(1, 5) as $ignored) {
            $this->fromFirstSite();
        }

        $this->assertCount(1, $this->reported);
    }

    #[Test]
    public function separate_call_sites_do_not_spend_each_others_budget(): void
    {
        $this->captureReports();

        foreach (range(1, 5) as $ignored) {
            $this->fromFirstSite();
        }

        foreach (range(1, 5) as $ignored) {
            $this->fromSecondSite();
        }

        $this->assertSame(
            ['first site', 'second site'],
            array_map(static fn (Throwable $e): string => $e->getMessage(), $this->reported),
        );
    }

    #[Test]
    public function a_call_sites_bucket_survives_exception_mapping(): void
    {
        // Wider than the call site's 1, so only its bucket can hold the mapped reports to one.
        config(['reporting.classes' => [MappedTo::class => ['limit' => 3]]]);
        Exceptions::map(fn (OperationalError $e): MappedTo => new MappedTo('mapped', 0, $e));
        $this->captureReports();

        foreach (range(1, 3) as $ignored) {
            $this->fromFirstSite();
        }

        $this->assertCount(1, $this->reported);
        $this->assertInstanceOf(MappedTo::class, $this->reported[0]);
    }

    #[Test]
    public function it_scopes_context_onto_the_report_and_restores_it(): void
    {
        $seen = null;
        app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$seen): bool {
            $seen = Context::all();

            return false;
        });

        Report::error('origin denied', ['origin' => 'example.test']);

        $this->assertSame(['origin' => 'example.test'], $seen);
        $this->assertSame([], Context::all());
    }

    #[Test]
    public function a_classes_entry_budgets_it_like_any_other_throwable(): void
    {
        config(['reporting.classes' => [OperationalError::class => ['limit' => 3, 'window' => 300]]]);
        $this->captureReports();

        foreach (range(1, 6) as $ignored) {
            $this->fromFirstSite();
        }

        $this->assertCount(3, $this->reported);
    }

    #[Test]
    public function the_gate_being_off_reports_every_one(): void
    {
        config(['reporting.throttle' => false]);
        $this->captureReports();

        foreach (range(1, 4) as $ignored) {
            $this->fromFirstSite();
        }

        $this->assertCount(4, $this->reported);
    }
}
