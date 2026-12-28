<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Folder;
use App\Models\Link;
use App\Models\LinkImportRun;
use App\Models\RetiredSlug;
use App\Models\Tag;
use App\Models\User;
use App\Services\QuotaService;
use App\Support\ImportTakenOver;
use App\Support\LinkImport;
use App\Support\LinkLimits;
use Hop\Safety\LinkSafety;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Import links from a CSV file: upload, preview with a verdict for every row, then confirm. The checked rows wait
 * on the server (cache, 30 minutes, this account only) between the two steps; nothing leaves the app.
 */
class LinkImportController extends Controller
{
    use HandlesSlugs;

    private const KEEP_MINUTES = 30;

    public function show(Request $request)
    {
        $preview = $run = $rows = null;
        $result = session('import_result');
        if (($token = $this->token($request->query('preview'))) !== '') {
            $rows = Cache::get($this->cacheKey($request, $token));
            $run = LinkImportRun::of((int) $request->user()->id, $token);
            if ($rows === null && $run === null) {
                return redirect()->route('links.import')->withErrors(['file' => __('The preview has expired. Upload the file again.')]);
            }
            if ($run?->finished_at) {
                $result = $run->result($rows);
                $run = null;
            } elseif ($run === null) {
                $preview = ['token' => $token, 'rows' => $rows, 'counts' => collect($rows)->countBy('status')->all()];
            }
        }

        return view('links-import', [
            'preview' => $preview,
            'result' => $result,
            'run' => $run,
            'runRows' => $run ? $rows : null,
            'maxRows' => LinkImport::MAX_ROWS,
        ]);
    }

    public function sample()
    {
        return response(LinkImport::sample(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="linkhop-import-sample.csv"',
        ]);
    }

    public function preview(Request $request)
    {
        // Back to the upload form on its own: a file that was refused must not leave the preview of an earlier one standing.
        $refused = fn (string $why) => redirect()->route('links.import')->withErrors(['file' => $why]);
        $check = Validator::make($request->all(), ['file' => ['required', 'file', 'max:'.(LinkImport::MAX_BYTES / 1024), 'extensions:csv,txt']], [
            'file.required' => __('Choose a CSV file.'),
            'file.max' => __('The file is too large (512 KB at most).'),
            'file.extensions' => __('Choose a file that ends in .csv.'),
        ]);
        if ($check->fails()) {
            return $refused($check->errors()->first('file'));
        }
        @set_time_limit(120);
        $parsed = LinkImport::parse((string) file_get_contents($request->file('file')->getRealPath()));
        if ($parsed['error']) {
            return $refused($parsed['error']);
        }
        $token = Str::random(32);
        Cache::put($this->cacheKey($request, $token), LinkImport::check($request->user(), $parsed['rows']), now()->addMinutes(self::KEEP_MINUTES));

        return redirect()->route('links.import', ['preview' => $token]);
    }

    /**
     * Create the links of a checked file. Only one request works on an import at a time, and how far it got is saved
     * with every link (LinkImportRun), so a second click makes nothing twice and a cut import goes on where it stopped.
     */
    public function commit(Request $request)
    {
        $token = $this->token($request->input('token'));
        $user = $request->user();
        $rows = $token === '' ? null : Cache::get($this->cacheKey($request, $token));
        if ($rows === null) {
            // The rows are gone; an import that had started can still say what it did.
            return $token !== '' && LinkImportRun::of((int) $user->id, $token)
                ? redirect()->route('links.import', ['preview' => $token])
                : redirect()->route('links.import')->withErrors(['file' => __('The preview has expired. Upload the file again.')]);
        }
        $run = LinkImportRun::claim((int) $user->id, $token, $request->boolean('allow_duplicates'));
        if ($run === null) {
            return redirect()->route('links.import', ['preview' => $token]);
        }
        @set_time_limit(120);
        // kept long enough to go on with, should this request be cut off
        Cache::put($this->cacheKey($request, $token), $rows, now()->addMinutes(self::KEEP_MINUTES));
        $before = $run->created;
        $finished = false;
        try {
            $finished = $this->createLinks($user, $rows, $run);
        } finally {
            $run->release($finished);
            $made = $run->refresh()->created - $before;
            if ($made > 0) {
                ActivityLog::log('created', 'Link', null, "Imported {$made} links from a CSV file");
            }
        }

        return $finished
            ? redirect()->route('links.import')->with('import_result', $run->result($rows))
            : redirect()->route('links.import', ['preview' => $token]);
    }

