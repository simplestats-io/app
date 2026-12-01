<script setup>
import {Head, router} from '@inertiajs/vue3';
import {computed} from 'vue';
import Gradient from "@/Pages/Home/Partials/Gradient.vue";
import Header from "@/Pages/Home/Partials/Header.vue";
import SectionHeader from "@/Pages/Home/Partials/SectionHeader.vue";
import Bottom from "@/Pages/Home/Partials/Bottom.vue";
import Footer from "@/Components/Footer.vue";
import StaticCodeBlock from "@/Components/StaticCodeBlock.vue";
import installHtml from "@/Pages/Home/Partials/Integration/Snippets/setup_laravel_rust.sh?shiki";
import providerHtml from "@/Pages/Home/Partials/Integration/Snippets/setup_laravel_rust.rs?shiki";
import {useLocale} from "@/Composables/useLocale.js";
import {useTrans} from '@/Composables/useTrans.js';
import ArrowRightIcon from "bootstrap-icons/icons/arrow-right.svg?component";
import PlusLgIcon from "bootstrap-icons/icons/plus-lg.svg?component";
import PeopleIcon from "bootstrap-icons/icons/people.svg?component";
import PersonPlusIcon from "bootstrap-icons/icons/person-plus.svg?component";
import CreditCardIcon from "bootstrap-icons/icons/credit-card.svg?component";
import WindowStackIcon from "bootstrap-icons/icons/window-stack.svg?component";
import TagsIcon from "bootstrap-icons/icons/tags.svg?component";
import ShieldCheckIcon from "bootstrap-icons/icons/shield-check.svg?component";
import SpeedometerIcon from "bootstrap-icons/icons/speedometer2.svg?component";
import BoxSeamIcon from "bootstrap-icons/icons/box-seam.svg?component";
import LayersIcon from "bootstrap-icons/icons/layers.svg?component";

defineProps({
    meta: Object,
});

const trans = useTrans();
const {localizedPath} = useLocale();
const appName = import.meta.env.VITE_APP_NAME;
const repositoryUrl = 'https://github.com/simplestats-io/laravel-rust-client';

const trackedData = computed(() => [
    {
        icon: PeopleIcon,
        name: trans('Visitors'),
        text: trans('UTM parameters, referrer, entry page, country and device of every unique visitor.'),
    },
    {
        icon: PersonPlusIcon,
        name: trans('Registrations and logins'),
        text: trans('Implement the TrackablePerson trait on your user model, and every signup and login is linked to the channel it came from.'),
    },
    {
        icon: CreditCardIcon,
        name: trans('Payments'),
        text: trans('Implement the TrackablePayment trait on your payment model to see revenue, MRR and churn per channel.'),
    },
    {
        icon: WindowStackIcon,
        name: trans('Page views'),
        text: trans('Views per visitor and bounce rate, collected on the server without a script in the browser.'),
    },
    {
        icon: TagsIcon,
        name: trans('Custom events and properties'),
        text: trans('Track your own events and attach properties like plan or company size to users and visitors.'),
    },
    {
        icon: ShieldCheckIcon,
        name: trans('Privacy by design'),
        text: trans('No cookies of its own, no stored IP addresses and no consent banner. It only uses the session your app already has, and ad blockers never see it, because nothing runs in the browser.'),
    },
]);

const rustBenefits = computed(() => [
    {
        icon: SpeedometerIcon,
        name: trans('Off the request path'),
        text: trans('API calls run as queued jobs, so no request waits for our API.'),
    },
    {
        icon: BoxSeamIcon,
        name: trans('Batched page views'),
        text: trans('Your Rust app runs as one long-lived process, so page views are collected in memory and sent as one batch per minute.'),
    },
    {
        icon: LayersIcon,
        name: trans('One dashboard for PHP and Rust'),
        text: trans('Same API, same dashboard. Track a Laravel app on PHP and one on Rust side by side in the same team.'),
    },
]);

const setupSteps = computed(() => [
    trans('Add the client crate with Cargo.'),
    trans('Register the service provider in src/app.rs and implement the TrackablePerson trait on your User model.'),
    trans('Add the API token of your project to your .env file.'),
    trans('Visitors and page views are tracked from the next request. Implement the TrackablePayment trait on your payment model to track revenue.'),
]);

