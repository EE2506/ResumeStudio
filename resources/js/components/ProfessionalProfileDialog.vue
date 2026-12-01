<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { save } from '@/routes/documents/profile';

export type ProfileChoice = {
    id: string;
    section: string;
    label: string;
    blocked?: boolean;
};

const props = defineProps<{
    documentId: string;
    revision: number;
    profileRevision: number;
    sections: { id: string; label: string; saved: boolean }[];
    importChoices: ProfileChoice[];
}>();
const emit = defineEmits<{ import: [ids: string[]] }>();
const mode = ref<'save' | 'import'>('import');
const dialog = useTemplateRef<HTMLDialogElement>('profile-dialog');
const selected = ref<string[]>([]);
const saved = ref(false);
const form = useForm({
    revision: 0,
    profile_revision: 0,
    sections: [] as string[],
});
const available = computed(() =>
    props.importChoices
        .filter((choice) => !choice.blocked)
        .map((choice) => choice.id),
);
const grouped = computed(() =>
    Array.from(new Set(props.importChoices.map((choice) => choice.section))),
);

function open() {
    mode.value = 'import';
    resetSelection();
    dialog.value?.showModal();
}

function resetSelection() {
    selected.value = [];
    saved.value = false;
    form.clearErrors();
}

function submit() {
    if (!selected.value.length || form.processing) return;
    if (mode.value === 'import') {
        emit('import', [...selected.value]);
        dialog.value?.close();
        return;
    }
    form.revision = props.revision;
    form.profile_revision = props.profileRevision;
    form.sections = [...selected.value];
    form.post(save.url(props.documentId), {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = [];
            saved.value = true;
        },
    });
}

defineExpose({ open });
</script>

<template>
    <dialog
        ref="profile-dialog"
        aria-labelledby="master-profile-heading"
        class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
        @cancel="form.processing && $event.preventDefault()"
    >
        <form class="space-y-4" @submit.prevent="submit">
            <h2 id="master-profile-heading" class="text-lg font-semibold">
                Master Professional Profile
            </h2>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    autofocus
                    :aria-pressed="mode === 'import'"
                    :disabled="form.processing"
                    @click="
                        mode = 'import';
                        resetSelection();
                    "
                    >Import from profile</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    :aria-pressed="mode === 'save'"
                    :disabled="form.processing"
                    @click="
                        mode = 'save';
                        resetSelection();
                    "
                    >Save to profile</Button
                >
            </div>
            <template v-if="mode === 'save'">
                <p class="text-sm text-muted-foreground">
                    Selected sections replace those sections in your private
                    profile. Your draft stays as saved.
                </p>
                <fieldset :disabled="form.processing" class="space-y-2">
                    <legend class="mb-2 text-sm font-semibold">
                        Sections to save
                    </legend>
                    <label
                        v-for="section in sections"
                        :key="section.id"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="selected"
                            type="checkbox"
                            :value="section.id"
                        />
                        {{ section.label
                        }}{{ section.saved ? ' (replace saved section)' : '' }}
                    </label>
                </fieldset>
                <p
                    v-if="saved"
                    role="status"
                    class="text-sm text-accent-foreground"
                >
                    Profile updated.
                </p>
            </template>
            <template v-else>
                <p class="text-sm text-muted-foreground">
                    Review and select entries to add. Existing draft values and
                    entries stay in place.
                </p>
                <p
                    v-if="!importChoices.length"
                    class="text-sm text-muted-foreground"
                >
                    Your profile has no reusable content for this draft.
                </p>
                <Button
                    v-if="available.length"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="selected = [...available]"
                    >Select all available</Button
                >
                <fieldset
                    v-for="section in grouped"
                    :key="section"
                    class="space-y-2 rounded-md border p-3"
                >
                    <legend class="px-1 text-sm font-semibold">
                        {{ section }}
                    </legend>
                    <label
                        v-for="choice in importChoices.filter(
                            (item) => item.section === section,
                        )"
                        :key="choice.id"
                        class="flex items-center gap-2 text-sm wrap-anywhere"
                    >
                        <input
                            v-model="selected"
                            type="checkbox"
                            :value="choice.id"
                            :disabled="choice.blocked"
                        />
                        {{ choice.label
                        }}{{
                            choice.blocked
                                ? ' (kept in draft or section is full)'
                                : ''
                        }}
                    </label>
                </fieldset>
            </template>
            <InputError
                role="alert"
                :message="
                    form.errors.sections ||
                    form.errors.profile_revision ||
                    form.errors.revision
                "
            />
            <div class="flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="form.processing"
                    @click="dialog?.close()"
                    >Close</Button
                >
                <Button
                    type="submit"
                    :disabled="!selected.length || form.processing"
                >
                    {{
                        mode === 'import'
                            ? 'Import selected'
                            : 'Save selected to profile'
                    }}
                </Button>
            </div>
        </form>
    </dialog>
</template>
