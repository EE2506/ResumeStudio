<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, FileDown, LayoutTemplate, LockKeyhole } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import TemplateCarousel from '@/components/TemplateCarousel.vue';
import { dashboard, home, login } from '@/routes';

const props = defineProps<{
    canRegister: boolean;
    templates: Record<string, string>;
}>();
const page = usePage();
const accountAction = computed(() => {
    if (page.props.auth.user) {
        return { href: dashboard().url, label: 'Open workspace' };
    }

    return props.canRegister
        ? { href: '/register', label: 'Create a free account' }
        : { href: login().url, label: 'Sign in' };
});

const features = [
    {
        icon: LayoutTemplate,
        title: 'Choose a layout that fits',
        description:
            'Start with an ATS-friendly résumé, a creative layout, or a professional or academic CV.',
    },
    {
        icon: FileDown,
        title: 'Check every page before export',
        description:
            'Preview page breaks and download a PDF in A4 or US Letter.',
    },
    {
        icon: LockKeyhole,
        title: 'Share when you’re ready',
        description:
            'Drafts start private. Publish a snapshot when you want a link you can send or revoke.',
    },
];
</script>

<template>
    <Head title="Résumé and CV builder">
        <meta
            head-key="description"
            name="description"
            content="Build a résumé or CV in Resume Studio. Choose a layout, preview your pages, and export a PDF."
        />
    </Head>

    <div class="bg-background text-foreground">
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:absolute focus:z-20 focus:m-2 focus:bg-background focus:p-3"
            >Skip to content</a
        >
        <div class="mx-auto max-w-7xl px-4 sm:px-8">
            <header
                class="flex flex-wrap items-center justify-between gap-3 border-b border-border py-3 sm:py-4"
            >
                <Link
                    :href="home()"
                    aria-label="Resume Studio"
                    aria-current="page"
                >
                    <AppLogo />
                </Link>
                <nav
                    aria-label="Main navigation"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:gap-x-6"
                >
                    <a
                        href="#templates"
                        class="inline-flex min-h-11 items-center hover:underline"
                        >Templates</a
                    >
                    <Link
                        v-if="canRegister && !$page.props.auth.user"
                        :href="login()"
                        class="inline-flex min-h-11 items-center hover:underline"
                        >Sign in</Link
                    >
                    <Link
                        :href="accountAction.href"
                        class="inline-flex min-h-11 items-center rounded-md bg-teal-800 px-4 font-medium text-white hover:bg-teal-900 dark:bg-teal-300 dark:text-teal-950 dark:hover:bg-teal-200"
                        >{{ accountAction.label }}</Link
                    >
                </nav>
            </header>

            <main id="main" tabindex="-1">
                <section
                    class="grid items-center gap-8 py-10 sm:py-16 min-[56rem]:grid-cols-[1fr_1.07fr] lg:gap-12 lg:py-20"
                    aria-labelledby="hero-title"
                >
                    <div>
                        <h1
                            id="hero-title"
                            class="max-w-xl text-[clamp(2.25rem,1.4rem+4vw,5rem)] leading-[1.02] font-semibold tracking-tight text-balance"
                        >
                            Make your experience
                            <em
                                class="block font-serif font-normal text-teal-800 dark:text-teal-300"
                                >easy to scan.</em
                            >
                        </h1>
                        <p
                            class="mt-5 max-w-md text-base leading-relaxed text-muted-foreground sm:text-lg"
                        >
                            Build a résumé or CV that fits your next
                            application. Choose a layout, refine your draft, and
                            export a PDF when you’re ready.
                        </p>
                        <div
                            class="mt-7 flex flex-wrap items-center gap-x-5 gap-y-2"
                        >
                            <Link
                                :href="accountAction.href"
                                class="inline-flex min-h-11 items-center gap-2 rounded-md bg-teal-800 px-4 text-sm font-medium text-white hover:bg-teal-900 dark:bg-teal-300 dark:text-teal-950 dark:hover:bg-teal-200"
                            >
                                {{ accountAction.label }}
                                <ArrowRight class="size-4" aria-hidden="true" />
                            </Link>
                            <a
                                href="#templates"
                                class="inline-flex min-h-11 items-center text-sm font-medium underline underline-offset-4"
                                >See example layouts</a
                            >
                        </div>
                    </div>

                    <TemplateCarousel :templates="templates" />
                </section>

                <section
                    aria-labelledby="more-designs"
                    class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-t border-border py-5"
                >
                    <h2 id="more-designs" class="font-semibold">
                        More designs coming soon
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        We’re working on more résumé and CV layouts.
                    </p>
                </section>

                <section
                    aria-label="Workspace features"
                    class="grid gap-6 border-y border-border py-8 sm:grid-cols-3 sm:gap-8"
                >
                    <div v-for="feature in features" :key="feature.title">
                        <component
                            :is="feature.icon"
                            class="mb-2 size-5 text-teal-800 dark:text-teal-300"
                            aria-hidden="true"
                        />
                        <h2 class="text-base font-semibold">
                            {{ feature.title }}
                        </h2>
                        <p
                            class="mt-1 max-w-xs text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ feature.description }}
                        </p>
                    </div>
                </section>

                <section
                    aria-labelledby="plans-title"
                    class="border-b border-border py-8"
                >
                    <h2
                        id="plans-title"
                        class="font-serif text-3xl tracking-tight"
                    >
                        Workspace plans
                    </h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-md border border-border p-4">
                            <h3 class="text-sm font-semibold">Normal</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Free workspace with up to five saved résumés and
                                CVs combined.
                            </p>
                        </div>
                        <div class="rounded-md border border-border p-4">
                            <h3 class="text-sm font-semibold">Plus</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Additional document capacity when Plus is
                                granted to your account.
                            </p>
                        </div>
                    </div>
                </section>
            </main>

            <footer
                class="grid items-center gap-4 py-7 text-sm text-muted-foreground md:grid-cols-3"
            >
                <p>
                    Built by
                    <span class="font-medium text-foreground"
                        >Jeremiah David Punzalan</span
                    >
                </p>
                <figure class="md:text-center">
                    <blockquote
                        class="font-serif text-base text-foreground italic"
                    >
                        “Whatever you do, work heartily, as for the Lord…”
                    </blockquote>
                    <figcaption class="mt-1 text-xs">
                        Colossians 3:23 (ESV)
                    </figcaption>
                </figure>
                <nav
                    aria-label="Creator links"
                    class="flex flex-wrap gap-x-4 md:justify-end"
                >
                    <a
                        href="https://github.com/EE2506"
                        class="inline-flex min-h-11 items-center font-medium text-foreground underline-offset-4 hover:underline focus-visible:underline"
                        >GitHub</a
                    >
                    <a
                        href="https://ee2506.github.io/djportfolio/"
                        class="inline-flex min-h-11 items-center font-medium text-foreground underline-offset-4 hover:underline focus-visible:underline"
                        >Portfolio</a
                    >
                </nav>
            </footer>
        </div>
    </div>
</template>
