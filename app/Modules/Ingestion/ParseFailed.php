<?php

namespace App\Modules\Ingestion;

use RuntimeException;

/** The page does not look as expected. Nothing from it may be saved. */
final class ParseFailed extends RuntimeException {}
