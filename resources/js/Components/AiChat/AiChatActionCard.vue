<script setup>
import {computed, reactive, ref} from 'vue';
import {useAiChat} from '@/Composables/useAiChat.js';
import {copyToClipboard} from '@/Helpers/ClipboardHelpers.js';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import SelectInput from '@/Components/SelectInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ShieldCheckIcon from 'bootstrap-icons/icons/shield-check.svg?component';
import CheckCircleIcon from 'bootstrap-icons/icons/check-circle-fill.svg?component';
import XCircleIcon from 'bootstrap-icons/icons/x-circle-fill.svg?component';
import SlashCircleIcon from 'bootstrap-icons/icons/slash-circle.svg?component';
import ClipboardIcon from 'bootstrap-icons/icons/clipboard.svg?component';
import ClipboardCheckIcon from 'bootstrap-icons/icons/clipboard-check.svg?component';

const props = defineProps({
    action: Object,
});

const aiChat = useAiChat();
const tokenCopied = ref(false);

const isOpen = computed(() => ['pending', 'busy'].includes(props.action.state));

// Cards restored from before the fields existed only carry the details.
const fields = computed(() => props.action.fields ?? []);
const editableFields = computed(() => fields.value.filter((field) => field.type !== 'fixed'));

const initialInput = (field) => {
    if (field.type === 'multi') {
        return (field.value ?? []).map(String);
    }

    if (field.value === null || field.value === undefined) {
        return field.type === 'choice' ? null : '';
    }

    if (field.type === 'list') {
        return [].concat(field.value).join('\n');
    }

    return field.type === 'choice' ? field.value : String(field.value);
};

const inputs = reactive(Object.fromEntries(editableFields.value.map((field) => [field.key, initialInput(field)])));

const confirm = () => aiChat.confirmAction(props.action, fields.value.length ? {...inputs} : null);

const status = computed(() => ({
    done: {icon: CheckCircleIcon, class: 'text-green-600 dark:text-green-400'},
    failed: {icon: XCircleIcon, class: 'text-red-600 dark:text-red-400'},
    cancelled: {icon: SlashCircleIcon, class: 'text-gray-500 dark:text-gray-400'},
    superseded: {icon: SlashCircleIcon, class: 'text-gray-500 dark:text-gray-400'},
})[props.action.state] ?? null);

const copyToken = async () => {
    if (await copyToClipboard(props.action.apiToken)) {
        tokenCopied.value = true;
        setTimeout(() => tokenCopied.value = false, 2000);
    }
};
</script>

<template>
    <div class="rounded-lg border px-3 py-2.5 text-sm" :class="isOpen ? 'border-indigo-300 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40' : 'dark:border-dark-700 bg-gray-50 dark:bg-dark-900'">
        <div class="flex items-center gap-2 font-semibold text-gray-900 dark:text-white">
            <ShieldCheckIcon class="size-4 shrink-0 text-indigo-500" />
            {{ action.title }}
        </div>

        <fieldset v-if="fields.length" class="mt-2 space-y-2" :disabled="!isOpen || action.state === 'busy'">
            <div v-for="field in fields" :key="field.key">
                <template v-if="field.type === 'fixed'">
                    <div class="flex gap-2">
                        <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ field.label }}:</span>
                        <span class="min-w-0 break-words text-gray-900 dark:text-gray-100">{{ field.display }}</span>
                    </div>
                </template>
                <template v-else>
                    <label :for="`${action.id}-${field.key}`" class="block text-xs font-medium text-gray-600 dark:text-dark-300">
                        {{ field.label }}<span v-if="field.required" class="text-gray-400"> *</span>
                    </label>
                    <SelectInput v-if="field.type === 'choice'" :id="`${action.id}-${field.key}`" v-model="inputs[field.key]" :options="field.options" track-by="value" label-by="label" class="mt-1 w-full text-sm" />
                    <div v-else-if="field.type === 'multi'" class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        <label v-for="option in field.options" :key="option.value" class="inline-flex items-center gap-1.5 text-gray-900 dark:text-gray-100">
                            <Checkbox v-model:checked="inputs[field.key]" :value="String(option.value)" />
                            {{ option.label }}
                        </label>
                    </div>
                    <textarea v-else-if="field.type === 'list'" :id="`${action.id}-${field.key}`" v-model="inputs[field.key]" rows="2" placeholder="One per line" class="mt-1 w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-dark-700 dark:bg-dark-900 dark:text-dark-300"></textarea>
                    <TextInput v-else :id="`${action.id}-${field.key}`" v-model="inputs[field.key]" :type="['email', 'date'].includes(field.type) ? field.type : 'text'" :inputmode="field.type === 'number' ? 'decimal' : null" class="mt-1 w-full py-1.5 text-sm" />
                    <p v-if="field.hint" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ field.hint }}</p>
                </template>
            </div>
        </fieldset>

        <dl v-else class="mt-2 space-y-1">
            <div v-for="detail in action.details" :key="detail.label" class="flex gap-2">
                <dt class="shrink-0 text-gray-500 dark:text-gray-400">{{ detail.label }}:</dt>
                <dd class="min-w-0 break-words text-gray-900 dark:text-gray-100">{{ detail.value }}</dd>
            </div>
        </dl>

        <div v-if="isOpen" class="mt-3">
            <div class="flex items-center gap-2">
                <PrimaryButton type="button" :disabled="action.state === 'busy' || aiChat.isStreaming.value" @click="confirm()">
                    Confirm
                </PrimaryButton>
                <SecondaryButton type="button" :disabled="action.state === 'busy' || aiChat.isStreaming.value" @click="aiChat.cancelAction(action)">
                    Cancel
                </SecondaryButton>
            </div>
            <p v-if="action.state === 'pending' && action.resultMessage" class="mt-2 text-xs text-red-600 dark:text-red-400">{{ action.resultMessage }}</p>
            <p v-else-if="action.state === 'pending'" class="mt-2 text-xs text-gray-500 dark:text-gray-400">Nothing changes until you confirm.</p>
        </div>

        <div v-else-if="status" class="mt-3 flex items-start gap-2" :class="status.class">
            <component :is="status.icon" class="mt-0.5 size-4 shrink-0" />
            <span>{{ action.resultMessage }}</span>
        </div>

        <div v-if="action.apiToken" class="mt-2 rounded-md border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-2.5 py-2">
            <p class="text-xs text-amber-800 dark:text-amber-300">API token of the new project, shown only this once. Set it as SIMPLESTATS_API_TOKEN in the .env of your app.</p>
            <div class="mt-1.5 flex items-center gap-2">
                <code class="min-w-0 flex-1 truncate text-xs text-gray-900 dark:text-gray-100">{{ action.apiToken }}</code>
                <button type="button" aria-label="Copy API token" v-tooltip="tokenCopied ? 'Copied' : 'Copy'" @click="copyToken()" class="p-1 text-gray-500 hover:text-gray-700 dark:hover:text-gray-300">
                    <component :is="tokenCopied ? ClipboardCheckIcon : ClipboardIcon" class="size-4" />
                </button>
            </div>
        </div>
    </div>
</template>
