<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when a new Apple identity (`sub`) presents an email that already belongs to a different
 * account. We never silently link — recycled/relay addresses make that an account-takeover vector;
 * the owner must sign in with their existing credentials first, then link Apple from the session.
 */
final class AppleEmailCollisionException extends RuntimeException {}
