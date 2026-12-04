<script setup>
import ApplicationIcon from '@/Components/ApplicationIcon.vue';
import {ref} from "vue";
import {Head, router} from "@inertiajs/vue3";
import StatsCharts from "@/Pages/Dashboard/Partials/StatsCharts.vue";
import SelectInput from "@/Components/SelectInput.vue";
import StatsIcon from "@/Components/StatsIcon.vue";
import ProjectFavicon from "@/Components/ProjectFavicon.vue";
import {formatMap} from "@/Helpers/NumberHelpers.js";

const props = defineProps({
    token: String,
    project: Object,
    stats: [Array, Object],
    mrrSeries: {type: Array, default: null},
    topLists: {type: Object, default: null},
    filters: Object,
    presets: Array,
    usageBits: Object,
    flagBits: Object,
});

const appName = import.meta.env.VITE_APP_NAME;

const preset = ref(props.filters.preset);

const changePreset = () => {
    router.get(route('share-links.show', props.token), {preset: preset.value}, {preserveScroll: true});
};

const topListMeta = {
    track_referer: {title: 'Top Referrers', column: 'Referrer', icon: 'favicon'},
    location_country: {title: 'Top Countries', column: 'Country', icon: 'country'},
};

const maxVisitors = (rows) => Math.max(1, ...rows.map((row) => row.visitors));
</script>

<template>
    <div class="min-h-screen bg-gray-50 dark:bg-dark-900">
        <Head :title="`${project.name} Stats`">
            <meta name="robots" content="noindex, nofollow">
        </Head>

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <header class="flex flex-col gap-4 border-b pb-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <ProjectFavicon :domain="project.domain" size="size-8" />
                    <div>
                        <h1 class="text-xl font-semibold text-gray-900 dark:text-white">{{ project.name }}</h1>
                        <p class="text-sm text-gray-500 dark:text-dark-400">Shared stats</p>
                    </div>
                </div>
                <div class="w-full sm:w-48">
                    <SelectInput
                        id="sharedPreset"
                        v-model="preset"
                        aria-label="Time range"
                        class="block w-full dark:!bg-dark-800"
                        :options="presets"
                        @change="changePreset"
                    />
                </div>
            </header>

            <main class="space-y-6">
                <StatsCharts
                    :filters="filters"
                    :teamStats="{stats, statsPrev: null}"
                    :currentProject="project"
                    :usageBits="usageBits"
                    :flagBits="flagBits"
                    :mrrSeries="mrrSeries"
                    :linkable="false"
                />

                <div v-if="props.topLists" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <section v-for="(rows, type) in props.topLists" :key="type" class="min-w-0 space-y-3">
                        <h2 class="text-sm font-semibold uppercase tracking-wider text-gray-500 dark:text-dark-400">
                            {{ topListMeta[type].title }}
                        </h2>
                        <div class="rounded-md border bg-white p-3 dark:bg-dark-800">
                            <div class="flex justify-between px-2 pb-2 text-xs font-medium uppercase tracking-wider text-gray-400">
                                <span>{{ topListMeta[type].column }}</span>
                                <span>Visitors</span>
                            </div>
                            <ul v-if="rows.length" class="space-y-1">
                                <li v-for="row in rows" :key="row.name" class="relative flex justify-between gap-4 px-2 py-1.5 text-sm">
                                    <div class="absolute inset-y-0 left-0 bg-blue-50 dark:bg-blue-500/10" :style="{width: `${row.visitors / maxVisitors(rows) * 100}%`}"></div>
                                    <span class="relative flex min-w-0 items-center gap-2 text-gray-700 dark:text-dark-300">
                                        <StatsIcon :statsName="row.name" :statsType="type" :statsIconType="topListMeta[type].icon" class="shrink-0 !mt-0 leading-none" />
                                        <span class="truncate">{{ row.label ?? 'Unknown' }}</span>
                                    </span>
                                    <span class="relative font-medium text-gray-900 dark:text-white">{{ formatMap.number(row.visitors) }}</span>
                                </li>
                            </ul>
                            <p v-else class="px-2 py-4 text-sm text-gray-500 dark:text-dark-400">No data in this range.</p>
                        </div>
                    </section>
                </div>
            </main>

            <footer class="flex justify-center pt-4">
                <a
                    href="https://simplestats.io/?ref=share-link"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-full border bg-white px-4 py-2 text-sm text-gray-600 transition-colors duration-300 hover:border-blue-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:bg-dark-800 dark:text-dark-300"
                >
                    <ApplicationIcon class="h-3 w-4" aria-hidden="true" />
                    <span>Powered by <span class="font-semibold">{{ appName }}</span></span>
                </a>
            </footer>
        </div>
    </div>
</template>