    /** Work through the rows after the last finished one. True when the end was reached, false when the time was up or another request took over. */
    private function createLinks(User $user, array $rows, LinkImportRun $run): bool
    {
        $userId = (int) $user->id;
        $until = now()->addSeconds(max(1, (int) config('limits.import_seconds')));
        $quotas = app(QuotaService::class);
        $safety = app(LinkSafety::class);
        $ids = ['folders' => [], 'tags' => []];
        // An existing name, or a new one while the account has room for it; null when it has not.
        $named = function (string $what, string $name) use ($userId, $quotas, &$ids): ?int {
            $model = $what === 'folders' ? Folder::class : Tag::class;

            return $ids[$what][$name] ??= ($model::named($userId, $name)
                ?? $quotas->addWithinCap($userId, $what, fn () => $model::namedOrNew($userId, $name)))?->id;
        };
        $defaultFolderId = $user->folders()->where('is_default', true)->value('id');
        // What the account has by now, which can be more than at the preview (the same file uploaded twice).
        $mine = $run->allow_duplicates ? [] : $user->links()->pluck('target_url')->mapWithKeys(fn ($u) => [Link::normalizeUrl((string) $u) => true])->all();
        foreach ($rows as $row) {
            if ($row['line'] <= $run->last_line) {
                continue;
            }
            if (now()->gte($until)) {
                return false;
            }
            $reason = match (true) {
                $row['status'] === 'error' => 'Skipped: the row has a problem.',
                ! $run->allow_duplicates && ($row['status'] === 'duplicate' || isset($mine[Link::normalizeUrl($row['destination'])])) => 'Skipped: duplicate.',
                $quotas->remainingFor($userId) <= 0 => 'Skipped: your link allowance is used up.',
                $row['slug'] !== '' && RetiredSlug::isBlocked($row['slug'], $userId) => 'A link with this name was removed recently. Choose another name.',
                default => LinkLimits::hostProblem($row['destination']) ?? $safety->rejectionReason($row['destination'], $row['slug']),
            };
            $folderId = $defaultFolderId;
            if ($reason === null && $row['folder'] !== '' && ($folderId = $named('folders', $row['folder'])) === null) {
                $reason = 'Skipped: your account has no room for another folder.';
            }
            $tagIds = $reason === null ? array_map(fn (string $name) => $named('tags', $name), $row['tags']) : [];
            if (in_array(null, $tagIds, true)) {
                $reason = 'Skipped: your account has no room for another tag.';
            }
            if ($reason === null) {
                try {
                    // The link, its tags and the progress are one transaction: a cut leaves all of them or none.
                    $link = $quotas->createWithinLimits($userId, function () use ($user, $row, $folderId, $tagIds, $run) {
                        $link = $user->links()->create([
                            'target_url' => $row['destination'],
                            'slug' => $row['slug'] !== '' ? $row['slug'] : $this->generateUniqueSlug(),
                            'status' => Link::STATUS_ACTIVE,
                            'folder_id' => $folderId,
                            'redirect_type' => '302',
                            'content_warning' => 'none',
                            'expires_at' => LinkImport::parseDate($row['expires_at']),
                            'max_clicks' => $row['max_clicks'],
                        ]);
                        $link->tags()->sync($tagIds);
                        if (! $run->finishRow($row['line'])) {
                            throw new ImportTakenOver;
                        }

                        return $link;
                    });
                    // null: the allowance ran out between the check and the insert (another request used it)
                    $reason = $link ? null : 'Skipped: your link allowance is used up.';
                } catch (UniqueConstraintViolationException) {
                    // someone took the slug between the preview and now
                    $reason = 'Skipped: the slug is already taken.';
                } catch (ImportTakenOver) {
                    return false;
                }
            }
            if ($reason !== null && ! $run->finishRow($row['line'], $reason)) {
                return false;
            }
            // Read back what was committed, so a row that was undone never counts.
            $run->refresh();
        }

        return true;
    }

    private function token(mixed $token): string
    {
        return is_string($token) ? substr((string) preg_replace('/[^A-Za-z0-9]/', '', $token), 0, 40) : '';
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'linkimport:'.$request->user()->id.':'.$token;
    }
}
