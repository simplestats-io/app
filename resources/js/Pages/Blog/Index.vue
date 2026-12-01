<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Header from "@/Pages/Home/Partials/Header.vue";
import Footer from "@/Components/Footer.vue";
import Gradient from "@/Pages/Home/Partials/Gradient.vue";
import BlogPostCard from "@/Components/Blog/BlogPostCard.vue";

defineProps({
    posts: Object,
    tags: Array,
    activeTag: String,
});

const pillClass = (active) => [
    'whitespace-nowrap rounded-full px-3 py-1.5 text-xs font-medium transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
    active
        ? 'bg-indigo-600 text-white shadow-sm'
        : 'text-gray-600 dark:text-dark-300 hover:bg-gray-100 hover:text-gray-900 dark:hover:bg-dark-700 dark:hover:text-white',
];
</script>

<template>
    <Head :title="activeTag ? `Blog: ${activeTag}` : 'Blog'" />

    <Gradient position="fixed" />

    <Header />

    <div class="min-h-screen relative">
        <div class="max-w-7xl mx-auto px-6 py-16">
            <header class="pt-8 text-center">
                <h1 class="mx-auto max-w-3xl text-4xl sm:text-5xl md:text-6xl font-semibold tracking-tight leading-none text-gray-900 dark:text-white [text-wrap:balance]">
                    Know where your Laravel
                    <span class="relative inline-block">
                        <span class="absolute inset-x-0 bottom-1 h-3 -skew-x-6 bg-indigo-200/70 dark:bg-indigo-500/30"></span>
                        <span class="relative">customers</span>
                    </span>
                    come from
                </h1>
                <p class="mx-auto mt-6 max-w-2xl text-lg font-light text-gray-500 dark:text-dark-400 [text-wrap:pretty]">
                    Insights, tutorials, and updates from the SimpleStats team.
                </p>
            </header>

            <nav
                v-if="tags.length"
                aria-label="Filter posts by tag"
                class="mt-10 flex justify-center"
            >
                <div class="max-w-full overflow-x-auto rounded-full bg-white/70 dark:bg-dark-800/70 p-1 ring-1 ring-gray-950/5 dark:ring-white/10 shadow-sm backdrop-blur [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <div class="flex w-max items-center gap-0.5">
                        <Link
                            :href="route('blog.index')"
                            :class="pillClass(!activeTag)"
                            preserve-scroll
                        >
                            All
                        </Link>
                        <Link
                            v-for="tag in tags"
                            :key="tag"
                            :href="route('blog.index', { tag })"
                            :class="pillClass(tag === activeTag)"
                            preserve-scroll
                        >
                            {{ tag }}
                        </Link>
                    </div>
                </div>
            </nav>

            <div v-if="posts.data.length" class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                <BlogPostCard v-for="post in posts.data" :key="post.slug" :post="post" />
            </div>

            <div v-else class="mt-12 text-center text-gray-500 dark:text-dark-400">
                No blog posts yet.
            </div>

            <!-- Pagination -->
            <div v-if="posts.links && posts.last_page > 1" class="mt-12 flex justify-center gap-2">
                <Link
                    v-for="link in posts.links"
                    :key="link.label"
                    :href="link.url ?? '#'"
                    class="px-4 py-2 rounded-lg text-sm transition-colors"
                    :class="{
                        'bg-indigo-600 text-white': link.active,
                        'bg-white dark:bg-dark-800 text-gray-700 dark:text-dark-300 hover:bg-gray-100 dark:hover:bg-dark-700 border border-gray-200 dark:border-dark-700': !link.active && link.url,
                        'text-gray-400 dark:text-dark-600 cursor-default': !link.url,
                    }"
                    v-html="link.label"
                    :preserve-scroll="true"
                />
            </div>
        </div>
    </div>

    <Footer />
</template>
