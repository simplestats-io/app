<script setup>
import {computed, ref} from 'vue';
import {router, useForm} from '@inertiajs/vue3';
import Checkbox from '@/Components/Checkbox.vue';
import DangerButton from '@/Components/DangerButton.vue';
import DialogModal from '@/Components/DialogModal.vue';
import FormSection from '@/Components/FormSection.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import {copyToClipboard} from '@/Helpers/ClipboardHelpers.js';
import ClipboardIcon from 'bootstrap-icons/icons/clipboard.svg?component';
import CheckIcon from 'bootstrap-icons/icons/check2.svg?component';
import LinkIcon from 'bootstrap-icons/icons/link-45deg.svg?component';
import OpenIcon from 'bootstrap-icons/icons/box-arrow-up-right.svg?component';

const props = defineProps({
    project: Object,
    shares: Array,
});

const activeCount = computed(() => props.shares.filter((share) => ! share.expired).length);

const form = useForm({
    show_revenue: false,
    show_breakdowns: true,
    expires_at: '',
});

const options = [
    {key: 'show_revenue', title: 'Revenue', description: 'Net revenue, ARPU, MRR and paying users.'},
    {key: 'show_breakdowns', title: 'Top sources and countries', description: 'The ten biggest referrers and countries by visitors.'},
];

const showingLinks = ref(false);
const shareBeingRevoked = ref(null);
const createdUuid = ref(null);

const openLinks = () => {
    shareBeingRevoked.value = null;
    createdUuid.value = null;
    showingLinks.value = true;
};

const createShare = () => {
    form.post(route('projects.share-links.store', props.project), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            openLinks();
            createdUuid.value = props.shares[0]?.uuid ?? null;
        },
    });
};

const revokeShare = (share) => {
    router.delete(route('share-links.destroy', share), {
        preserveScroll: true,
        onFinish: () => {
            shareBeingRevoked.value = null;
        },
    });
};

const copiedUuid = ref(null);

const copyLink = async (share) => {
    if (await copyToClipboard(share.url)) {
        copiedUuid.value = share.uuid;
        setTimeout(() => {
            copiedUuid.value = null;
        }, 2000);
    }
};

// The server validates "after today" in the team timezone, so the picker starts at the local tomorrow.
const tomorrowDate = new Date();
tomorrowDate.setDate(tomorrowDate.getDate() + 1);
const tomorrow = [tomorrowDate.getFullYear(), String(tomorrowDate.getMonth() + 1).padStart(2, '0'), String(tomorrowDate.getDate()).padStart(2, '0')].join('-');

const formatDate = (isoDate) => {
    const [year, month, day] = isoDate.split('-').map(Number);

    return new Date(year, month - 1, day).toLocaleDateString();
};
</script>

