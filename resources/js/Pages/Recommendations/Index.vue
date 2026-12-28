<script setup>
import {computed, onBeforeUnmount, ref} from "vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import {copyToClipboard} from "@/Helpers/ClipboardHelpers.js";
import ClipboardIcon from "bootstrap-icons/icons/clipboard.svg?component";
import ClipboardCheckIcon from "bootstrap-icons/icons/clipboard-check.svg?component";
import CreditCardIcon from "bootstrap-icons/icons/credit-card.svg?component";
import EnvelopeIcon from "bootstrap-icons/icons/envelope.svg?component";
import GiftIcon from "bootstrap-icons/icons/gift.svg?component";
import LinkedinIcon from "bootstrap-icons/icons/linkedin.svg?component";
import PersonPlusIcon from "bootstrap-icons/icons/person-plus.svg?component";
import ShareIcon from "bootstrap-icons/icons/share.svg?component";
import TwitterXIcon from "bootstrap-icons/icons/twitter-x.svg?component";
import WhatsappIcon from "bootstrap-icons/icons/whatsapp.svg?component";

const props = defineProps({
    link: String,
    stats: Object,
    recommendedGetsDiscount: Boolean,
    maxMonthsPerYear: Number,
});

const appName = import.meta.env.VITE_APP_NAME;

const copied = ref(false);
let copiedTimeout = null;

const copyLink = async () => {
    copied.value = await copyToClipboard(props.link);
    clearTimeout(copiedTimeout);
    copiedTimeout = setTimeout(() => copied.value = false, 2000);
};

onBeforeUnmount(() => clearTimeout(copiedTimeout));

const shareTargets = computed(() => {
    const message = `I use ${appName} to see where my users come from and what they end up paying. It is server-side analytics made for Laravel.`
        + (props.recommendedGetsDiscount ? ' With my link your first month on any monthly plan is free.' : '');
    const text = encodeURIComponent(message);
    const url = encodeURIComponent(props.link);
    const textWithUrl = encodeURIComponent(`${message}\n\n${props.link}`);

    return [
        {name: 'Email', icon: EnvelopeIcon, href: `mailto:?subject=${encodeURIComponent(`Have a look at ${appName}`)}&body=${textWithUrl}`},
        {name: 'X', icon: TwitterXIcon, href: `https://x.com/intent/post?text=${text}&url=${url}`, external: true},
        {name: 'LinkedIn', icon: LinkedinIcon, href: `https://www.linkedin.com/sharing/share-offsite/?url=${url}`, external: true},
        {name: 'WhatsApp', icon: WhatsappIcon, href: `https://wa.me/?text=${textWithUrl}`, external: true},
    ];
});

const hasRecommendations = computed(() => props.stats.signed_up > 0);

const steps = computed(() => hasRecommendations.value
    ? [
        {icon: PersonPlusIcon, value: props.stats.signed_up, title: 'Signed up', text: 'Teams that joined through your link'},
        {icon: CreditCardIcon, value: props.stats.paying, title: 'Paying', text: 'Teams that made their first payment'},
        {icon: GiftIcon, value: props.stats.rewarded, title: 'Rewards credited', text: 'Applied to your next renewals'},
    ]
    : [
        {icon: ShareIcon, title: 'Share your link', text: 'With friends, clients or other teams who build with Laravel'},
        {icon: PersonPlusIcon, title: 'They sign up', text: `Your link brings a new team to ${appName}`},
        {icon: GiftIcon, title: 'You get a free month', text: 'As soon as the team starts paying'},
    ]);
</script>

