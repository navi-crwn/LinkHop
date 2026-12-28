<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\HubAccounts;

/**
 * An admin restored an account while the hub could not be asked, so the other apps still refuse it. This asks again for
 * a week, and stops when the account was suspended once more in the meantime.
 */
class ActivateAtHub extends SuspendAtHub
{
    protected function stillWanted(User $user): bool
    {
        return ! $user->isSuspended();
    }

    protected function ask(HubAccounts $hub, User $user): string
    {
        return $hub->activate($user, $this->reason);
    }
}
