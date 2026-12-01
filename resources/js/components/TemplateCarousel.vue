<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{ templates: Record<string, string> }>();

const descriptions: Record<string, string> = {
    'ats-section-lines':
        'A single column with clear headings for work history and skills.',
    'modern-two-column':
        'A main column for experience with a separate skills sidebar.',
    'editorial-serif':
        'Serif headings and a compact sidebar give experience room to stand out.',
    'portfolio-grid':
        'A grid of panels gives projects and other highlights their own space.',
    'professional-cv':
        'An extended layout for professional experience, projects, and credentials.',
    'academic-cv': 'Organized around research, publications, and teaching.',
};

const slides = computed(() => Object.entries(props.templates));
const track = ref<HTMLDivElement>();
const current = ref(0);
const announcement = ref('');
let settleTimer: ReturnType<typeof setTimeout> | undefined;

function goTo(index: number) {
    const scroller = track.value;
    if (!scroller) {
        return;
    }

    const slide = scroller.children.item(
        (index + slides.value.length) % slides.value.length,
    );
    if (slide instanceof HTMLElement) {
        scroller.scrollLeft = slide.offsetLeft;
    }
}

function move(direction: number) {
    const scroller = track.value;
    if (scroller) {
        goTo(
            Math.round(scroller.scrollLeft / scroller.clientWidth) + direction,
        );
    }
}

function syncSlide(event: Event) {
    const scroller = event.currentTarget as HTMLDivElement;
    const index = Math.max(
        0,
        Math.min(
            slides.value.length - 1,
            Math.round(scroller.scrollLeft / scroller.clientWidth),
        ),
    );
    current.value = index;
    clearTimeout(settleTimer);
    settleTimer = setTimeout(() => {
        announcement.value = `${slides.value[index][1]}, ${index + 1} of ${slides.value.length}`;
    }, 160);
}

onBeforeUnmount(() => clearTimeout(settleTimer));
</script>

<template>
    <section
        id="templates"
        aria-labelledby="template-carousel-title"
        aria-roledescription="carousel"
        class="min-w-0 scroll-mt-4 rounded-xl border border-border bg-[#e7eeeb] px-3 py-3 sm:px-5 sm:py-4 dark:bg-[#1b302c]"
    >
        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 id="template-carousel-title" class="text-base font-semibold">
                Explore templates
            </h2>
            <div class="flex gap-2">
                <button
                    type="button"
                    aria-label="Previous template"
                    aria-controls="template-slides"
                    class="grid size-11 place-items-center rounded-md border border-foreground/30 bg-background hover:bg-muted"
                    @click="move(-1)"
                >
                    <ChevronLeft class="size-5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    aria-label="Next template"
                    aria-controls="template-slides"
                    class="grid size-11 place-items-center rounded-md border border-foreground/30 bg-background hover:bg-muted"
                    @click="move(1)"
                >
                    <ChevronRight class="size-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div
            id="template-slides"
            ref="track"
            role="group"
            aria-label="Template previews"
            tabindex="0"
            class="relative flex snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto overscroll-x-contain rounded-md"
            @scroll.passive="syncSlide"
            @keydown.left.self.prevent="move(-1)"
            @keydown.right.self.prevent="move(1)"
            @keydown.home.self.prevent="goTo(0)"
            @keydown.end.self.prevent="goTo(slides.length - 1)"
        >
            <div
                v-for="([slug, name], index) in slides"
                :key="slug"
                role="group"
                aria-roledescription="slide"
                :aria-label="`${index + 1} of ${slides.length}`"
                class="flex w-full shrink-0 snap-start flex-col items-center px-2 py-1 text-center sm:px-4"
            >
                <img
                    :src="`/template-previews/${slug}.webp`"
                    width="477"
                    height="576"
                    :loading="index ? 'lazy' : 'eager'"
                    decoding="async"
                    draggable="false"
                    alt=""
                    class="w-full max-w-[23.75rem] rounded-sm border border-[#ccd7d0] bg-white shadow-sm"
                />
                <h3 class="mt-3 text-base font-semibold">{{ name }}</h3>
                <p
                    class="mt-1 max-w-xs text-sm leading-snug text-muted-foreground"
                >
                    {{ descriptions[slug] }}
                </p>
            </div>
        </div>

        <div
            class="mt-1 flex flex-wrap justify-center"
            role="group"
            aria-label="Choose a template"
        >
            <button
                v-for="([slug, name], index) in slides"
                :key="slug"
                type="button"
                :aria-label="`Show ${name}`"
                :aria-current="current === index ? 'true' : undefined"
                aria-controls="template-slides"
                class="grid h-8 w-8 place-items-center rounded focus-visible:outline-2"
                @click="goTo(index)"
            >
                <span
                    aria-hidden="true"
                    class="block h-2 rounded-full"
                    :class="
                        current === index
                            ? 'w-4 bg-teal-800 dark:bg-teal-300'
                            : 'w-2 border border-foreground/75'
                    "
                />
            </button>
        </div>
        <p role="status" class="sr-only">{{ announcement }}</p>
    </section>
</template>
