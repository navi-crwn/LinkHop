<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a finding in abuse_flags was about (see App\Support\LinkModeration). One row per flag, kept by LinkHop. */
class LinkFlagScope extends Model
{
    protected $primaryKey = 'flag_id';

    public $incrementing = false;

    protected $fillable = ['flag_id', 'destinations', 'signals', 'before'];

    protected $casts = ['destinations' => 'array', 'signals' => 'array'];
}
