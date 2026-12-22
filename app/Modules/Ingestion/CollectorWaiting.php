<?php

namespace App\Modules\Ingestion;

use RuntimeException;

/** Not now: the portal is down, or today's request cap is used. The run goes on later or ends. */
final class CollectorWaiting extends RuntimeException {}
