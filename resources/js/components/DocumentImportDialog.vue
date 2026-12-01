<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { FileUp } from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref, useId, useTemplateRef } from 'vue';
import WebsiteLinksField from '@/components/WebsiteLinksField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    blankImport,
    contactFields,
    importLimits,
    readImportFile,
    suggestImport,
} from '@/lib/documentImport';
import { emptyImportedRole } from '@/lib/workExperienceImport';
import { importContent } from '@/routes/documents';
import { cvVariantLabels } from '@/types/cv';
import type { CvVariant } from '@/types/cv';

const props = defineProps<{
    websiteLimit: number;
    websiteLength: number;
    websiteLabelLength: number;
    companyAddressLength: number;
}>();
const id = useId();
const dialog = useTemplateRef<HTMLDialogElement>('import-dialog');
const reviewHeading = useTemplateRef<HTMLHeadingElement>('review-heading');
const errorSummary = useTemplateRef<HTMLDivElement>('error-summary');
const source = ref('');
const reading = ref(false);
const dragging = ref(false);
const message = ref('');
const notes = ref<string[]>([]);
let activeRead: AbortController | undefined;

const form = useForm({
    ...blankImport(),
    type: 'resume' as 'resume' | 'cv',
    cv_variant: null as CvVariant | null,
});

function reset() {
    activeRead?.abort();
    activeRead = undefined;
    source.value = '';
    reading.value = false;
    dragging.value = false;
    message.value = '';
    notes.value = [];
    form.resetAndClearErrors();
}

function open(files?: FileList | null) {
    reset();
    dialog.value?.showModal();
    if (files?.length === 1) void read(files[0]);
    else if (files?.length) message.value = 'Import one document at a time.';
}

async function read(file: File) {
    activeRead?.abort();
    const controller = new AbortController();
    activeRead = controller;
    reading.value = true;
    message.value = '';
    try {
        const { text, markdown, emptyPages } = await readImportFile(
            file,
            controller.signal,
        );
        if (controller.signal.aborted) return;

        const { draft, limited, restrictedSections } = suggestImport(
            file.name,
            text,
            markdown,
            props.websiteLimit,
            props.websiteLength,
            props.websiteLabelLength,
            props.companyAddressLength,
        );
        Object.assign(form, draft);
        notes.value = [];
        if (draft.experience.some((role) => !role.company)) {
            notes.value.push(
                'Some roles had no clear company. Add a company or remove the role before saving.',
            );
        }
        if (restrictedSections)
            notes.value.push(
                'Education and references are shown only in Extracted text and are skipped by the importer.',
            );
        if (limited)
            notes.value.push(
                'Some text exceeded draft field limits. It is still available under Extracted text.',
            );
        if (emptyPages)
            notes.value.push(
                'Some pages had no selectable text and could not be included.',
            );
        source.value = text;
        await nextTick();
        reviewHeading.value?.focus();
    } catch (error) {
        if (!controller.signal.aborted) {
            message.value =
                error instanceof Error
                    ? error.message
                    : 'Could not read the document.';
        }
    } finally {
        if (activeRead === controller) reading.value = false;
    }
}

function choose(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) void read(file);
    input.value = '';
}

function drop(event: DragEvent) {
    dragging.value = false;
    const files = event.dataTransfer?.files;
    if (!files?.length || reading.value) return;
    if (files.length !== 1) {
        message.value = 'Import one document at a time.';
        return;
    }
    void read(files[0]);
}

function submit() {
    if (form.processing || !source.value) return;
    form.transform((data) => ({
        ...data,
        cv_variant:
            data.type === 'cv' ? (data.cv_variant ?? 'professional') : null,
    })).post(importContent.url(), {
        preserveState: 'errors',
        onError: async () => {
            await nextTick();
            errorSummary.value?.focus();
        },
        onSuccess: () => dialog.value?.close(),
    });
}

async function addWorkRole(sectionIndex?: number) {
    if (form.experience.length >= importLimits.experience) return;
    const role = emptyImportedRole();
    if (sectionIndex !== undefined) {
        const [section] = form.custom_sections.splice(sectionIndex, 1);
        role.achievements = section.body;
    }
    form.experience.push(role);
    await nextTick();
    document.getElementById(`${id}-role-${role.id}`)?.focus();
}

function updateWebsites(links: string[], labels: string[]) {
    form.basics.websites = links;
    form.basics.website_labels = labels;
    form.clearErrors(
        'basics.websites',
        'basics.website_labels',
        ...Object.keys(form.errors).filter(
            (key): key is `basics.${'websites' | 'website_labels'}.${number}` =>
                key.startsWith('basics.websites.') ||
                key.startsWith('basics.website_labels.'),
        ),
    );
}

