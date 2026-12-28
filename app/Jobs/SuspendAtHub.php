<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\HubAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * abuse:scan suspended an account while the hub could not be asked, so the other apps do not know yet. This asks again
 * for a week, and stops when somebody has lifted the suspension in the meantime.
 */
class SuspendAtHub implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 30;

    /** @var list<int> seconds between tries; the last one repeats */
    public array $backoff = [600, 1800, 3600, 10800, 21600];

    public function __construct(public readonly int $userId, public readonly string $reason) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDays(7);
    }

    public function handle(HubAccounts $hub): void
    {
        $user = User::find($this->userId);
        if (! $user || ! $user->isSuspended()) {
            return;
        }
        $answer = $hub->suspend($user, $this->reason);
        if ($answer === HubAccounts::UNAVAILABLE) {
            throw new RuntimeException("The hub could not be asked to suspend account {$this->userId}; trying again later.");
        }
        if ($answer !== HubAccounts::DONE) {
            Log::warning('the hub refused to suspend an account that is suspended here', ['user_id' => $this->userId, 'answer' => $answer]);
        }
    }
}
