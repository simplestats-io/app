<script setup>
import {computed, onBeforeUnmount, ref, watch} from 'vue';
import {router, usePage} from '@inertiajs/vue3';
import SectionTitle from './SectionTitle.vue';
import Pagination from "@/Components/Pagination.vue";
import TextInput from "@/Components/TextInput.vue";
import SearchIcon from 'bootstrap-icons/icons/search.svg?component';

const props = defineProps({
    links: Array,
    maxWidth: {type: String, default: 'max-w-3xl'},
    // The current search term as the server applied it. Passing it (even as '') makes the table searchable.
    search: {type: String, default: null},
    searchPlaceholder: {type: String, default: 'Search...'},
});

const page = usePage();
const term = ref(props.search ?? '');

// Shown together with the pagination (same threshold as Pagination.vue). An active
// term keeps it visible when the filtered result fits on a single page.
const showSearch = computed(() => props.search !== null && (props.links.length > 3 || props.search !== ''));

let debounce = null;
// The term of the last request, not of the last response: the prop lags behind while a search is in flight.
let requested = term.value;

watch(term, (value) => {
    clearTimeout(debounce);

    debounce = setTimeout(() => {
        const search = value.trim();

        if (search === requested) {
            return;
        }

        requested = search;

        const [path, query = ''] = page.url.split('?');
        const params = new URLSearchParams(query);

        params.delete('page');

        if (search === '') {
            params.delete('search');
        } else {
            params.set('search', search);
        }

        const queryString = params.toString();

        router.get(queryString ? `${path}?${queryString}` : path, {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 300);
});

// A pending search would cancel a navigation the user started in the meantime (row click, form submit).
const stopListening = router.on('start', (event) => {
    if (!event.detail.visit.async) {
        clearTimeout(debounce);
    }
});

onBeforeUnmount(() => {
    clearTimeout(debounce);
    stopListening();
});
</script>

<template>
    <div :class="maxWidth" class="mx-auto">
        <SectionTitle>
            <template #title>
                <slot name="title" />
            </template>
            <template #description>
                <slot name="description" />
            </template>
            <template #aside>
                <div v-if="showSearch" class="flex h-full items-end gap-3 pb-3">
                    <div class="relative w-40 sm:w-64">
                        <SearchIcon class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
                        <TextInput
                            v-model="term"
                            type="search"
                            class="block w-full pl-9 text-sm"
                            maxlength="255"
                            :placeholder="searchPlaceholder"
                            :aria-label="searchPlaceholder"
                        />
                    </div>
                    <slot name="aside" />
                </div>
                <slot v-else name="aside" />
            </template>
        </SectionTitle>

        <div class="mt-5 md:mt-0 md:col-span-2">
            <div class="bg-white dark:bg-dark-800 border rounded-md shadow overflow-x-auto">
                <table class="w-full whitespace-nowrap">
                    <slot name="content" />
                </table>
            </div>

            <div class="flex flex-row-reverse">
                <Pagination class="mt-6" :links="links" />
            </div>
        </div>
    </div>
</template>
