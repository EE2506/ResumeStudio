<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { nextTick, useId, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    limit: number;
    maxlength: number;
    labelLength: number;
    links: string[];
    labels: string[];
    labelError?: string;
    labelErrors: (string | undefined)[];
    error?: string;
    linkErrors: (string | undefined)[];
}>();
const emit = defineEmits<{ change: [links: string[], labels: string[]] }>();
const id = useId();
const addButton = useTemplateRef<HTMLButtonElement>('add-link');

async function append() {
    if (props.links.length >= props.limit) return;
    const index = props.links.length;
    emit('change', [...props.links, ''], [...props.labels, '']);
    await nextTick();
    document.getElementById(`${id}-link-${index}`)?.focus();
}

function update(index: number, value: string | number) {
    emit(
        'change',
        props.links.map((link, position) =>
            position === index ? String(value) : link,
        ),
        props.labels,
    );
}

function updateLabel(index: number, value: string | number) {
    emit(
        'change',
        props.links,
        props.links.map((_, position) =>
            position === index ? String(value) : (props.labels[position] ?? ''),
        ),
    );
}

async function remove(index: number) {
    emit(
        'change',
        props.links.filter((_, position) => position !== index),
        props.labels.filter((_, position) => position !== index),
    );
    await nextTick();
    const adjacent = document.getElementById(
        `${id}-link-${Math.min(index, props.links.length - 1)}`,
    );
    (adjacent ?? addButton.value)?.focus();
}
</script>

<template>
    <fieldset class="grid min-w-0 gap-2 sm:col-span-2">
        <legend class="mb-2 text-sm font-medium">Website links</legend>
        <div
            v-for="(link, index) in links"
            :key="index"
            class="grid min-w-0 gap-1"
        >
            <div class="flex min-w-0 items-end gap-2">
                <label class="grid min-w-0 flex-1 gap-1">
                    <span class="text-xs text-muted-foreground"
                        >Website link {{ index + 1 }}</span
                    >
                    <Input
                        :id="`${id}-link-${index}`"
                        :model-value="link"
                        :name="`basics[websites][${index}]`"
                        type="url"
                        required
                        :maxlength="maxlength"
                        :aria-invalid="Boolean(linkErrors[index])"
                        :aria-describedby="
                            linkErrors[index]
                                ? `${id}-error-${index}`
                                : undefined
                        "
                        class="min-h-11 min-w-0"
                        @update:model-value="update(index, $event)"
                    />
                </label>
                <Button
                    type="button"
                    variant="outline"
                    :aria-label="`Remove website link ${index + 1}`"
                    class="min-h-11 shrink-0"
                    @click="remove(index)"
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </div>
            <label class="grid gap-1 text-xs text-muted-foreground">
                Link name {{ index + 1 }} (optional)
                <Input
                    :model-value="labels[index] ?? ''"
                    :name="`basics[website_labels][${index}]`"
                    :maxlength="labelLength"
                    :aria-invalid="Boolean(labelErrors[index])"
                    :aria-describedby="
                        labelErrors[index]
                            ? `${id}-label-error-${index}`
                            : undefined
                    "
                    class="min-h-11"
                    @update:model-value="updateLabel(index, $event)"
                />
            </label>
            <InputError
                :id="`${id}-label-error-${index}`"
                role="alert"
                :message="labelErrors[index]"
            />
            <InputError
                :id="`${id}-error-${index}`"
                role="alert"
                :message="linkErrors[index]"
            />
        </div>
        <InputError role="alert" :message="error" />
        <InputError role="alert" :message="labelError" />
        <button
            ref="add-link"
            type="button"
            class="inline-flex min-h-11 items-center gap-2 justify-self-start rounded-md border px-3 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring disabled:opacity-50"
            :disabled="links.length >= limit"
            @click="append"
        >
            <Plus class="size-4" aria-hidden="true" /> Add link
        </button>
        <p v-if="links.length >= limit" class="text-xs text-muted-foreground">
            You can add up to {{ limit }} links.
        </p>
    </fieldset>
</template>
