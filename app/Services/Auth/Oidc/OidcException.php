<?php

namespace App\Services\Auth\Oidc;

use RuntimeException;

/**
 * Thrown when an OpenID Connect identity provider cannot be used: unreachable, misconfigured or not allowed.
 */
class OidcException extends RuntimeException {}
