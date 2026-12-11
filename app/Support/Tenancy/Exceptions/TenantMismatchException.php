<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

/** Thrown when a record would be written into an organization other than the current one. */
class TenantMismatchException extends RuntimeException {}
