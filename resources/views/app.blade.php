<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="min-h-screen">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#f9fafb">

        {{-- Inline and in the head so the dark class is set before the body is parsed: no extra request, no restyle of the rendered page, no flash. --}}
        <script>{!! file_get_contents(public_path('js/dark_mode.js')) !!}</script>

        @if ($page['component'] === 'Home/LandingPage')
            {{-- Running ads link to #pricing and cannot be edited. Cold paid traffic should see the product first, so the fragment is dropped before the browser jumps to it. --}}
            <script>
                if (location.hash === '#pricing' && new URLSearchParams(location.search).get('utm_medium') === 'paid') {
                    history.replaceState(history.state, '', location.pathname + location.search);
                }
            </script>
        @endif

        @if (! app()->isProduction())
            <meta name="robots" content="noindex, nofollow">
        @elseif (str_starts_with($page['component'], 'Auth/'))
            <meta name="robots" content="noindex">
        @endif

        @use('Inertia\Ssr\Gateway')
        @php
            // Dispatched here instead of in @inertiaHead (which reuses both variables) so the page gets
            // exactly one title: pages ssr.js does not render come back with an empty one, which is
            // dropped in favour of ours below.
            $__inertiaSsrDispatched = true;
            $__inertiaSsrResponse = app(Gateway::class)->dispatch($page);
            if ($__inertiaSsrResponse) {
                $__inertiaSsrResponse->head = preg_replace('#<title[^>]*>\s*</title>#', '', $__inertiaSsrResponse->head);
            }
            $ssrRendersTitle = str_contains($__inertiaSsrResponse?->head ?? '', '<title');

            $blogPost = $page['component'] === 'Blog/Show' ? $page['props']['post'] : null;
            $pageMeta = $blogPost ? ['title' => $blogPost['title'], 'description' => $blogPost['excerpt']] : ($page['props']['meta'] ?? null);
            $metaTitle = isset($pageMeta['title']) ? (str_ends_with($pageMeta['title'], '| '.config('app.name')) ? $pageMeta['title'] : config('app.name').' - '.$pageMeta['title']) : __('Laravel Analytics with Revenue Attribution').' | '.config('app.name');
            $ogTitle = $pageMeta['title'] ?? $metaTitle;
            $metaDescription = $pageMeta['description'] ?? __('Laravel analytics that shows which channels actually drive revenue, not just traffic. Server-side, GDPR compliant, 100% accurate, ad-blocker proof.');
        @endphp

        @unless ($ssrRendersTitle)
            <title inertia>{{ $metaTitle }}</title>
        @endunless
        <meta name="description" content="{{ $metaDescription }}">

        <meta property="og:title" content="{{ $ogTitle }}">
        <meta property="og:description" content="{{ $metaDescription }}">
        <meta property="og:url" content="{{ rtrim(config('app.url'), '/') }}{{ request()->getPathInfo() }}">
        <meta property="og:type" content="{{ $blogPost ? 'article' : 'website' }}">

        @if ($page['component'] === 'Blog/Show' && config('app.app_type') === 'saas')
            @include('partials.og-image-blog-post')
        @endif

        @php
            $supportedLocales = array_keys(config('locales.supported', []));
            $defaultLocale = config('locales.default', 'en');
            $publicPaths = config('locales.public_paths', []);
            $currentPath = request()->getPathInfo();
            $firstSegment = request()->segment(1);
            $pathWithoutLocale = $currentPath;
            if ($firstSegment && $firstSegment !== $defaultLocale && in_array($firstSegment, $supportedLocales)) {
                $pathWithoutLocale = '/' . ltrim(substr($currentPath, strlen('/' . $firstSegment)), '/');
            }
            if ($pathWithoutLocale === '') {
                $pathWithoutLocale = '/';
            }
            $isLocalizablePage = collect($publicPaths)->contains(fn ($p) => $pathWithoutLocale === $p || str_starts_with($pathWithoutLocale, $p . '/'));
        @endphp

        @if($isLocalizablePage)
            @foreach($supportedLocales as $loc)
                @if($loc === $defaultLocale)
                    <link rel="alternate" hreflang="{{ $loc }}" href="{{ rtrim(config('app.url'), '/') }}{{ $pathWithoutLocale }}">
                    <link rel="alternate" hreflang="x-default" href="{{ rtrim(config('app.url'), '/') }}{{ $pathWithoutLocale }}">
                @else
                    <link rel="alternate" hreflang="{{ $loc }}" href="{{ rtrim(config('app.url'), '/') }}/{{ $loc }}{{ $pathWithoutLocale === '/' ? '' : $pathWithoutLocale }}">
                @endif
            @endforeach
        @endif

        {{-- change this also in docs vitepress config.js --}}
        <link rel="canonical" href="{{ rtrim(config('app.url'), '/') }}{{ request()->getPathInfo() }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="preload" as="style" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" media="print" onload="this.media='all'">
        <noscript>
            <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">
        </noscript>

        <!-- Icons -->
        <link rel="apple-touch-icon" sizes="180x180" href="{{favicon('/apple-touch-icon.png')}}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{favicon('/favicon-32x32.png')}}">
        <link rel="icon" type="image/png" sizes="16x16" href="{{favicon('/favicon-16x16.png')}}">
        <link rel="manifest" href="{{ route('web-manifest') }}">

        <!-- preloads -->
        <link rel="prefetch" href="{{ asset('/images/side_bg.jpg') }}" as="image">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans min-h-screen bg-white dark:bg-dark-900 font-normal text-gray-950 dark:text-white antialiased">
        @impersonating($guard = null)
            <div class="relative z-10 w-full bg-red-200 dark:text-dark-800 px-20 py-2 text-center">
                Attention: you are impersonating user <span class="font-bold">{{ auth()->user()->name }}</span>
                <a class="rounded-md bg-gray-100 hover:bg-gray-200 px-3 py-1 border border-gray-400 ml-2" href="{{ route('impersonate.leave.custom') }}">Leave</a>
            </div>
        @endImpersonating

        @inertia

        @use('App\Services\AnalyticsExperiment')
        @php($analyticsExperiment = app(AnalyticsExperiment::class))
        {{-- Also rendered for logged-in users, so a given consent can be withdrawn on the privacy policy; GA only runs for guests. --}}
        @if ($analyticsExperiment->measurementId() && $analyticsExperiment->isMarketingPage($page['component']))
            @include('partials.analytics-experiment', [
                'measurementId' => $analyticsExperiment->measurementId(),
                'tracksGuest' => $analyticsExperiment->showsBanner(request()),
            ])
        @endif
    </body>
</html>
