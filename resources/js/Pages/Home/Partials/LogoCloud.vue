<script setup>
import {logoCloud} from "@/Data/logoCloud.js";

// The logos are alpha masks, so one asset renders in the current text color for light and dark mode.
const maskStyle = (logo) => ({
    width: `${logo.width}px`,
    height: `${logo.height}px`,
    maskImage: `url(${logo.src})`,
    WebkitMaskImage: `url(${logo.src})`,
});
</script>

<template>
    <section class="mt-16 flex justify-center" aria-labelledby="logo-cloud-heading">
        <div class="w-full max-w-screen-lg text-center">
            <h2 id="logo-cloud-heading" class="px-4 text-sm font-medium text-gray-500 dark:text-dark-300 text-balance">
                {{ $t('Trusted by companies and creators') }}
            </h2>
            <div class="marquee mt-6 overflow-hidden">
                <!-- Two identical copies: the track moves by exactly one copy width, so the loop has no visible jump. -->
                <div class="marquee-track flex w-max">
                    <ul
                        v-for="copy in 2"
                        :key="copy"
                        class="marquee-copy flex shrink-0 items-center gap-x-12 pr-12"
                        :aria-hidden="copy === 2 ? 'true' : undefined"
                    >
                        <li v-for="logo in logoCloud" :key="logo.name" class="flex h-14 items-center">
                            <a
                                :href="logo.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                :aria-label="logo.name"
                                :tabindex="copy === 2 ? -1 : undefined"
                                class="group block rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-4 dark:focus-visible:ring-offset-dark-900"
                            >
                                <span
                                    class="logo-mask block bg-gray-400 dark:bg-dark-400 transition-colors duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:bg-gray-900 dark:group-hover:bg-white"
                                    :style="maskStyle(logo)"
                                ></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.logo-mask {
    mask-size: contain;
    mask-repeat: no-repeat;
    mask-position: center;
    -webkit-mask-size: contain;
    -webkit-mask-repeat: no-repeat;
    -webkit-mask-position: center;
}

.marquee {
    mask-image: linear-gradient(to right, transparent, black 10%, black 90%, transparent);
    -webkit-mask-image: linear-gradient(to right, transparent, black 10%, black 90%, transparent);
}

/* Linear on purpose: an eased curve would make the endless loop visibly pulse. */
.marquee-track {
    animation: marquee 40s linear infinite;
}

.marquee:hover .marquee-track,
.marquee:focus-within .marquee-track {
    animation-play-state: paused;
}

@keyframes marquee {
    to {
        transform: translateX(-50%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .marquee {
        mask-image: none;
        -webkit-mask-image: none;
    }

    .marquee-track {
        animation: none;
        width: auto;
        justify-content: center;
    }

    .marquee-copy {
        flex-wrap: wrap;
        justify-content: center;
        row-gap: 2rem;
        padding-right: 0;
        padding-inline: 1rem;
    }

    .marquee-copy[aria-hidden="true"] {
        display: none;
    }
}
</style>
