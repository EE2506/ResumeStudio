<script setup lang="ts">
import { computed } from 'vue';
import { cvEntrySections } from '@/types/cv';
import type { CvDraft, CvFields, CvValues } from '@/types/cv';

const props = defineProps<{
    draft: CvDraft;
    fields: CvFields;
    part: 'profile' | 'entries';
    summary?: string;
}>();

function details(
    values: CvValues,
    fields: CvFields[keyof CvFields],
    heading?: string,
) {
    return Object.entries(fields).flatMap(([key, field]) => {
        const value = values[key];
        return key !== heading && typeof value === 'string' && value.trim()
            ? [
                  {
                      key,
                      label: field.label,
                      value,
                      url:
                          field.type === 'url' && /^https?:\/\//i.test(value)
                              ? value
                              : null,
                  },
              ]
            : [];
    });
}

const profile = computed(() =>
    details(props.draft.profile, props.fields.profile),
);
const groups = computed(() =>
    cvEntrySections
        .map((section) => ({
            ...section,
            entries: props.draft[section.key]
                .filter(
                    (entry) =>
                        !entry.hidden && String(entry[section.heading]).trim(),
                )
                .map((entry) => ({
                    id: entry.id,
                    heading: entry[section.heading],
                    details: details(
                        entry,
                        props.fields[section.key],
                        section.heading,
                    ),
                })),
        }))
        .filter((group) => group.entries.length),
);

const headingClass =
    'border-b border-[#d3dcda] pb-1 text-sm font-semibold text-[#176b63]';
</script>

<template>
    <section
        v-if="
            part === 'profile' &&
            !draft.profile.hidden &&
            (summary?.trim() || profile.length)
        "
        class="space-y-2"
    >
        <h4 :class="headingClass">Professional Profile</h4>
        <p
            v-if="summary?.trim()"
            class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap"
        >
            {{ summary }}
        </p>
        <p
            v-for="field in profile"
            :key="field.key"
            class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap"
        >
            <strong>{{ field.label }}</strong>
            {{ field.value }}
        </p>
    </section>
    <template v-if="part === 'entries'">
        <section v-for="group in groups" :key="group.key" class="space-y-3">
            <h4 :class="headingClass">{{ group.title }}</h4>
            <div
                v-for="entry in group.entries"
                :key="entry.id"
                class="space-y-1 text-sm wrap-anywhere"
            >
                <h5 class="font-semibold">{{ entry.heading }}</h5>
                <p
                    v-for="field in entry.details"
                    :key="field.key"
                    class="leading-relaxed whitespace-pre-wrap"
                >
                    <a
                        v-if="field.url"
                        :href="field.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline"
                        >{{ field.label }}</a
                    >
                    <template v-else>
                        <strong>{{ field.label }}</strong>
                        {{ field.value }}
                    </template>
                </p>
            </div>
        </section>
    </template>
</template>
