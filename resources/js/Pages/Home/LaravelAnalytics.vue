<script setup>
import {Head, router} from '@inertiajs/vue3';
import {computed} from 'vue';
import Gradient from "@/Pages/Home/Partials/Gradient.vue";
import Header from "@/Pages/Home/Partials/Header.vue";
import SectionHeader from "@/Pages/Home/Partials/SectionHeader.vue";
import Comparison from "@/Pages/Home/Partials/Comparison.vue";
import Bottom from "@/Pages/Home/Partials/Bottom.vue";
import Footer from "@/Components/Footer.vue";
import StaticCodeBlock from "@/Components/StaticCodeBlock.vue";
import setupHtml from "@/Pages/Home/Partials/Integration/Snippets/setup_laravel_analytics.sh?shiki";
import {useLocale} from "@/Composables/useLocale.js";
import {useTrans} from '@/Composables/useTrans.js';
import ArrowRightIcon from "bootstrap-icons/icons/arrow-right.svg?component";
import CheckIcon from "bootstrap-icons/icons/check-lg.svg?component";
import ExclamationIcon from "bootstrap-icons/icons/exclamation-circle.svg?component";
import BullseyeIcon from "bootstrap-icons/icons/bullseye.svg?component";
import PlusLgIcon from "bootstrap-icons/icons/plus-lg.svg?component";

defineProps({
    meta: Object,
});

const trans = useTrans();
const {localizedPath} = useLocale();
const appName = import.meta.env.VITE_APP_NAME;

// Lines may only break between words, never at the hyphen of "client-side" / "server-side".
const headlineWords = computed(() => trans('Laravel analytics: client-side or server-side?').split(' '));

const options = computed(() => [
    {
        name: 'Google Analytics',
        how: trans('A JavaScript tag in your layout.'),
        pros: trans('Free, with deep marketing reports and the Google Ads integration.'),
        cons: trans('Sets cookies, so visitors in the EU have to consent first. Ad blockers and declined banners hide part of your traffic. Linking revenue to your own users takes custom e-commerce events.'),
        fit: trans('Marketing teams that already work in the Google stack.'),
        highlight: false,
    },
    {
        name: 'Plausible / Fathom',
        how: trans('A lightweight, privacy friendly script.'),
        pros: trans('Clean dashboards, no cookies and no consent banner. Plausible even tracks revenue goals per campaign.'),
        cons: trans('Still a browser script, so ad blockers often filter it unless you proxy it. By design they do not know who your users are, so renewals, MRR and churn per channel stay out of reach.'),
        fit: trans('Blogs and content sites where traffic is the main metric.'),
        highlight: false,
    },
    {
        name: trans('Server-side with :app', {app: appName}),
        how: trans('A Composer package inside your Laravel app.'),
        pros: trans('Tracks visitors, registrations and payments as one chain, so you see revenue, MRR and churn per channel. Ad blockers never see it, and it sets no cookies.'),
        cons: trans('It sees requests, not clicks: no heatmaps, session recordings or scroll depth. Your app has to run on Laravel or plain PHP.'),
        fit: trans('SaaS products and shops that want to know which channel brings paying customers.'),
        highlight: true,
    },
]);


const setupSteps = computed(() => [
    trans('Install the client with Composer and run the install command.'),
    trans('Add the API token of your project to your .env file.'),
    trans('Visitors are tracked from the next request. Add the TrackablePerson contract for registrations and connect Laravel Cashier or your own payment model for revenue.'),
]);

