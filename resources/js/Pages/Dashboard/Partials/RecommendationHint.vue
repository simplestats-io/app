<script setup>
import {Link, router} from '@inertiajs/vue3';
import GiftIcon from 'bootstrap-icons/icons/gift.svg?component';
import HeartIcon from 'bootstrap-icons/icons/heart.svg?component';
import CloseIcon from 'bootstrap-icons/icons/x-lg.svg?component';

const props = defineProps({
    hint: {type: Object, required: true},
});

const appName = import.meta.env.VITE_APP_NAME;

const hide = () => {
    router.post(route('recommendations.hide-hint'), {type: props.hint.type}, {preserveScroll: true});
};
</script>

<template>
    <div class="flex items-center gap-3 px-4 py-3 mb-6 rounded-md border border-indigo-200 bg-indigo-50 text-sm text-indigo-900 dark:border-indigo-900 dark:bg-indigo-950 dark:text-indigo-100">
        <HeartIcon v-if="hint.type === 'share'" class="size-5 shrink-0 text-indigo-500" />
        <GiftIcon v-else class="size-5 shrink-0 text-indigo-500" />
        <div class="flex-1">
            <template v-if="hint.type === 'share'">
                Enjoying {{ appName }}? It's a small open source project, so word of mouth helps it most.
                <a class="font-bold underline" :href="hint.githubUrl" target="_blank" rel="noopener">Star it on GitHub</a>
                or
                <a class="font-bold underline" :href="hint.shareUrl" target="_blank" rel="noopener">share it on X</a>.
            </template>
            <template v-else-if="hint.type === 'welcome'">
                You joined {{ appName }} through a recommendation: use the code
                <span class="font-mono font-bold">{{ hint.code }}</span>
                at checkout and get your first month on any monthly plan for free.
                <Link class="font-bold underline" :href="route('spark.portal')">See the plans</Link>
            </template>
            <template v-else>
                Know someone who would like {{ appName }}? Share your invite link and get a free month for every team that starts paying.
                <Link class="font-bold underline" :href="route('recommendations.index')">Recommend a friend</Link>
            </template>
        </div>
        <button type="button" aria-label="Hide" class="text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-200" @click="hide">
            <CloseIcon class="size-4" />
        </button>
    </div>
</template>
