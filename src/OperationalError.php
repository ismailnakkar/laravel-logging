<?php

declare(strict_types=1);

namespace Logging;

use RuntimeException;

/** The throwable Report::error() reports. */
final class OperationalError extends RuntimeException {}