const faqs = computed(() => [
    {
        question: trans('Do I need a cookie banner for Laravel analytics?'),
        answer: trans('No, :app sets no cookies and never stores IP addresses. Google Analytics does set cookies, so visitors in the EU have to consent before it may run. Details are on our <a href="/compliance" class="simpleLink">compliance page</a>.', {app: appName}),
    },
    {
        question: trans('Can I keep Google Analytics or Plausible next to :app?', {app: appName}),
        answer: trans('Yes. Both run independently. Many teams keep their script for traffic and add :app for registrations, payments and revenue per channel.', {app: appName}),
    },
    {
        question: trans('Does server-side tracking slow down my app?'),
        answer: trans('No. The client sends its data through your queue, so no request waits for our API.'),
    },
    {
        question: trans('My marketing site isn\'t built with Laravel. Does it still work?'),
        answer: trans('Yes! Add one script tag from your Laravel app to your marketing site, no matter if it runs on Next.js, Nuxt, Astro, Webflow, Framer or WordPress. Its visitors are tracked, and their later signups and payments in your Laravel app are attributed to where they came from. Check out our <a href="/docs/frontend-frameworks.html" target="_blank" class="simpleLink">documentation</a> to get started.'),
    },
    {
        question: trans('Is SimpleStats open source?'),
        answer: trans('Yes! SimpleStats is open source under the AGPL-3.0 license. The code is on <a href="https://github.com/simplestats-io/app" target="_blank" class="simpleLink">GitHub</a>, so you can verify exactly how your data is handled.'),
    },
]);

function trackGetStartedClick() {
    window.axios.post(route('tracking.get-started-click')).finally(() => {
        router.visit(localizedPath('/register'));
    });
}
</script>

