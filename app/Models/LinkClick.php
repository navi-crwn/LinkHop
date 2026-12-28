<?php

namespace App\Models;

use App\Support\VisitorHash;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LinkClick extends Model
{
    use HasFactory;

    protected $fillable = [
        'link_id',
        'referer',
        'ip_address',
        'visitor_hash',
        'source',
        'in_app',
        'country',
        'country_name',
        'city',
        'region',
        'isp',
        'is_proxy',
        'proxy_type',
        'proxy_confidence',
        'user_agent',
        'variant',
        'clicked_at',
    ];

    protected $casts = [
        'clicked_at' => 'datetime',
        'is_proxy' => 'boolean',
    ];

    protected $hidden = ['ip_address', 'visitor_hash'];

    /**
     * No longer written: this hash is the same every day, so it could tie one person's visits together. Rows from
     * before that (clicks:purge deletes them after 30 days) still hold it. Unique visitors come from visitor_hash.
     */
    protected function ipAddress(): Attribute
    {
        return Attribute::set(fn (?string $value) => VisitorHash::make($value));
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }
}