<template>
    <div>
        <FormSection @submitted="createShare">
            <template #title>
                Share Dashboard
            </template>

            <template #description>
                Create a view only page with this project's stats. Anyone with the link can open it without an account.
            </template>

            <template #form>
                <div class="col-span-6">
                    <InputLabel value="What to include" />
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="flex gap-3 rounded-md border border-indigo-400 bg-indigo-50 p-3 dark:border-indigo-500 dark:bg-indigo-500/10">
                            <Checkbox :checked="true" disabled class="mt-0.5" />
                            <span>
                                <span class="block text-sm font-medium text-gray-900 dark:text-white">Traffic and users</span>
                                <span class="block text-sm text-gray-500 dark:text-dark-400">Visitors, registrations and activity. Always included.</span>
                            </span>
                        </div>
                        <label
                            v-for="option in options"
                            :key="option.key"
                            class="flex cursor-pointer gap-3 rounded-md border p-3 transition-colors duration-300"
                            :class="form[option.key] ? 'border-indigo-400 bg-indigo-50 dark:border-indigo-500 dark:bg-indigo-500/10' : 'hover:border-gray-400 dark:hover:border-dark-500'"
                        >
                            <Checkbox v-model:checked="form[option.key]" class="mt-0.5" />
                            <span>
                                <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ option.title }}</span>
                                <span class="block text-sm text-gray-500 dark:text-dark-400">{{ option.description }}</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="col-span-6 sm:col-span-3">
                    <InputLabel for="share_expires_at" value="Expires on" />
                    <TextInput id="share_expires_at" v-model="form.expires_at" type="date" :min="tomorrow" class="mt-1 block w-full" />
                    <p class="mt-2 text-sm text-gray-500 dark:text-dark-400">Without a date the link works until you revoke it.</p>
                    <InputError :message="form.errors.expires_at" class="mt-2" />
                </div>
            </template>

            <template #actions>
                <SecondaryButton v-if="shares.length" class="me-auto" @click="openLinks">
                    <LinkIcon class="me-2 size-4" />
                    {{ activeCount === 1 ? '1 active link' : `${activeCount} active links` }}
                </SecondaryButton>

                <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    Create link
                </PrimaryButton>
            </template>
        </FormSection>

        <DialogModal :show="showingLinks" @close="showingLinks = false">
            <template #title>
                Share Links
            </template>

            <template #content>
                <p v-if="! shares.length">
                    All share links are revoked.
                </p>

                <template v-else>
                    <p class="mb-3">
                        Revoke a link to stop access right away.
                    </p>
                    <ul class="max-h-96 divide-y overflow-y-auto rounded-md border dark:divide-dark-700">
                        <li
                            v-for="share in shares"
                            :key="share.uuid"
                            class="flex items-center justify-between gap-4 px-3 py-3"
                            :class="{ 'bg-indigo-50 dark:bg-indigo-500/10': createdUuid === share.uuid }"
                        >
                            <div class="min-w-0 space-y-2">
                                <div class="truncate font-mono text-sm" :class="share.expired ? 'text-gray-400 dark:text-dark-500 line-through' : 'text-gray-900 dark:text-white'">
                                    {{ share.url }}
                                </div>
                                <div class="flex flex-wrap gap-2 text-xs">
                                    <span v-if="createdUuid === share.uuid" class="rounded-md border border-indigo-400 px-2 py-0.5 text-indigo-600 dark:border-indigo-500 dark:text-indigo-300">
                                        New
                                    </span>
                                    <span class="rounded-md border px-2 py-0.5 text-gray-600 dark:text-dark-300">
                                        {{ share.show_revenue ? 'With revenue' : 'No revenue' }}
                                    </span>
                                    <span class="rounded-md border px-2 py-0.5 text-gray-600 dark:text-dark-300">
                                        {{ share.show_breakdowns ? 'With top lists' : 'No top lists' }}
                                    </span>
                                    <span v-if="share.expired" class="rounded-md border border-red-300 px-2 py-0.5 text-red-600 dark:border-red-500/40 dark:text-red-400">
                                        Expired {{ formatDate(share.expires_on) }}
                                    </span>
                                    <span v-else-if="share.expires_on" class="rounded-md border px-2 py-0.5 text-gray-600 dark:text-dark-300">
                                        Expires {{ formatDate(share.expires_on) }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="shareBeingRevoked === share.uuid" class="flex shrink-0 items-center gap-3">
                                <button type="button" class="cursor-pointer text-sm text-gray-500 dark:text-dark-300" @click="shareBeingRevoked = null">
                                    Cancel
                                </button>
                                <DangerButton type="button" @click="revokeShare(share)">
                                    Revoke
                                </DangerButton>
                            </div>
                            <div v-else class="flex shrink-0 items-center gap-1">
                                <template v-if="! share.expired">
                                    <a :href="share.url" target="_blank" rel="noopener" aria-label="Open link" v-tooltip="'Open link'" class="rounded-md p-2 text-gray-400 transition-colors duration-300 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-dark-700 dark:hover:text-gray-300">
                                        <OpenIcon class="size-4" />
                                    </a>
                                    <button type="button" aria-label="Copy link" v-tooltip="copiedUuid === share.uuid ? 'Copied' : 'Copy link'" class="rounded-md p-2 text-gray-400 transition-colors duration-300 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-dark-700 dark:hover:text-gray-300" @click="copyLink(share)">
                                        <CheckIcon v-if="copiedUuid === share.uuid" class="size-4 text-green-600" />
                                        <ClipboardIcon v-else class="size-4" />
                                    </button>
                                </template>
                                <button type="button" class="ms-2 cursor-pointer text-sm text-red-500" @click="shareBeingRevoked = share.uuid">
                                    Revoke
                                </button>
                            </div>
                        </li>
                    </ul>
                </template>
            </template>

            <template #footer>
                <SecondaryButton @click="showingLinks = false">
                    Close
                </SecondaryButton>
            </template>
        </DialogModal>
    </div>
</template>