onBeforeUnmount(() => activeRead?.abort());
defineExpose({ open });
</script>

<template>
    <dialog
        ref="import-dialog"
        :aria-labelledby="`${id}-title`"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40 sm:p-6"
        @close="reset"
        @cancel="form.processing && $event.preventDefault()"
    >
        <h2 :id="`${id}-title`" class="text-lg font-semibold">
            Import document
        </h2>
        <p class="mt-1 text-sm text-muted-foreground">
            The original file stays in your browser. Review the suggested fields
            before creating a private draft.
        </p>

        <template v-if="!source">
            <div
                class="mt-4 space-y-3 rounded-md border border-dashed p-5"
                :class="dragging ? 'border-primary bg-accent' : 'border-input'"
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="drop"
            >
                <FileUp class="size-5" aria-hidden="true" />
                <label :for="`${id}-file`" class="block text-sm font-medium"
                    >Drop a file here or choose a file</label
                >
                <input
                    :id="`${id}-file`"
                    aria-describedby="document-import-formats"
                    class="block min-h-11 w-full text-sm file:mr-3 file:rounded-md file:border file:bg-muted file:px-3 file:py-2"
                    type="file"
                    accept=".pdf,.md,application/pdf,text/markdown"
                    :disabled="reading"
                    autofocus
                    @change="choose"
                />
                <p
                    id="document-import-formats"
                    class="text-sm text-muted-foreground"
                >
                    Text-based PDF up to 10 MB and 30 pages, or Markdown up to
                    256 KB.
                </p>
            </div>
            <p v-if="reading" class="mt-3 text-sm" role="status">
                Reading your document…
            </p>
            <p
                v-if="message"
                class="mt-3 text-sm text-destructive"
                role="alert"
            >
                {{ message }}
            </p>
            <div class="mt-4 flex justify-end">
                <Button type="button" variant="outline" @click="dialog?.close()"
                    >Cancel</Button
                >
            </div>
        </template>

        <form
            v-else
            class="mt-5 space-y-4"
            :aria-labelledby="`${id}-review`"
            @submit.prevent="submit"
        >
            <h3
                :id="`${id}-review`"
                ref="review-heading"
                tabindex="-1"
                class="font-semibold"
            >
                Review imported details
            </h3>
            <ul
                v-if="notes.length"
                class="list-disc space-y-1 rounded-md border p-3 pl-8 text-sm"
            >
                <li v-for="note in notes" :key="note">{{ note }}</li>
            </ul>
            <div
                v-if="Object.keys(form.errors).length"
                ref="error-summary"
                role="alert"
                tabindex="-1"
                class="rounded-md border p-3 text-sm text-destructive"
            >
                <p class="font-semibold">
                    Review these details before importing
                </p>
                <ul class="list-disc pl-5">
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
            </div>

            <fieldset
                class="grid gap-3 sm:grid-cols-2"
                :disabled="form.processing"
            >
                <legend class="sr-only">Draft details</legend>
                <label class="grid gap-1 text-sm sm:col-span-2">
                    Draft title
                    <Input
                        v-model="form.title"
                        name="title"
                        required
                        :maxlength="importLimits.title"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    Document type
                    <select
                        v-model="form.type"
                        name="type"
                        class="min-h-11 rounded-md border border-input bg-card px-3"
                    >
                        <option value="resume">Résumé</option>
                        <option value="cv">CV</option>
                    </select>
                </label>
                <label v-if="form.type === 'cv'" class="grid gap-1 text-sm">
                    CV type
                    <select
                        v-model="form.cv_variant"
                        name="cv_variant"
                        class="min-h-11 rounded-md border border-input bg-card px-3"
                    >
                        <option :value="null">
                            {{ cvVariantLabels.professional }}
                        </option>
                        <option value="academic">
                            {{ cvVariantLabels.academic }}
                        </option>
                    </select>
                </label>
            </fieldset>

            <fieldset
                class="grid gap-3 sm:grid-cols-2"
                :disabled="form.processing"
            >
                <legend class="mb-2 font-semibold">Personal information</legend>
                <label
                    v-for="field in contactFields"
                    :key="field.key"
                    class="grid gap-1 text-sm"
                >
                    {{ field.label }}
                    <Input
                        v-model="form.basics[field.key]"
                        :name="field.key"
                        :type="field.type"
                        :maxlength="field.max"
                    />
                </label>
                <WebsiteLinksField
                    :links="form.basics.websites"
                    :labels="form.basics.website_labels"
                    :limit="websiteLimit"
                    :maxlength="websiteLength"
                    :label-length="websiteLabelLength"
                    :error="form.errors['basics.websites']"
                    :label-error="form.errors['basics.website_labels']"
                    :label-errors="
                        form.basics.websites.map(
                            (_, index) =>
                                form.errors[`basics.website_labels.${index}`],
                        )
                    "
                    :link-errors="
                        form.basics.websites.map(
                            (_, index) =>
                                form.errors[`basics.websites.${index}`],
                        )
                    "
                    @change="updateWebsites"
                />
            </fieldset>

            <label class="grid gap-1 text-sm">
                Professional summary
                <textarea
                    v-model="form.summary"
                    name="summary"
                    :disabled="form.processing"
                    :maxlength="importLimits.summary"
                    rows="3"
                    class="rounded-md border border-input bg-card p-2"
                />
            </label>
            <label class="grid gap-1 text-sm">
                Skills (one per line)
                <textarea
                    v-model="form.skills"
                    name="skills"
                    :disabled="form.processing"
                    rows="3"
                    class="rounded-md border border-input bg-card p-2"
                />
            </label>

            <fieldset class="space-y-3" :disabled="form.processing">
                <legend class="mb-2 font-semibold">Work experience</legend>
                <div
                    v-for="(role, index) in form.experience"
                    :key="role.id"
                    class="grid gap-2 rounded-md border p-3 sm:grid-cols-2"
                >
                    <label class="grid gap-1 text-sm">
                        Job title
                        <Input
                            :id="`${id}-role-${role.id}`"
                            v-model="role.title"
                            name="job_title"
                            required
                            maxlength="120"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Company
                        <Input
                            v-model="role.company"
                            name="company"
                            required
                            maxlength="120"
                        />
                    </label>
                    <label class="grid gap-1 text-sm sm:col-span-2">
                        Company address (optional)
                        <Input
                            v-model="role.company_address"
                            name="company_address"
                            :maxlength="companyAddressLength"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Start month
                        <input
                            v-model="role.start_date"
                            type="month"
                            name="start_date"
                            class="min-h-11 min-w-0 rounded-md border border-input bg-card px-3"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        End month
                        <input
                            v-model="role.end_date"
                            type="month"
                            name="end_date"
                            :disabled="role.current"
                            class="min-h-11 min-w-0 rounded-md border border-input bg-card px-3"
                        />
                    </label>
                    <label
                        class="flex min-h-11 items-center gap-2 text-sm sm:col-span-2"
                    >
                        <input
                            v-model="role.current"
                            type="checkbox"
                            name="current"
                            class="size-4 accent-teal-700"
                        />
                        Current role
                    </label>
                    <label class="grid gap-1 text-sm sm:col-span-2">
                        Achievements
                        <textarea
                            v-model="role.achievements"
                            name="achievements"
                            :maxlength="importLimits.body"
                            rows="3"
                            class="rounded-md border border-input bg-card p-2"
                        />
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        class="justify-self-start"
                        @click="form.experience.splice(index, 1)"
                        >Remove role</Button
                    >
                </div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="
                        form.experience.length >= importLimits.experience
                    "
                    @click="addWorkRole()"
                    >Add work role</Button
                >
            </fieldset>

            <fieldset
                v-if="form.custom_sections.length"
                class="space-y-3"
                :disabled="form.processing"
            >
                <legend class="mb-2 font-semibold">Additional sections</legend>
                <div
                    v-for="(section, index) in form.custom_sections"
                    :key="section.id"
                    class="grid gap-2 rounded-md border p-3"
                >
                    <label class="grid gap-1 text-sm">
                        Section title
                        <Input
                            v-model="section.title"
                            name="section_title"
                            required
                            :maxlength="importLimits.sectionTitle"
                        />
                    </label>
                    <label class="grid gap-1 text-sm">
                        Section text
                        <textarea
                            v-model="section.body"
                            name="section_text"
                            :maxlength="importLimits.body"
                            rows="3"
                            class="rounded-md border border-input bg-card p-2"
                        />
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="section.title === 'Experience notes'"
                            type="button"
                            variant="outline"
                            :disabled="
                                form.experience.length >=
                                importLimits.experience
                            "
                            @click="addWorkRole(index)"
                            >Move to work experience</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            class="justify-self-start"
                            @click="form.custom_sections.splice(index, 1)"
                            >Remove section</Button
                        >
                    </div>
                </div>
            </fieldset>

            <details class="rounded-md border p-3 text-sm">
                <summary class="cursor-pointer font-medium">
                    Extracted text
                </summary>
                <textarea
                    aria-label="Extracted source text"
                    readonly
                    :value="source"
                    rows="7"
                    class="mt-2 w-full rounded-md border border-input bg-card p-2"
                />
            </details>
            <div class="flex flex-wrap justify-end gap-2 border-t pt-3">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="dialog?.close()"
                    >Cancel</Button
                >
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Creating…' : 'Create private draft'
                }}</Button>
            </div>
        </form>
    </dialog>
</template>
