<?php

use App\Models\AbuseFlag;
use App\Models\Link;
use App\Models\LinkFlagScope;
use App\Support\LinkModeration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Until now a link an admin switched off or marked left no trace its owner's form could see. The activity log knows
 * them: a link whose last admin action is "disable" and that is still off is held, and a link whose last mark still
 * shows keeps it. Anything the owner has changed since is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['hop_audit', 'abuse_flags', 'link_flag_scopes', 'links'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        foreach ($this->lastActions(['disable', 'enable']) as $id => $action) {
            $link = $action === 'disable' ? Link::where('status', '!=', Link::STATUS_ACTIVE)->find($id) : null;
            if ($link) {
                // whether it was on is not known any more; an admin who lifts the hold means it to come back
                LinkModeration::hold($link, true);
            }
        }
        foreach ($this->lastActions(['mark_nsfw', 'mark_sensitive', 'unmark_nsfw']) as $id => $action) {
            $level = ['mark_nsfw' => Link::WARNING_ADULT, 'mark_sensitive' => Link::WARNING_SENSITIVE][$action] ?? null;
            $link = $level ? Link::find($id) : null;
            if ($link && $link->content_warning === $level) {
                LinkModeration::mark($link, $level, Link::WARNING_NONE);
            }
        }
    }

    /** @return array<int, string> the last of these actions per link */
    private function lastActions(array $actions): array
    {
        return DB::table('hop_audit')->where('target_type', 'link')->whereIn('action', $actions)
            ->orderBy('id')->pluck('action', 'target_id')->all();
    }

    public function down(): void
    {
        $flags = AbuseFlag::where('subject_type', 'link')->whereIn('action', [AbuseFlag::ACTION_HELD, AbuseFlag::ACTION_MARKED])->pluck('id');
        LinkFlagScope::whereIn('flag_id', $flags)->delete();
        AbuseFlag::whereIn('id', $flags)->delete();
    }
};
