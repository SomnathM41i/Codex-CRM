<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

/** Thrown when tenant data is modified during a read-only (platform support) session. */
class ReadOnlyTenantContextException extends RuntimeException {}
