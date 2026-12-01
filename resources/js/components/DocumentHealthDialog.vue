<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    ref,
    shallowRef,
    useTemplateRef,
} from 'vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { health } from '@/routes/documents';

type Paper = 'a4' | 'letter';
type HealthReport = {
    revision: number;
    pages: number;
    issues: { code: string; title: string; advice: string }[];
    text: string[];
};

const props = defineProps<{
    documentId: string;
    revision: number;
    dirty: boolean;
}>();
const paper = defineModel<Paper>('paper', { required: true });
const dialog = useTemplateRef<HTMLDialogElement>('health-dialog');
const report = shallowRef<HealthReport | null>(null);
const checkedPaper = ref<Paper>(paper.value);
const running = ref(false);
const error = ref('');
const labels: Record<Paper, string> = { a4: 'A4', letter: 'US Letter' };
let request: AbortController | null = null;

const status = computed(() => {
    if (!report.value) return '';
    const { pages, issues } = report.value;
    return `${labels[checkedPaper.value]} · ${pages} ${pages === 1 ? 'page' : 'pages'} · ${issues.length} ${issues.length === 1 ? 'suggestion' : 'suggestions'}`;
});

async function run() {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    const selected = paper.value;
    running.value = true;
    error.value = '';
    report.value = null;

    try {
        const response = await fetch(
            health.url({ document: props.documentId, paper: selected }),
            {
                signal: controller.signal,
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            },
        );
        if (controller.signal.aborted) return;
        if (response.status === 429) {
            error.value =
                'Several checks ran recently. Wait a minute and try again.';
            return;
        }
        if (
            !response.ok ||
            !response.headers.get('Content-Type')?.includes('application/json')
        ) {
            throw new Error('Health report unavailable');
        }
        const result = (await response.json()) as HealthReport;
        if (!controller.signal.aborted) {
            checkedPaper.value = selected;
            report.value = result;
        }
    } catch {
        if (!controller.signal.aborted) {
            error.value = 'The check could not finish. Try again.';
        }
    } finally {
        if (request === controller) {
            running.value = false;
            request = null;
        }
    }
}

function open() {
    dialog.value?.showModal();
    void run();
}

function close() {
    request?.abort();
}

onBeforeUnmount(close);
defineExpose({ open });
</script>

<template>
    <dialog
        ref="health-dialog"
        aria-labelledby="health-review-title"
        aria-describedby="health-review-description"
        class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
        @close="close"
    >
        <div class="space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h2 id="health-review-title" class="text-lg font-semibold">
                    Internal document check
                </h2>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    autofocus
                    @click="dialog?.close()"
                    >Close</Button
                >
            </div>
            <p
                id="health-review-description"
                class="text-sm text-muted-foreground"
            >
                Review content and layout in your saved version.
            </p>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="run">
                <div class="grid gap-1">
                    <Label for="health-paper">Paper size</Label>
                    <select
                        id="health-paper"
                        v-model="paper"
                        :disabled="running"
                        class="h-10 rounded-md border bg-card px-2 text-sm"
                    >
                        <option value="a4">A4</option>
                        <option value="letter">US Letter</option>
                    </select>
                </div>
                <Button type="submit" :disabled="running">Run check</Button>
            </form>
            <p v-if="dirty" class="text-sm text-muted-foreground">
                Save your latest edits to include them in the check.
            </p>
            <p
                v-else-if="
                    report &&
                    (report.revision !== revision || checkedPaper !== paper)
                "
                class="text-sm text-muted-foreground"
            >
                Run the check again for the current draft and paper size.
            </p>
            <p v-if="running" class="text-sm text-muted-foreground">
                Checking saved document…
            </p>
            <p role="status" class="text-sm font-medium">{{ status }}</p>
            <p v-if="error" role="alert" class="text-sm text-destructive">
                {{ error }}
            </p>
            <template v-if="report">
                <p v-if="!report.issues.length" class="text-sm">
                    No issues found in this check.
                </p>
                <ul v-else class="divide-y rounded-md border px-3">
                    <li
                        v-for="issue in report.issues"
                        :key="issue.code"
                        class="space-y-1 py-3"
                    >
                        <h3 class="text-sm font-semibold">{{ issue.title }}</h3>
                        <p class="text-sm text-muted-foreground">
                            {{ issue.advice }}
                        </p>
                    </li>
                </ul>
                <details class="rounded-md border p-3">
                    <summary class="cursor-pointer text-sm font-semibold">
                        Rendered text order
                    </summary>
                    <section
                        v-for="(text, index) in report.text"
                        :key="index"
                        class="mt-3 space-y-1"
                    >
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Page {{ index + 1 }}
                        </h3>
                        <pre
                            class="font-sans text-sm wrap-anywhere whitespace-pre-wrap"
                            >{{ text }}</pre>
                    </section>
                </details>
            </template>
        </div>
    </dialog>
</template>
