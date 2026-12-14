<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import CopyableCode from "@/Components/Project/CopyableCode.vue";

defineProps({
    link: String,
    stats: Object,
    recommendedGetsDiscount: Boolean,
    maxMonthsPerYear: Number,
});

const appName = import.meta.env.VITE_APP_NAME;
</script>

<template>
    <AppLayout title="Recommendations">
        <template #header>
            Recommendations
        </template>

        <div class="max-w-3xl mx-auto space-y-6">
            <p class="text-gray-600 dark:text-dark-400">
                <template v-if="recommendedGetsDiscount">Give a month, get a month: recommend {{ appName }} to someone and you both save.</template>
                <template v-else>Recommend {{ appName }} to someone and get a free month for every team that starts paying.</template>
            </p>

            <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-6 space-y-4">
                <div>
                    <h3 class="text-lg font-medium text-gray-900 dark:text-dark-100">Your invite link</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-dark-400">
                        Share it with friends, clients or other teams who build with Laravel.
                    </p>
                </div>

                <CopyableCode :code="link" copy-label="Copy invite link" />

                <ul class="text-sm text-gray-600 dark:text-dark-400 list-disc ps-5 space-y-1">
                    <li>You get <span class="font-semibold">one free month</span> for every invited team that starts paying (two months for a yearly plan).</li>
                    <li v-if="recommendedGetsDiscount">They get <span class="font-semibold">their first month free</span> on any monthly plan.</li>
                    <li>Up to {{ maxMonthsPerYear }} free months per year. Free months are credited to your next renewals, so they apply once you are on a paid plan.</li>
                    <li>Teams count when they sign up through your link and are new to {{ appName }}.</li>
                </ul>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-5">
                    <div class="text-sm text-gray-500 dark:text-dark-400">Signed up</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-dark-100">{{ stats.signed_up }}</div>
                </div>
                <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-5">
                    <div class="text-sm text-gray-500 dark:text-dark-400">Paying</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-dark-100">{{ stats.paying }}</div>
                </div>
                <div class="bg-white dark:bg-dark-800 shadow rounded-lg p-5">
                    <div class="text-sm text-gray-500 dark:text-dark-400">Rewards credited</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-dark-100">{{ stats.rewarded }}</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
