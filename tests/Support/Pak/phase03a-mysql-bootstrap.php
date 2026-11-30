<?php

declare(strict_types=1);

use Tests\Support\Pak\Phase03aMariaDbSafety;

// Check process environment before Composer/Laravel can load application .env values.
require_once __DIR__.'/Phase03aMariaDbSafety.php';

Phase03aMariaDbSafety::assertEnvironment();

require dirname(__DIR__, 3).'/vendor/autoload.php';
