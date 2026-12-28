<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Tag;
use App\Services\QuotaService;
use App\Support\EncryptedNoteLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(Request $request)
    {
        $tags = $request->user()
            ->tags()
            ->withCount('links')
            ->withSum('links', 'clicks')
            ->with(['links' => fn ($query) => $query->latest('links.created_at')->limit(3)])
            ->orderBy('name')
            ->paginate(20);

        return view('tags', compact('tags'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->nameRules($request), $this->nameMessages());
        $quotas = app(QuotaService::class);
        $tag = $quotas->addWithinCap($request->user()->id, 'tags', fn () => $request->user()->tags()->create($data));
        if (! $tag) {
            throw ValidationException::withMessages(['name' => $quotas->collectionMessage('tags')]);
        }
        ActivityLog::log('created', 'Tag', $tag->id, "Created tag: {$tag->name}");
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'tag' => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ],
                'message' => __('Tag added successfully.'),
            ]);
        }

        return back()->with('status', __('Tag added successfully.'));
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        abort_unless($tag->user_id === $request->user()->id, 403);
        // A failed rename reports under 'tag', not 'name': an error on 'name' would open the "Create new tag" dialog.
        $validator = Validator::make($request->all(), $this->nameRules($request, $tag), $this->nameMessages());
        if ($validator->fails()) {
            return back()->withErrors(['tag' => $validator->errors()->first('name')]);
        }
        $data = $validator->validated();
        $originalName = $tag->name;
        $tag->update($data);
        if ($originalName !== $tag->name) {
            ActivityLog::log('updated', 'Tag', $tag->id, "Updated tag: {$originalName} → {$tag->name}");
        }

        return back()->with('status', __('Tag updated successfully.'));
    }

    public function destroy(Request $request, Tag $tag): RedirectResponse
    {
        abort_unless($tag->user_id === $request->user()->id, 403);
        $tagName = $tag->name;
        $tagId = $tag->id;
        $tag->links()->detach();
        $tag->delete();
        ActivityLog::log('deleted', 'Tag', $tagId, "Deleted tag: {$tagName}");

        // Not back(): from the tag's own page that would be the address of a tag that no longer exists (a 404).
        return redirect()->route('tags.index')->with('status', __('Tag deleted successfully.'));
    }

    public function manage(Request $request, Tag $tag): View
    {
        abort_unless($tag->user_id === $request->user()->id, 403);
        $search = trim($this->textInput($request, 'q'));
        $linksQuery = $tag->links()->with(['folder', 'tags'])->orderByDesc('links.created_at');
        if ($search) {
            $linksQuery->where(function ($query) use ($search) {
                $query->where('links.slug', 'like', "%{$search}%")
                    ->orWhere('links.target_url', 'like', "%{$search}%");
            });
        }
        $links = $linksQuery->paginate(15)->withQueryString();

        return view('edit-tag', [
            'tag' => $tag,
            'links' => $links,
            'search' => $search,
        ]);
    }

    /** Two tags with the same name could not be told apart in the lists and filters. */
    private function nameRules(Request $request, ?Tag $ignore = null): array
    {
        $rules = ['required', 'string', 'max:60', EncryptedNoteLink::rule()];
        // Saving the name it already has is fine, also for one of two tags that share a name from before this rule.
        if ($ignore === null || $request->input('name') !== $ignore->name) {
            $rules[] = Rule::unique('tags', 'name')->where('user_id', $request->user()->id)->ignore($ignore?->id);
        }

        return ['name' => $rules];
    }

    private function nameMessages(): array
    {
        return ['name.unique' => __('You already have a tag with this name.')];
    }
}
