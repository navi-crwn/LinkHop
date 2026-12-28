<?php

namespace App\Models;

use App\Support\ActivityText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'model',
        'model_id',
        'description',
        'ip_address',
        'user_agent',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The entry in the reader's language; `description` stays English, as it is stored. */
    public function text(): string
    {
        return ActivityText::translate((string) $this->description);
    }

    public static function log(string $action, string $model, ?int $modelId, string $description): void
    {
        if (! auth()->check()) {
            return;
        }
        self::logFor((int) auth()->id(), $action, $model, $modelId, $description);
    }

    /** The same entry in someone else's log: an admin's change to a member's link is shown to that member too. */
    public static function logFor(int $userId, string $action, string $model, ?int $modelId, string $description): void
    {
        self::create([
            'user_id' => $userId,
            'action' => $action,
            'model' => $model,
            'model_id' => $modelId,
            'description' => $description,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
