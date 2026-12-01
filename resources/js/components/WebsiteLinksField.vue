<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { nextTick, useId, useTemplateRef } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    limit: number;
    maxlength: number;
    error?: string;
    linkErrors: (string | undefined)[];
}>();
const links = defineModel<string[]>({ required: true });
const id = useId();
const addButton = useTemplateRef<HTMLButtonElement>('add-link');

async function append() {
    if (links.value.length >= props.limit) return;
    const index = links.value.length;
    links.value = [...links.value, ''];
    await nextTick();
    document.getElementById(`${id}-link-${index}`)?.focus();
}

function update(index: number, value: string | number) {
    links.value = links.value.map((link, position) =>
        position === index ? String(value) : link,
    );
}

async function remove(index: number) {
    links.value = links.value.filter((_, position) => position !== index);
    await nextTick();
    const adjacent = document.getElementById(
        `${id}-link-${Math.min(index, links.value.length - 1)}`,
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
            <InputError
                :id="`${id}-error-${index}`"
                role="alert"
                :message="linkErrors[index]"
            />
        </div>
        <InputError role="alert" :message="error" />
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