const faqs = computed(() => [
    {
        question: trans('Laravel for Rust is still in beta. Can I use the crate in production?'),
        answer: trans('Yes. The crate is released as 1.0 and follows semantic versioning. Laravel for Rust itself is still a 0.x beta, so we update the crate whenever the framework changes its APIs. It sends its data to the same API as our PHP client.'),
    },
    {
        question: trans('Do I need a cookie banner for Laravel analytics?'),
        answer: trans('No, :app sets no cookies of its own and never stores IP addresses. It only uses the session your app already has. Google Analytics does set cookies, so visitors in the EU have to consent before it may run. Details are on our <a href="/compliance" class="simpleLink">compliance page</a>.', {app: appName}),
    },
    {
        question: trans('Does server-side tracking slow down my app?'),
        answer: trans('No. The client sends its data through your queue, so no request waits for our API.'),
    },
    {
        question: trans('Can I track a Laravel app on PHP and one on Rust in the same team?'),
        answer: trans('Yes. Both clients send to the same API, so every app shows up as its own project in the same dashboard, with the same KPIs and reports.'),
    },
    {
        question: trans('Which payment providers are supported?'),
        answer: trans('All of them. Laravel for Rust has no Cashier yet, so the crate ships no provider adapters. Implement the TrackablePayment trait on the model where you store payments, and every payment is tracked, no matter if it comes from Stripe, Paddle or any other provider.'),
    },
    {
        question: trans('Is the crate open source?'),
        answer: trans('Yes. The crate is MIT licensed and on <a href=":url" target="_blank" class="simpleLink">GitHub</a>, and :app itself is open source under the AGPL-3.0 license.', {url: repositoryUrl, app: appName}),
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
            <h1 class="m-auto mb-8 max-w-4xl text-4xl sm:text-5xl md:text-6xl font-semibold tracking-tight leading-none text-balance dark:text-white">
                {{ $t('Analytics for your Laravel for Rust app') }}
            </h1>

            <p class="m-auto mb-10 max-w-screen-md font-light text-gray-500 md:text-lg lg:text-xl text-pretty dark:text-dark-400">
                {{ $t('Laravel for Rust is here, and :app supports it from day one. The official client crate tracks visitors, registrations and payments right inside your app, so you see which channel brings paying customers.', {app: appName}) }}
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
                <SectionHeader id="features" :eyebrow="$t('What it tracks')">
                    {{ $t('Everything the PHP client tracks, now in Rust') }}
                </SectionHeader>

                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 px-2">
                    <article
                        v-for="item in trackedData"
                        :key="item.name"
                        class="rounded-2xl p-6 bg-white dark:bg-dark-800 ring-1 ring-gray-950/10 dark:ring-white/10 shadow-sm"
                    >
                        <component :is="item.icon" class="size-6 text-indigo-500" aria-hidden="true" />
                        <h3 class="mt-4 text-lg font-semibold text-gray-900 dark:text-white">{{ item.name }}</h3>
                        <p class="mt-2 text-sm text-gray-700 dark:text-dark-300 text-pretty">{{ item.text }}</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-xl">
                <SectionHeader id="rust" :eyebrow="$t('Built for Rust')">
                    {{ $t('Fast apps deserve tracking that stays out of the way') }}
                </SectionHeader>

                <div class="grid gap-6 lg:grid-cols-3 px-2">
                    <article
                        v-for="item in rustBenefits"
                        :key="item.name"
                        class="flex gap-4 rounded-2xl p-6 bg-white dark:bg-dark-800 ring-1 ring-gray-950/10 dark:ring-white/10 shadow-sm"
                    >
                        <component :is="item.icon" class="size-6 shrink-0 text-indigo-500" aria-hidden="true" />
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ item.name }}</h3>
                            <p class="mt-2 text-sm text-gray-700 dark:text-dark-300 text-pretty">{{ item.text }}</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-lg">
                <SectionHeader id="setup" :eyebrow="$t('Setup')">
                    {{ $t('Up and running in 5 minutes') }}
                </SectionHeader>

                <div class="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-2 items-center px-2">
                    <div class="space-y-6">
                        <StaticCodeBlock :title="$t('Install :appName', {appName})" :html="installHtml" />
                        <StaticCodeBlock title="src/app.rs" :html="providerHtml" />
                    </div>

                    <div>
                        <ol class="space-y-6">
                            <li v-for="(step, index) in setupSteps" :key="index" class="flex gap-4">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-bold text-white">{{ index + 1 }}</span>
                                <p class="pt-1 text-gray-700 dark:text-dark-300 text-pretty">{{ step }}</p>
                            </li>
                        </ol>
                        <p class="mt-8 text-gray-700 dark:text-dark-300">
                            {{ $t('Every option is explained in the') }} <a class="simpleLink" :href="repositoryUrl" target="_blank" rel="noreferrer">{{ $t('README on GitHub') }}</a>.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="flex justify-center px-4">
            <div class="w-full max-w-screen-md">
                <SectionHeader id="faq" :eyebrow="$t('FAQ')">
                    {{ $t('Questions about Laravel for Rust analytics') }}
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
            <h2 class="m-auto max-w-3xl text-3xl md:text-4xl xl:text-5xl font-semibold tracking-tight leading-none text-balance dark:text-white">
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
