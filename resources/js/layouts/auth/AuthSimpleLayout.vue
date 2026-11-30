<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <main
        class="studio-theme grid min-h-dvh place-items-center bg-background px-5 py-8 text-foreground sm:px-6 sm:py-12"
    >
        <div class="w-full max-w-[27rem]">
            <Link
                :href="home()"
                aria-label="Resume Studio home"
                class="mx-auto mb-5 flex min-h-11 w-fit items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
            >
                <AppLogo compact-on-mobile />
            </Link>
            <section
                class="rounded-lg border bg-card p-5 text-card-foreground sm:p-7"
            >
                <header class="mb-6 space-y-2">
                    <h1 class="studio-title font-semibold tracking-tight">
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </header>
                <slot />
            </section>
        </div>
    </main>
</template>
