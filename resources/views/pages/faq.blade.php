<x-info-page description="Answers to common questions about LinkHop: whether it is free, what a click records, if you need an account, and how to report a bad link." title="FAQ" lead="Common questions. How-to steps are in Help.">
    <h2>{{ __('Is it really free?') }}</h2>
    <p>{{ __('Yes. There is no paid plan and no locked feature, and the code is MIT licensed.') }}</p>
    <h2>{{ __('Do I need an account?') }}</h2>
    <p>{{ __('Not to shorten a link. A free HOP ID keeps your links, shows their stats, and also signs you in to BioHop, PixelHop, NoteHop, FileHop and PayHop.') }}</p>
    <h2>{{ __('What does a click record?') }}</h2>
    <p>{{ __('The time, country, region and city, network provider, device, browser and referrer, whether it was a QR scan, and whether the visit looks like a VPN or proxy. Unique visitors are counted with a keyed hash of the IP address that changes every day, never with the address itself. These details are deleted after :days days; the total stays.', ['days' => config('shortener.analytics_days')]) }}</p>
    @if (array_filter((array) config('services.visitor_lookups')) === [])
        <h2>{{ __('Why are there fewer VPN and proxy visits in Analytics than before?') }}</h2>
        <p>{{ __('LinkHop no longer sends the IP address of visitors to outside lookup services. It goes by the name of the network, which finds hosting companies and VPN brands but not a home connection used as a proxy. Your click totals do not change.') }}</p>
    @endif
    <h2>{{ __('What happens to the name of a link I delete?') }}</h2>
    <p>{{ __('It is held for you for :days days, also when you rename a link. Nobody else can take it, and you can use it again at once. Only the name of a link that moderation switched off or deleted is closed to you too.', ['days' => config('shortener.retired_slug_days')]) }}</p>
    <h2>{{ __('Are there limits?') }}</h2>
    <p>{{ __('An account can make :day links a day and have :active links switched on, with up to :folders folders, :tags tags and :notes notes on a link. The limits of the API are in the API docs.', ['day' => config('limits.user.max_links_per_day'), 'active' => config('limits.user.max_active_links'), 'folders' => config('limits.user.max_folders'), 'tags' => config('limits.user.max_tags'), 'notes' => config('limits.user.max_comments')]) }}</p>
    <h2>{{ __('Where is my bio page?') }}</h2>
    <p>{!! __('Bio pages are made in <a href="https://bio.hel.ink">BioHop</a>, at <code>hel.ink/b/yourname</code>, with the same HOP ID.') !!}</p>
    <h2>{{ __('Can I use my own domain?') }}</h2>
    <p>{!! __('Yes, by running your own copy. See the <a href="https://github.com/navi-crwn/LinkHop" rel="noopener">README</a>.') !!}</p>
    <h2>{{ __('Can I shorten the link of an encrypted NoteHop note?') }}</h2>
    <p>{{ __('No. The key of an encrypted note is the part of its link after the #. If LinkHop shortened the link, it would keep that key, and the note would stop being private. Share the NoteHop link as it is; its share button already gives a short address.') }}</p>
    <h2>{{ __('How do I report a bad link?') }}</h2>
    <p>{!! __('Use the <a href=":url">report form</a>.', ['url' => route('report.create')]) !!}</p>
    <h2>{{ __('Is LinkHop working right now?') }}</h2>
    <p>{!! __('See the <a href=":url">status page</a>.', ['url' => route('pages.status')]) !!}</p>
</x-info-page>
