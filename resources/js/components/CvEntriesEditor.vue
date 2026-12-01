<script setup lang="ts">
import { computed, nextTick } from 'vue';
import CvFields from '@/components/CvFields.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { cvEntries, cvHeading } from '@/types/cv';
import type {
    CvDraft,
    CvEntry,
    CvGroups,
    CvFields as CvFieldDefinitions,
} from '@/types/cv';

const props = defineProps<{
    draft: CvDraft;
    fields: CvFieldDefinitions;
    groups: CvGroups;
    errors: Partial<Record<string, string>>;
    limit: number;
    disabled: boolean;
}>();

const sections = computed(() =>
    props.draft.layout.flatMap((section) => {
        const item = props.groups[section.key]?.[1];
        return item
            ? [
                  {
                      ...section,
                      item,
                      heading: cvHeading(section.key),
                      entries: cvEntries(props.draft, section.key),
                  },
              ]
            : [];
    }),
);

async function add(section: string, heading: string, duplicate?: CvEntry) {
    const entries = cvEntries(props.draft, section);
    const index = entries.length;
    entries.push({
        ...Object.fromEntries(
            Object.keys(props.fields[section]).map((key) => [key, '']),
        ),
        ...duplicate,
        id: window.crypto.randomUUID(),
        hidden: duplicate?.hidden ?? false,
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
        v-for="section in sections"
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
                :disabled="disabled || section.entries.length >= limit"
                @click="add(section.key, section.heading)"
                >Add {{ section.item }}</Button
            >
        </div>
        <p v-if="!section.entries.length" class="text-sm text-muted-foreground">
            No entries yet.
        </p>
        <p
            v-else-if="section.entries.length >= limit"
            class="text-sm text-muted-foreground"
        >
            You can add up to {{ limit }} entries.
        </p>
        <InputError role="alert" :message="errors[`cv.${section.key}`]" />
        <fieldset
            v-for="(entry, index) in section.entries"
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
                    @click="move(section.entries, index, -1)"
                    >Move up</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="index === section.entries.length - 1"
                    @click="move(section.entries, index, 1)"
                    >Move down</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="section.entries.length >= limit"
                    @click="add(section.key, section.heading, entry)"
                    >Duplicate</Button
                >
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="section.entries.splice(index, 1)"
                    >Remove</Button
                >
            </div>
        </fieldset>
    </section>
</template>
