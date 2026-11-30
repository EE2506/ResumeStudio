<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, useId, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { convert, store } from '@/routes/documents';
import { cvVariantLabels } from '@/types/cv';
import type { CvVariant } from '@/types/cv';

type Kind = 'resume' | 'cv';

const props = defineProps<{
    source?: { id: string; title: string; revision: number };
}>();

const dialog = useTemplateRef<HTMLDialogElement>('draft-dialog');
const id = useId();
const form = useForm<{
    type: Kind;
    title: string;
    cv_variant: CvVariant | null;
    revision: number;
    quota?: string;
}>({ type: 'resume', title: '', cv_variant: null, revision: 0 });
const kindLabel = computed(() => (form.type === 'cv' ? 'CV' : 'résumé'));
const submitLabel = computed(() => `Create ${kindLabel.value}`);

function open(type: Kind) {
    form.resetAndClearErrors();
    form.type = type;
    form.title = props.source?.title ?? '';
    form.revision = props.source?.revision ?? 0;
    form.cv_variant = type === 'cv' ? 'professional' : null;
    dialog.value?.showModal();
}

function submit() {
    if (form.processing) {
        return;
    }

    form.post(props.source ? convert.url(props.source.id) : store.url(), {
        preserveState: props.source ? 'errors' : true,
        onSuccess: () => dialog.value?.close(),
    });
}

defineExpose({ open });
</script>

<template>
    <dialog
        ref="draft-dialog"
        :aria-labelledby="`${id}-heading`"
        :aria-describedby="source ? `${id}-description` : undefined"
        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
        @cancel="form.processing && $event.preventDefault()"
    >
        <form class="space-y-4" @submit.prevent="submit">
            <h2 :id="`${id}-heading`" class="text-lg font-semibold">
                {{ source ? `Convert to ${kindLabel}` : submitLabel }}
            </h2>
            <p
                v-if="source"
                :id="`${id}-description`"
                class="text-sm text-muted-foreground"
            >
                Create a separate private draft from this saved version. The new
                draft counts toward your document limit.
            </p>
            <div class="grid gap-2">
                <Label :for="`${id}-title`">Draft title</Label>
                <Input
                    :id="`${id}-title`"
                    v-model="form.title"
                    name="title"
                    required
                    maxlength="120"
                    autofocus
                    :disabled="form.processing"
                    :aria-invalid="Boolean(form.errors.title)"
                    :aria-describedby="
                        form.errors.title ? `${id}-title-error` : undefined
                    "
                />
                <InputError
                    :id="`${id}-title-error`"
                    role="alert"
                    :message="form.errors.title"
                />
            </div>
            <div v-if="form.type === 'cv'" class="grid gap-2">
                <Label :for="`${id}-variant`">CV type</Label>
                <select
                    :id="`${id}-variant`"
                    v-model="form.cv_variant"
                    name="cv_variant"
                    required
                    :disabled="form.processing"
                    :aria-invalid="Boolean(form.errors.cv_variant)"
                    :aria-describedby="
                        form.errors.cv_variant
                            ? `${id}-variant-error`
                            : undefined
                    "
                    class="min-h-11 rounded-md border border-input bg-card px-3 text-sm"
                >
                    <option
                        v-for="(label, variant) in cvVariantLabels"
                        :key="variant"
                        :value="variant"
                    >
                        {{ label }}
                    </option>
                </select>
                <InputError
                    :id="`${id}-variant-error`"
                    role="alert"
                    :message="form.errors.cv_variant"
                />
            </div>
            <InputError role="alert" :message="form.errors.type" />
            <InputError role="alert" :message="form.errors.revision" />
            <InputError role="alert" :message="form.errors.quota" />
            <div class="flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="dialog?.close()"
                    >Cancel</Button
                >
                <Button type="submit" :disabled="form.processing">
                    {{
                        form.processing
                            ? 'Creating…'
                            : source
                              ? `Create ${kindLabel} copy`
                              : submitLabel
                    }}
                </Button>
            </div>
        </form>
    </dialog>
</template>
