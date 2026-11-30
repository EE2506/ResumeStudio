<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { dashboard, login } from '@/routes';

defineProps<{ canRegister: boolean }>();
</script>

<template>
    <Head title="Resume Studio" />
    <main class="grid min-h-svh place-items-center bg-background px-6 py-16">
        <section
            class="w-full max-w-xl border-t-2 border-teal-700 pt-8 dark:border-teal-400"
        >
            <h1
                class="font-serif text-5xl tracking-tight text-teal-900 sm:text-6xl dark:text-teal-200"
            >
                Resume Studio
            </h1>
            <p class="mt-4 max-w-md leading-relaxed text-muted-foreground">
                Open your résumé and CV workspace.
            </p>
            <nav
                aria-label="Account"
                class="mt-8 flex flex-wrap items-center gap-4"
            >
                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    class="rounded-md bg-teal-800 px-5 py-2.5 text-sm font-medium text-white hover:bg-teal-900"
                    >Open dashboard</Link
                >
                <template v-else>
                    <Link
                        v-if="canRegister"
                        href="/register"
                        class="rounded-md bg-teal-800 px-5 py-2.5 text-sm font-medium text-white hover:bg-teal-900"
                        >Create an account</Link
                    >
                    <Link
                        :href="login()"
                        class="rounded-md border px-5 py-2.5 text-sm font-medium hover:bg-muted"
                        >Log in</Link
                    >
                </template>
            </nav>
        </section>
    </main>
</template>