<template>
    <Head :title="meta.title" />

    <Gradient position="fixed" />

    <div class="sticky top-0 z-20">
        <Header />
    </div>

    <main class="min-h-screen relative">
        <section class="text-center pt-24 px-6">
            <h1 class="m-auto mb-8 max-w-4xl text-4xl sm:text-5xl md:text-6xl font-extrabold tracking-tight leading-none text-balance dark:text-white">
                <template v-for="(word, index) in headlineWords" :key="index"><span class="whitespace-nowrap">{{ word }}</span>{{ ' ' }}</template>
            </h1>

            <p class="m-auto mb-10 max-w-screen-md font-light text-gray-500 md:text-lg lg:text-xl text-pretty dark:text-dark-400">
                {{ $t('Google Analytics, Plausible and Fathom run as a script in the browser. :app runs inside your Laravel app. Here is what each approach sees, what it misses, and which one fits your project.', {app: appName}) }}
            </p>

            <div class="flex flex-col sm:flex-row justify-center items-center gap-3">
                <button v-if="$page.props.canRegister" class="inline-flex items-center justify-center px-6 py-3 text-base font-medium text-white rounded-lg bg-indigo-600 hover:bg-indigo-700 shadow-lg shadow-indigo-600/25 focus:ring-4 focus:ring-indigo-300 dark:focus:ring-indigo-900 transition hover:scale-[1.02]" @click="trackGetStartedClick">
                    {{ $t('Get started for free') }}
                    <ArrowRightIcon class="size-5 ml-2 -mr-1" />
                </button>
                <a href="#setup" class="inline-flex items-center justify-center px-6 py-3 text-base font-medium text-gray-900 dark:text-white border border-gray-300 rounded-lg bg-white dark:bg-dark-800 hover:bg-gray-100 focus:ring-4 focus:ring-gray-100 dark:border-dark-700 dark:hover:bg-dark-700 dark:focus:ring-gray-800">
                    {{ $t('See the setup') }}
                </a>
            </div>
            <p class="mt-4 text-sm text-gray-500 dark:text-dark-400">{{ $t('No credit card required') }}</p>
        </section>

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-xl">
                <SectionHeader id="options" :eyebrow="$t('The options')">
                    {{ $t('Three ways to add analytics to a Laravel app') }}
                </SectionHeader>

                <div class="grid gap-6 lg:grid-cols-3 px-2">
                    <article
                        v-for="option in options"
                        :key="option.name"
                        class="flex flex-col rounded-2xl p-6 bg-white dark:bg-dark-800 ring-1 shadow-sm"
                        :class="option.highlight ? 'ring-2 ring-indigo-500 shadow-indigo-600/10' : 'ring-gray-950/10 dark:ring-white/10'"
                    >
                        <h3 class="text-xl font-bold" :class="option.highlight ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-900 dark:text-white'">
                            {{ option.name }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-dark-400">{{ option.how }}</p>

                        <dl class="mt-6 space-y-5 text-sm text-gray-700 dark:text-dark-300">
                            <div class="flex gap-3">
                                <CheckIcon class="size-5 shrink-0 text-indigo-500" aria-hidden="true" />
                                <div>
                                    <dt class="font-semibold text-gray-900 dark:text-white">{{ $t('Good at') }}</dt>
                                    <dd class="mt-1 text-pretty">{{ option.pros }}</dd>
                                </div>
                            </div>
                            <div class="flex gap-3">
                                <ExclamationIcon class="size-5 shrink-0 text-gray-400 dark:text-dark-500" aria-hidden="true" />
                                <div>
                                    <dt class="font-semibold text-gray-900 dark:text-white">{{ $t('Keep in mind') }}</dt>
                                    <dd class="mt-1 text-pretty">{{ option.cons }}</dd>
                                </div>
                            </div>
                            <div class="flex gap-3">
                                <BullseyeIcon class="size-5 shrink-0 text-gray-400 dark:text-dark-500" aria-hidden="true" />
                                <div>
                                    <dt class="font-semibold text-gray-900 dark:text-white">{{ $t('Best for') }}</dt>
                                    <dd class="mt-1 text-pretty">{{ option.fit }}</dd>
                                </div>
                            </div>
                        </dl>
                    </article>
                </div>

                <p class="mt-10 mx-auto max-w-screen-md px-4 text-center text-gray-600 dark:text-dark-300 text-pretty">
                    {{ $t('The real difference is not privacy or accuracy, it is what the tool knows. A browser script sees page views. Your Laravel app also knows who signed up and who paid, so only a server-side tool can tell you which channel brings revenue.') }}
                </p>
            </div>
        </section>

        <Comparison />

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-lg">
                <SectionHeader id="setup" :eyebrow="$t('Setup')">
                    {{ $t('Up and running in 5 minutes') }}
                </SectionHeader>

                <div class="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-2 items-center px-2">
                    <StaticCodeBlock :title="$t('Install :appName', {appName})" :html="setupHtml" />

                    <div>
                        <ol class="space-y-6">
                            <li v-for="(step, index) in setupSteps" :key="index" class="flex gap-4">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-bold text-white">{{ index + 1 }}</span>
                                <p class="pt-1 text-gray-700 dark:text-dark-300 text-pretty">{{ step }}</p>
                            </li>
                        </ol>
                        <p class="mt-8 text-gray-700 dark:text-dark-300">
                            {{ $t('Every step is explained in the') }} <a class="simpleLink" href="/docs/installation.html">{{ $t('installation guide') }}</a>.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-md">
                <SectionHeader id="faq" :eyebrow="$t('FAQ')">
                    {{ $t('Questions about Laravel analytics') }}
                </SectionHeader>

                <div class="space-y-4 px-2">
                    <details
                        v-for="faq in faqs"
                        :key="faq.question"
                        class="group rounded-2xl bg-white dark:bg-dark-800 ring-1 ring-gray-950/10 dark:ring-white/10 p-6"
                    >
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-gray-900 dark:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500 rounded [&::-webkit-details-marker]:hidden">
                            {{ faq.question }}
                            <PlusLgIcon class="size-5 shrink-0 text-indigo-500 transition-transform duration-300 group-open:rotate-45" aria-hidden="true" />
                        </summary>
                        <p class="mt-4 text-gray-700 dark:text-dark-300 text-pretty" v-html="faq.answer"></p>
                    </details>
                </div>
            </div>
        </section>

        <section class="py-32 px-6 text-center">
            <h2 class="m-auto max-w-3xl text-3xl md:text-4xl xl:text-5xl font-extrabold tracking-tight leading-none text-balance dark:text-white">
                {{ $t('See which channel brings your paying customers.') }}
            </h2>
            <div class="mt-10 flex justify-center">
                <button v-if="$page.props.canRegister" class="inline-flex items-center justify-center px-6 py-3 text-base font-medium text-white rounded-lg bg-indigo-600 hover:bg-indigo-700 shadow-lg shadow-indigo-600/25 focus:ring-4 focus:ring-indigo-300 dark:focus:ring-indigo-900 transition hover:scale-[1.02]" @click="trackGetStartedClick">
                    {{ $t('Get started for free') }}
                    <ArrowRightIcon class="size-5 ml-2 -mr-1" />
                </button>
            </div>
            <p class="mt-4 text-sm text-gray-500 dark:text-dark-400">{{ $t('No credit card required') }}</p>
        </section>

        <Bottom />
    </main>

    <Footer />
</template>
