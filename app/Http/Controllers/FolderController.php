<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Folder;
use App\Services\QuotaService;
use App\Support\EncryptedNoteLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FolderController extends Controller
{
    public function index(Request $request)
    {
        $folders = $request->user()
            ->folders()
            ->withCount('links')
            ->withSum('links', 'clicks')
            ->with(['links' => fn ($query) => $query->latest('links.created_at')->limit(3)])
            ->orderBy('name')
            ->paginate(12);

        return view('folders', compact('folders'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->nameRules($request), $this->nameMessages());
        $quotas = app(QuotaService::class);
        $folder = $quotas->addWithinCap($request->user()->id, 'folders', fn () => $request->user()->folders()->create($data));
        if (! $folder) {
            throw ValidationException::withMessages(['name' => $quotas->collectionMessage('folders')]);
        }
        ActivityLog::log('created', 'Folder', $folder->id, "Created folder: {$folder->name}");
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'folder' => [
                    'id' => $folder->id,
                    'name' => $folder->name,
                ],
                'message' => __('Folder added successfully.'),
            ]);
        }

        return back()->with('status', __('Folder added successfully.'));
    }

    public function update(Request $request, Folder $folder): RedirectResponse
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        if ($folder->is_default) {
            return back()->withErrors(['folder' => __('Default folder cannot be edited.')]);
        }
        // A failed rename reports under 'folder', not 'name': an error on 'name' would open the "Create new folder" dialog.
        $validator = Validator::make($request->all(), $this->nameRules($request, $folder), $this->nameMessages());
        if ($validator->fails()) {
            return back()->withErrors(['folder' => $validator->errors()->first('name')]);
        }
        $data = $validator->validated();
        $originalName = $folder->name;
        $folder->update($data);
        if ($originalName !== $folder->name) {
            ActivityLog::log('updated', 'Folder', $folder->id, "Updated folder: {$originalName} → {$folder->name}");
        }

        return back()->with('status', __('Folder updated successfully.'));
    }

    public function destroy(Request $request, Folder $folder): RedirectResponse
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        if ($count = $folder->links()->count()) {
            return back()->withErrors(['folder' => trans_choice('{1} Move or delete the 1 link in :folder first: select it in My links and use "Move to folder".|[2,*] Move or delete the :count links in :folder first: select them in My links and use "Move to folder".', $count, ['count' => $count, 'folder' => $folder->name])]);
        }
        $folderName = $folder->name;
        $folderId = $folder->id;
        $folder->delete();
        ActivityLog::log('deleted', 'Folder', $folderId, "Deleted folder: {$folderName}");

        // Not back(): from the folder's own page that would be the address of a folder that no longer exists (a 404).
        return redirect()->route('folders.index')->with('status', __('Folder deleted successfully.'));
    }

    public function manage(Request $request, Folder $folder): View
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        $search = trim($this->textInput($request, 'q'));
        $linksQuery = $folder->links()->with(['tags', 'folder'])->orderByDesc('created_at');
        if ($search) {
            $linksQuery->where(function ($query) use ($search) {
                $query->where('slug', 'like', "%{$search}%")
                    ->orWhere('target_url', 'like', "%{$search}%");
            });
        }
        $links = $linksQuery->paginate(15)->withQueryString();

        return view('edit-folder', [
            'folder' => $folder,
            'links' => $links,
            'search' => $search,
        ]);
    }

    /** Two folders with the same name could not be told apart in the lists and filters. */
    private function nameRules(Request $request, ?Folder $ignore = null): array
    {
        $rules = ['required', 'string', 'max:120', EncryptedNoteLink::rule()];
        // Saving the name it already has is fine, also for one of two folders that share a name from before this rule.
        if ($ignore === null || $request->input('name') !== $ignore->name) {
            $rules[] = Rule::unique('folders', 'name')->where('user_id', $request->user()->id)->ignore($ignore?->id);
        }

        return ['name' => $rules];
    }

    private function nameMessages(): array
    {
        return ['name.unique' => __('You already have a folder with this name.')];
    }
}
