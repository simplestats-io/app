@use('App\Services\AnalyticsExperiment')
<div id="analytics-experiment" hidden class="fixed inset-x-4 bottom-24 z-50 rounded-lg border border-gray-200 bg-white p-4 shadow-lg sm:bottom-4 sm:right-auto sm:left-4 sm:max-w-sm dark:border-dark-700 dark:bg-dark-800">
    <p class="text-sm font-semibold">{{ __('We don\'t need this banner. Google Analytics does.') }}</p>
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
        {{ __('A one-month experiment: how many visitors does Google Analytics miss? :app counts every visit server-side, without cookies. Accept to let Google Analytics count you too (it sets cookies), or decline. Either way, you are part of the result.', ['app' => config('app.name')]) }}
        <a href="{{ route('policy.show') }}" class="underline">{{ __('Privacy Policy') }}</a>
    </p>
    <div class="mt-3 grid grid-cols-2 gap-2">
        <button type="button" data-analytics-consent="denied" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium hover:bg-gray-50 dark:border-dark-600 dark:hover:bg-dark-700">{{ __('Decline') }}</button>
        <button type="button" data-analytics-consent="granted" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium hover:bg-gray-50 dark:border-dark-600 dark:hover:bg-dark-700">{{ __('Accept') }}</button>
    </div>
</div>

{{-- Rendered outside the Inertia root, so it survives client-side navigation. --}}
<script>
    (() => {
        const measurementId = @js($measurementId);
        const tracksGuest = @js($tracksGuest);
        const marketingComponents = @js(AnalyticsExperiment::MARKETING_COMPONENTS);
        const storageKey = 'analytics-experiment-consent';
        const banner = document.getElementById('analytics-experiment');
        let loaded = false;
        let leaving = false;
        let pageAllowed = true;
        let choice = null;

        try {
            choice = localStorage.getItem(storageKey);
        } catch {
            return;
        }

        const shouldTrack = () => tracksGuest && pageAllowed && choice === 'granted';

        const setDisabled = (disabled) => {
            window[`ga-disable-${measurementId}`] = disabled;
        };

        const load = () => {
            setDisabled(false);
            if (loaded) {
                window.gtag('event', 'page_view');
                return;
            }
            loaded = true;
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            window.gtag('config', measurementId, { allow_google_signals: false, allow_ad_personalization_signals: false });
            const script = document.createElement('script');
            script.async = true;
            script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(measurementId)}`;
            document.head.appendChild(script);
        };

        const removeGaCookies = () => {
            const rootDomain = location.hostname.split('.').slice(-2).join('.');
            document.cookie.split(';')
                .map((cookie) => cookie.split('=')[0].trim())
                .filter((name) => name.startsWith('_ga'))
                .forEach((name) => {
                    document.cookie = `${name}=; Max-Age=0; path=/`;
                    document.cookie = `${name}=; Max-Age=0; path=/; domain=.${rootDomain}`;
                });
        };

        banner.addEventListener('click', (event) => {
            const clicked = event.target.closest('[data-analytics-consent]')?.dataset.analyticsConsent;
            if (! clicked) {
                return;
            }
            choice = clicked;
            localStorage.setItem(storageKey, choice);
            banner.hidden = true;
            if (location.hash === '#analytics-consent') {
                // Lets the same link reopen the banner again; Inertia needs its history state kept.
                history.replaceState(history.state, '', location.pathname + location.search);
            }
            if (shouldTrack()) {
                load();
            } else {
                setDisabled(true);
                removeGaCookies();
            }
        });

        // The privacy policy links to #analytics-consent so a given consent can be withdrawn,
        // also by logged-in users: GA never runs for them, but the consent stays in the browser.
        const reopenOnHash = () => {
            if (location.hash === '#analytics-consent') {
                banner.hidden = false;
            }
        };
        window.addEventListener('hashchange', reopenOnHash);

        // Inertia visits change the page without a reload: login, registration or a share link
        // must never reach GA. GA is paused for the whole visit and only resumed on a guest
        // marketing page; a missed SPA page view does not matter, the experiment compares visitors.
        document.addEventListener('inertia:before', () => setDisabled(true));
        document.addEventListener('inertia:navigate', (event) => {
            const page = event.detail.page;
            const isGuest = ! page.props.auth?.user;
            pageAllowed = isGuest && marketingComponents.some((component) => page.component.startsWith(component));
            if (! pageAllowed) {
                banner.hidden = true;
            }
            if (! isGuest && loaded) {
                // Drops gtag from memory; the reloaded layout renders without tracking.
                leaving = true;
                location.reload();
            }
        });
        document.addEventListener('inertia:finish', () => {
            if (! leaving) {
                setDisabled(! shouldTrack());
            }
        });

        banner.hidden = ! (tracksGuest && choice === null);
        if (shouldTrack()) {
            load();
        }
        reopenOnHash();
    })();
</script>
