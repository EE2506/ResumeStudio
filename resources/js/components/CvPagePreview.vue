<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { AnnotationMode, getDocument, GlobalWorkerOptions } from 'pdfjs-dist';
import type {
    PDFDocumentLoadingTask,
    PDFDocumentProxy,
    RenderTask,
} from 'pdfjs-dist';
import rendererUrl from 'pdfjs-dist/build/pdf.renderer.min.mjs?url';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import {
    nextTick,
    onBeforeUnmount,
    ref,
    shallowRef,
    useTemplateRef,
    watch,
} from 'vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { pdf } from '@/routes/documents';

const props = defineProps<{ documentId: string; revision: number }>();
const paper = defineModel<'a4' | 'letter'>('paper', { required: true });

GlobalWorkerOptions.workerSrc = workerUrl;
GlobalWorkerOptions.rendererSrc = rendererUrl;

const canvas = useTemplateRef<HTMLCanvasElement>('page-canvas');
const frame = useTemplateRef<HTMLElement>('preview-frame');
const { width } = useElementSize(frame);
const document = shallowRef<PDFDocumentProxy | null>(null);
const page = ref(1);
const zoom = ref('fit');
const loadedRevision = ref(props.revision);
const loading = ref(true);
const paintedPage = ref(0);
const message = ref('');
let fetchController: AbortController | null = null;
let loadTask: PDFDocumentLoadingTask | null = null;
let renderTask: RenderTask | null = null;
let loadGeneration = 0;
let renderGeneration = 0;

function release() {
    fetchController?.abort();
    renderTask?.cancel();
    if (loadTask) void loadTask.destroy().catch(() => {});
    loadTask = null;
    renderTask = null;
}

async function load() {
    const generation = ++loadGeneration;
    renderGeneration++;
    release();
    const controller = new AbortController();
    fetchController = controller;
    loading.value = true;
    paintedPage.value = 0;
    message.value = '';
    document.value = null;
    page.value = 1;
    loadedRevision.value = props.revision;

    try {
        // Preview and download both use the owner-scoped saved PDF endpoint.
        const response = await fetch(
            pdf.url({ document: props.documentId, paper: paper.value }),
            {
                signal: controller.signal,
                cache: 'no-store',
                headers: { Accept: 'application/pdf' },
            },
        );
        if (
            !response.ok ||
            !response.headers.get('Content-Type')?.startsWith('application/pdf')
        ) {
            throw new Error('PDF unavailable');
        }
        const bytes = await response.arrayBuffer();
        if (generation !== loadGeneration) return;
        loadTask = getDocument({
            data: bytes,
            useWasm: false,
            useWorkerFetch: false,
            enableXfa: false,
        });
        const loaded = await loadTask.promise;
        if (generation === loadGeneration) document.value = loaded;
    } catch {
        if (generation === loadGeneration)
            message.value =
                'Could not open the saved PDF. Try again or download it.';
    } finally {
        if (generation === loadGeneration) loading.value = false;
    }
}

async function paint() {
    const generation = ++renderGeneration;
    const previous = renderTask;
    previous?.cancel();
    paintedPage.value = 0;
    if (!document.value || !width.value) return;
    const number = page.value;
    try {
        if (previous) await previous.promise.catch(() => {});
        const pdfPage = await document.value?.getPage(number);
        await nextTick();
        const target = canvas.value;
        if (!pdfPage || !target || generation !== renderGeneration) return;

        const native = pdfPage.getViewport({ scale: 1 });
        const scale =
            zoom.value === 'fit'
                ? Math.min(width.value / native.width, 720 / native.height)
                : Number(zoom.value);
        const viewport = pdfPage.getViewport({ scale });
        const density = Math.min(window.devicePixelRatio || 1, 2);
        target.width = Math.floor(viewport.width * density);
        target.height = Math.floor(viewport.height * density);
        target.style.width = `${Math.floor(viewport.width)}px`;
        target.style.height = `${Math.floor(viewport.height)}px`;

        renderTask = pdfPage.render({
            canvas: target,
            viewport,
            transform: [density, 0, 0, density, 0, 0],
            annotationMode: AnnotationMode.DISABLE,
        });
        await renderTask.promise;
        if (generation === renderGeneration) {
            paintedPage.value = number;
            message.value = '';
        }
    } catch {
        if (generation === renderGeneration)
            message.value =
                'Could not display this page. Try again or download the PDF.';
    }
}

watch(paper, load, { immediate: true });
watch([document, page, zoom, width], paint, { flush: 'post' });
onBeforeUnmount(() => {
    loadGeneration++;
    renderGeneration++;
    release();
});
</script>

<template>
    <div class="space-y-4 px-3 py-5 sm:px-6">
        <div class="flex flex-wrap items-end gap-3">
            <div class="grid gap-1">
                <Label for="preview-paper">Paper size</Label>
                <select
                    id="preview-paper"
                    v-model="paper"
                    class="h-10 rounded-md border bg-card px-2 text-sm"
                >
                    <option value="a4">A4</option>
                    <option value="letter">US Letter</option>
                </select>
            </div>
            <div class="grid gap-1">
                <Label for="preview-zoom">Zoom</Label>
                <select
                    id="preview-zoom"
                    v-model="zoom"
                    class="h-10 rounded-md border bg-card px-2 text-sm"
                >
                    <option value="fit">Fit page</option>
                    <option value="1">100%</option>
                    <option value="1.5">150%</option>
                </select>
            </div>
            <Button
                type="button"
                variant="outline"
                :disabled="loading"
                @click="load"
                >Refresh pages</Button
            >
            <a
                :href="pdf.url({ document: documentId, paper })"
                class="self-center text-sm font-medium text-accent-foreground underline"
                >Download PDF</a
            >
        </div>
        <p
            v-if="loadedRevision !== revision"
            class="text-sm text-muted-foreground"
        >
            A newer draft was saved. Refresh to see its pages.
        </p>
        <p v-if="loading" role="status" class="text-sm text-muted-foreground">
            Preparing saved PDF…
        </p>
        <p v-if="message" role="alert" class="text-sm text-destructive">
            {{ message }}
        </p>
        <nav
            v-if="document"
            aria-label="PDF pages"
            class="flex flex-wrap items-center gap-2"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="page <= 1"
                @click="page--"
                >Previous page</Button
            >
            <Label for="preview-page" class="sr-only">Page number</Label>
            <select
                id="preview-page"
                v-model="page"
                class="h-10 rounded-md border bg-card px-2 text-sm"
            >
                <option
                    v-for="number in document.numPages"
                    :key="number"
                    :value="number"
                >
                    {{ number }}
                </option>
            </select>
            <p role="status" class="min-w-20 text-sm">
                Page {{ page }} of {{ document.numPages }}
            </p>
            <Button
                type="button"
                variant="outline"
                :disabled="page >= document.numPages"
                @click="page++"
                >Next page</Button
            >
        </nav>
        <figure ref="preview-frame" class="min-w-0 overflow-auto">
            <canvas
                v-if="document"
                ref="page-canvas"
                role="img"
                :aria-label="`Saved PDF page ${paintedPage || page}`"
                :class="{ invisible: paintedPage !== page }"
                class="mx-auto block bg-white shadow-sm"
            />
            <figcaption
                v-if="document && paintedPage === page"
                class="mt-2 text-center text-xs text-muted-foreground"
            >
                End of page {{ page }}
            </figcaption>
        </figure>
    </div>
</template>
