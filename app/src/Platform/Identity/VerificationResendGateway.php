<?php
declare(strict_types=1);

namespace Architex\Platform\Identity;

/**
 * Re-issues an email verification link for an account that is still pending.
 * Callers must not reveal whether the address exists or is pending.
 */
interface VerificationResendGateway
{
    public function resendVerification(string $email): void;
}
