<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    use HasFactory;

    protected $fillable = [
        'body',
        'link_id',
        'user_id',
    ];

    /** Validation: one more note on this link is refused once it has limits.user.max_comments. A new link has none yet. */
    public static function capRule(?Link $link): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($link): void {
            $max = (int) config('limits.user.max_comments');
            if (filled($value) && $link && static::where('link_id', $link->id)->count() >= $max) {
                $fail(__('This link already has :max notes, which is the most it can hold.', ['max' => $max]));
            }
        };
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
