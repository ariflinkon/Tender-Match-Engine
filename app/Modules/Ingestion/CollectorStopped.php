<?php

namespace App\Modules\Ingestion;

use RuntimeException;

/** The source refused us, or is paused. Only a person may start it again. */
final class CollectorStopped extends RuntimeException {}
