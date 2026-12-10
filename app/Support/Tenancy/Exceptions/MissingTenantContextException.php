<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

/** Thrown when tenant data is written without an organization context. */
class MissingTenantContextException extends RuntimeException {}