<template>
    <AppLayout title="Recommendations">
        <template #header>
            Recommendations
        </template>

        <div class="max-w-3xl mx-auto space-y-6">
            <div class="rounded-lg bg-indigo-600 dark:bg-indigo-900 shadow p-6 sm:p-8 space-y-6">
                <div class="flex items-center justify-between gap-6">
                    <div>
                        <h3 class="text-2xl sm:text-3xl font-semibold text-white">
                            {{ recommendedGetsDiscount ? 'Give a month, get a month' : 'Recommend and get a free month' }}
                        </h3>
                        <p class="mt-2 text-indigo-100">
                            <template v-if="recommendedGetsDiscount">Recommend {{ appName }} to someone who builds with Laravel and you both save.</template>
                            <template v-else>Recommend {{ appName }} to someone who builds with Laravel and save on your own plan.</template>
                        </p>
                    </div>
                    <div class="hidden sm:flex size-16 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white">
                        <GiftIcon class="size-8" />
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-2 rounded-lg bg-white dark:bg-dark-900 p-2">
                    <span class="min-w-0 flex-1 px-2 py-1 break-all font-mono text-sm text-gray-700 dark:text-dark-200">{{ link }}</span>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-400 focus:ring-offset-2 dark:focus:ring-offset-dark-900"
                        @click="copyLink"
                    >
                        <component :is="copied ? ClipboardCheckIcon : ClipboardIcon" class="size-4" />
                        <span aria-live="polite">{{ copied ? 'Copied' : 'Copy link' }}</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="me-1 text-indigo-100">Or share via</span>
                    <a
                        v-for="target in shareTargets"
                        :key="target.name"
                        :href="target.href"
                        :target="target.external ? '_blank' : null"
                        :rel="target.external ? 'noopener' : null"
                        class="inline-flex items-center gap-2 rounded-md bg-white/10 px-3 py-1.5 font-medium text-white transition hover:bg-white/20 focus:outline-none focus:ring-2 focus:ring-white"
                    >
                        <component :is="target.icon" class="size-4" />
                        {{ target.name }}
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4" :class="{'sm:grid-cols-2': recommendedGetsDiscount}">
                <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-6">
                    <div class="text-sm text-gray-500 dark:text-dark-400">You get</div>
                    <div class="mt-1 text-xl font-semibold text-gray-900 dark:text-dark-100">1 free month</div>
                    <div class="mt-1 text-sm text-gray-600 dark:text-dark-400">for every invited team that starts paying, 2 months for a yearly plan</div>
                </div>
                <div v-if="recommendedGetsDiscount" class="bg-white dark:bg-dark-800 shadow rounded-lg p-6">
                    <div class="text-sm text-gray-500 dark:text-dark-400">They get</div>
                    <div class="mt-1 text-xl font-semibold text-gray-900 dark:text-dark-100">Their first month free</div>
                    <div class="mt-1 text-sm text-gray-600 dark:text-dark-400">on any monthly plan</div>
                </div>
            </div>

            <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-dark-100">{{ hasRecommendations ? 'Your progress' : 'How it works' }}</h3>
                <ol class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-6">
                    <li v-for="(step, index) in steps" :key="step.title" class="flex sm:flex-col gap-4 sm:gap-3">
                        <div class="flex items-center gap-3 self-start sm:self-stretch">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300">
                                <component :is="step.icon" class="size-5" />
                            </div>
                            <div v-if="index < steps.length - 1" class="hidden sm:block h-px flex-1 bg-gray-200 dark:bg-dark-700" />
                        </div>
                        <div>
                            <div v-if="hasRecommendations" class="text-2xl font-semibold text-gray-900 dark:text-dark-100">{{ step.value }}</div>
                            <div class="font-medium text-gray-900 dark:text-dark-100">{{ step.title }}</div>
                            <div class="mt-1 text-sm text-gray-600 dark:text-dark-400">{{ step.text }}</div>
                        </div>
                    </li>
                </ol>
            </div>

            <p class="text-xs text-gray-500 dark:text-dark-400">
                Up to {{ maxMonthsPerYear }} free months per year. Free months are credited to your next renewals, so they apply once you are on a paid plan.
                Teams count when they sign up through your link and are new to {{ appName }}.
            </p>
        </div>
    </AppLayout>
</template>
