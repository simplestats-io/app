<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import InputLabel from "@/Components/InputLabel.vue";
import ActionMessage from "@/Components/ActionMessage.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import InputError from "@/Components/InputError.vue";
import FormSection from "@/Components/FormSection.vue";
import TextInput from "@/Components/TextInput.vue";
import SectionBorder from "@/Components/SectionBorder.vue";
import ActionTable from "@/Components/ActionTable.vue";
import {Link, useForm} from "@inertiajs/vue3";
import UsageField from "@/Components/Project/UsageField.vue";
import FlagsField from "@/Components/Project/FlagsField.vue";
import ProjectFavicon from "@/Components/ProjectFavicon.vue";
import ChevronRightIcon from "bootstrap-icons/icons/chevron-right.svg?component";

defineProps({
    projects: Object,
    search: String,
    permissions: Object,
    usages: Object,
    flags: Object,
});

const createProjectForm = useForm({
    name: '',
    domain: '',
    usage: 0,
    flags: 0,
});

const createProject = () => {
    createProjectForm.post(route('projects.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createProjectForm.reset();
        },
    });
};

const appName = import.meta.env.VITE_APP_NAME;
</script>

<template>
    <AppLayout title="Projects">
        <template #header>
            Projects
        </template>

        <div>
            <div>
                <FormSection @submitted="createProject">
                    <template #title>
                        Create new Project
                    </template>

                    <template #description>
                        Create a new project and start tracking.
                    </template>

                    <template #form>
                        <div class="col-span-6 sm:col-span-4">
                            <InputLabel for="name" value="Name" />
                            <TextInput
                                id="name"
                                v-model="createProjectForm.name"
                                type="text"
                                class="mt-1 block w-full"
                                autofocus
                                :disabled="! permissions.canCreateProject"
                            />
                            <InputError :message="createProjectForm.errors.name" class="mt-2" />
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <InputLabel for="domain" value="Domain" />
                            <TextInput
                                id="domain"
                                v-model="createProjectForm.domain"
                                type="text"
                                class="mt-1 block w-full"
                                placeholder="example.com"
                                :disabled="! permissions.canCreateProject"
                            />
                            <InputError :message="createProjectForm.errors.domain" class="mt-2" />
                        </div>
                        <UsageField
                            v-model="createProjectForm.usage"
                            :usages="usages"
                            :error="createProjectForm.errors.usage"
                        />
                        <FlagsField
                            v-model="createProjectForm.flags"
                            :flags="flags"
                            :usage="createProjectForm.usage"
                            :usages="usages"
                            :error="createProjectForm.errors.flags"
                        />
                    </template>

                    <template #actions>
                        <ActionMessage :on="createProjectForm.recentlySuccessful" class="me-3">
                            Created.
                        </ActionMessage>

                        <PrimaryButton v-tooltip="!permissions.canCreateProject ? 'You are not allowed to create new projects due to plan or role limitations!' : ''"
                                       :class="{ 'opacity-25': createProjectForm.processing }"
                                       :disabled="createProjectForm.processing || !permissions.canCreateProject"
                        >
                            Create
                        </PrimaryButton>
                    </template>
                </FormSection>

                <div v-if="projects.total > 0 || search">
                    <SectionBorder />

                    <div class="mt-10 sm:mt-0">
                        <ActionTable :links="projects.links" :search="search" search-placeholder="Search projects...">
                            <template #title>
                                Your Projects
                            </template>

                            <template #description>
                                Manage your projects.
                            </template>

                            <template #content>
                                <tr class="text-left font-bold">
                                    <th class="pb-4 pt-6 px-6">Name</th>
                                </tr>
                                <tr class="hover:bg-gray-50 dark:hover:bg-dark-700 text-gray-700 dark:text-dark-300" v-for="project in projects.data" :key="project.uuid">
                                    <td class="border-t">
                                        <Link class="flex items-center px-6 py-4 focus:text-indigo-500" :href="route('projects.show', project)">
                                            <ProjectFavicon :domain="project.domain" size="size-7" class="mr-3" />
                                            <div>
                                                <div>{{ project.name }}</div>
                                                <div v-if="project.domain" class="text-sm text-gray-500 dark:text-dark-400">{{ project.domain }}</div>
                                            </div>
                                        </Link>
                                    </td>

                                    <td class="w-px border-t">
                                        <Link class="flex items-center px-4" :href="route('projects.show', project)">
                                            <ChevronRightIcon class="size-6" />
                                        </Link>
                                    </td>
                                </tr>
                                <tr v-if="search && projects.total === 0">
                                    <td class="border-t px-6 py-4 text-gray-500 dark:text-dark-400">
                                        No projects match your search.
                                    </td>
                                </tr>
                            </template>
                        </ActionTable>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
