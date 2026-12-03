<x-mcp::app :title="config('app.name')">
    <x-slot:head>
        <style>
            [x-cloak] {
                display: none !important;
            }

            body {
                margin: 0;
                font-family: var(--font-sans, system-ui, -apple-system, sans-serif);
                color: var(--color-text-primary, light-dark(#171717, #fafafa));
                background: var(--color-background-primary, transparent);
            }
        </style>
        <script>
            function initialInput(field) {
                if (field.type === 'multi') {
                    return (field.value ?? []).map(String);
                }

                if (field.value === null || field.value === undefined) {
                    return '';
                }

                if (field.type === 'list') {
                    return [].concat(field.value).join('\n');
                }

                if (field.type === 'boolean') {
                    return ['1', 'true', 'yes', 'on'].includes(String(field.value).toLowerCase()) ? 'true' : 'false';
                }

                return String(field.value);
            }

            function structuredResult(result) {
                if (result?.structuredContent) {
                    return result.structuredContent;
                }

                try {
                    return JSON.parse(result?.content?.[0]?.text ?? '');
                } catch {
                    return null;
                }
            }

            document.addEventListener('alpine:init', () => {
                Alpine.data('changeForm', () => ({
                    app: null,
                    form: null,
                    inputs: {},
                    status: 'idle',
                    message: '',
                    apiToken: null,

                    init() {
                        createMcpApp(async (app) => {
                            this.app = app;
                            app.autoResize();
                            app.onToolResult((result) => this.load(result));
                        });
                    },

                    load(result) {
                        const form = structuredResult(result);

                        if (result?.isError || !form?.fields) {
                            this.status = 'failed';
                            this.message = result?.content?.[0]?.text ?? '';

                            return;
                        }

                        this.inputs = Object.fromEntries(form.fields.map((field) => [field.key, initialInput(field)]));
                        this.form = form;
                    },

                    async submit() {
                        this.status = 'sending';
                        this.message = '';

                        let result;
                        try {
                            // postMessage cannot clone Alpine's reactive proxy, so the values go as a plain copy.
                            const values = JSON.parse(JSON.stringify(this.inputs));
                            result = await this.app.callServerTool({ name: 'submit-change-form', arguments: { form_id: this.form.form_id, values } });
                        } catch (error) {
                            this.status = 'failed';
                            this.message = String(error?.message ?? error);

                            return;
                        }

                        if (result.isError) {
                            this.status = 'failed';
                            this.message = result.content?.[0]?.text ?? '';

                            return;
                        }

                        this.status = 'done';
                        this.apiToken = structuredResult(result)?.api_token ?? null;

                        try {
                            // Only a fixed text: the result holds tracked data and the API token, which must not reach the model as the user's words.
                            await this.app.sendMessage(`I submitted the form "${this.form.title}" and it was saved. Read the details with your tools if you need them.`);
                        } catch {
                            // A host without messages still shows "Saved."; the model learns it on the next turn.
                        }
                    },
                }));
            });
        </script>
    </x-slot:head>

    <div x-data="changeForm" x-cloak class="p-4 text-sm">
        <p x-show="!form && status !== 'failed'" class="opacity-70">Loading form...</p>

        <template x-if="form">
            <form @submit.prevent="submit" class="space-y-3">
                <h2 class="text-base font-semibold" x-text="form.title"></h2>

                <template x-for="field in form.fields" :key="field.key">
                    <div class="space-y-1">
                        <span class="block font-medium">
                            <span x-text="field.label"></span>
                            <span x-show="field.required && field.type !== 'fixed'" class="opacity-60" title="Required">*</span>
                        </span>

                        <template x-if="field.type === 'fixed'">
                            <span class="block opacity-80" x-text="field.display"></span>
                        </template>

                        <template x-if="['text', 'email', 'date', 'number'].includes(field.type)">
                            <input
                                :type="field.type === 'number' ? 'text' : field.type"
                                :inputmode="field.type === 'number' ? 'decimal' : null"
                                :required="field.required"
                                :aria-label="field.label"
                                x-model="inputs[field.key]"
                                class="w-full rounded-md border border-neutral-300 bg-transparent px-2 py-1.5 dark:border-neutral-600"
                            >
                        </template>

                        <template x-if="field.type === 'list'">
                            <textarea
                                rows="3"
                                :required="field.required"
                                :aria-label="field.label"
                                placeholder="One per line"
                                x-model="inputs[field.key]"
                                class="w-full rounded-md border border-neutral-300 bg-transparent px-2 py-1.5 dark:border-neutral-600"
                            ></textarea>
                        </template>

                        <template x-if="field.type === 'choice' || field.type === 'boolean'">
                            <select
                                :required="field.required"
                                :aria-label="field.label"
                                x-model="inputs[field.key]"
                                class="w-full rounded-md border border-neutral-300 bg-transparent px-2 py-1.5 dark:border-neutral-600"
                            >
                                <option value="">-</option>
                                <template x-for="option in (field.type === 'boolean' ? [{ value: 'true', label: 'Yes' }, { value: 'false', label: 'No' }] : field.options ?? [])" :key="option.value">
                                    <option :value="String(option.value)" x-text="option.label" :selected="String(option.value) === inputs[field.key]"></option>
                                </template>
                            </select>
                        </template>

                        <p x-show="field.hint" class="text-xs opacity-70" x-text="field.hint"></p>

                        <template x-if="field.type === 'multi'">
                            <div class="flex flex-wrap gap-x-4 gap-y-1">
                                <template x-for="option in field.options ?? []" :key="option.value">
                                    <label class="inline-flex items-center gap-1.5">
                                        <input type="checkbox" :value="String(option.value)" x-model="inputs[field.key]">
                                        <span x-text="option.label"></span>
                                    </label>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>

                <div class="flex items-center gap-3 pt-1">
                    <button
                        type="submit"
                        :disabled="status === 'sending' || status === 'done'"
                        class="rounded-md bg-neutral-900 px-3 py-1.5 font-medium text-white disabled:opacity-50 dark:bg-neutral-100 dark:text-neutral-900"
                        x-text="status === 'sending' ? 'Saving...' : 'Save'"
                    ></button>
                    <span x-show="status === 'done'">Saved.</span>
                </div>

                <div x-show="apiToken" class="space-y-1">
                    <span class="block font-medium">API token (shown only once, copy it now)</span>
                    <code class="block break-all rounded-md border border-neutral-300 px-2 py-1.5 dark:border-neutral-600" x-text="apiToken"></code>
                </div>
            </form>
        </template>

        <p x-show="status === 'failed'" class="mt-3 text-red-600 dark:text-red-400">
            <span>Not saved.</span>
            <span x-text="message"></span>
        </p>
    </div>
</x-mcp::app>
