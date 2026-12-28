<?php

namespace App\Http\Controllers;

use App\Models\AbuseReport;
use App\Services\TurnstileService;
use App\Support\ClientNetwork;
use App\Support\EncryptedNoteLink;
use App\Support\OwnAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AbuseReportController extends Controller
{
    public function __construct(private readonly TurnstileService $turnstile) {}

    public function create(Request $request): View
    {
        // ?slug= is what links to this form carried before they carried the address.
        $slug = $this->textInput($request, 'slug');

        return view('report-abuse', [
            'url' => $this->textInput($request, 'url') ?: (preg_match('/^[A-Za-z0-9._-]+$/', $slug) ? public_url('l/'.$slug) : ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A reporter may paste the address of an encrypted note: keep the key out of the report, the admin mail and the form sent back.
        $request->merge(EncryptedNoteLink::scrubInput($request->all()));
        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()
                ->withErrors(['turnstile' => __('Security verification failed. Please try again.')])
                ->withInput();
        }
        $data = $request->validate([
            'url' => ['required', 'url', 'max:500'],
            'email' => ['required', 'email', 'max:255'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $ip = $request->ip();
        $alreadyToday = ClientNetwork::rows(AbuseReport::where('created_at', '>=', now()->subMinutes(30)), $ip)->count();
        if ($alreadyToday >= 3) {
            return back()->withErrors(['reason' => __('Too many reports have been submitted from this IP address. Please try again later.')])->withInput();
        }
        AbuseReport::create([
            ...$data,
            // From the address the reporter sees and can change, so the report is about the link it names.
            'slug' => OwnAddress::linkName($data['url']),
            'ip_address' => $ip,
        ]);

        return back()->with('status', __('Thank you. Your report has been submitted.'));
    }
}
