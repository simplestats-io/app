<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Welcome from "@/Pages/Home/Partials/Welcome.vue";
import Footer from "@/Components/Footer.vue";

defineProps({
    plans: Array,
    banners: Array,
    discount: Number,
    latestPosts: Array,
});

const appName = import.meta.env.VITE_APP_NAME;
</script>

<template>
    <Head :title="`${$t('Laravel Analytics with Revenue Attribution')} | ${appName}`" />

    <Welcome :plans="plans" :banners="banners" :discount="discount" :latest-posts="latestPosts" />

    <Footer />
</template>
