<script setup lang="ts">
import { nextTick } from 'vue';
import CvFields from '@/components/CvFields.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { cvEntrySections } from '@/types/cv';
import type {
    CvDraft,
    CvEntry,
    CvFields as CvFieldDefinitions,
} from '@/types/cv';

const props = defineProps<{
    draft: CvDraft;
    fields: CvFieldDefinitions;
    errors: Partial<Record<string, string>>;
    limit: number;
    disabled: boolean;
}>();

type EntrySection = (typeof cvEntrySections)[number]['key'];

async function add(section: EntrySection, heading: string) {
    const entries = props.draft[section];
    const index = entries.length;
    entries.push({
        ...Object.fromEntries(
            Object.keys(props.fields[section]).map((key) => [key, '']),
        ),
        id: window.crypto.randomUUID(),
        hidden: false,
    });
    await nextTick();
    document.getElementById(`cv.${section}.${index}.${heading}`)?.focus();
}

function move(entries: CvEntry[], index: number, offset: number) {
    const destination = index + offset;
    const entry = entries[index];
    if (entry && destination >= 0 && destination < entries.length) {
        entries.splice(index, 1);
        entries.splice(destination, 0, entry);
    }
}
</script>

<template>
    <section
        v-for="section in cvEntrySections"
        :key="section.key"
        :aria-labelledby="`cv-${section.key}`"
        class="space-y-4 border-t px-5 py-5 sm:px-6"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 :id="`cv-${section.key}`" class="text-sm font-semibold">
                {{ section.title }}
            </h3>
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="disabled || draft[section.key].length >= limit"
                @click="add(section.key, section.heading)"
                >Add {{ section.item }}</Button
            >
        </div>
        <p
            v-if="!draft[section.key].length"
            class="text-sm text-muted-foreground"
        >
            No entries yet.
        </p>
        <p
            v-else-if="draft[section.key].length >= limit"
            class="text-sm text-muted-foreground"
        >
            You can add up to {{ limit }} entries.
        </p>
        <InputError role="alert" :message="errors[`cv.${section.key}`]" />
        <fieldset
            v-for="(entry, index) in draft[section.key]"
            :key="entry.id"
            :disabled="disabled"
            class="min-w-0 space-y-4 rounded-lg border px-4 pt-2 pb-4"
        >
            <legend class="px-1 text-sm font-medium capitalize">
                {{ section.item }} {{ index + 1 }}
            </legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <CvFields
                    :values="entry"
                    :fields="fields[section.key]"
                    :prefix="`cv.${section.key}.${index}`"
                    :errors="errors"
                />
            </div>
            <label class="flex w-fit items-center gap-2 text-sm">
                <input v-model="entry.hidden" type="checkbox" class="size-4" />
                Hide this {{ section.item }}
            </label>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="index === 0"
                    @click="move(draft[section.key], index, -1)"
                    >Move up</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="index === draft[section.key].length - 1"
                    @click="move(draft[section.key], index, 1)"
                    >Move down</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="draft[section.key].splice(index, 1)"
                    >Remove</Button
                >
            </div>
        </fieldset>
    </section>
</template>
