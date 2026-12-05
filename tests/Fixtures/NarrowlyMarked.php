<?php

declare(strict_types=1);

namespace Logging\Tests\Fixtures;

use RuntimeException;

class NarrowlyMarked extends RuntimeException implements NarrowMarker {}
