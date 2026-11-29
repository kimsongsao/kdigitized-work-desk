<?php

namespace App\Services\Projects;

use RuntimeException;

/**
 * Thrown when an uploaded file is not a readable project template.
 */
class InvalidSpreadsheetException extends RuntimeException {}
