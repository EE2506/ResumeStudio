<script setup lang="ts">
import { computed } from 'vue';
import { chronological, cvEntries, cvHeading } from '@/types/cv';
import type { CvDraft, CvFields, CvValues } from '@/types/cv';

const props = defineProps<{
    draft: CvDraft;
    fields: CvFields;
    summary: string;
    name: string;
    contact: { text: string; url: string }[];
    experience: {
        id: string;
        title: string;
        company: string;
        company_address: string;
        start_date: string;
        end_date: string;
        current: boolean;
        bullets: string[];
    }[];
    skills: string[];
    custom: { id: string; title: string; body: string }[];
}>();

function details(values: CvValues, fields: CvFields[string], heading?: string) {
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
    props.draft.layout
        .filter((section) => !section.hidden)
        .map((section) => {
            const key = section.key;
            const heading = cvHeading(key);
            const entries =
                props.fields[key] && key !== 'profile'
                    ? chronological(cvEntries(props.draft, key))
                          .filter(
                              (entry) =>
                                  !entry.hidden &&
                                  String(entry[heading]).trim(),
                          )
                          .map((entry) => ({
                              id: entry.id,
                              heading: entry[heading],
                              details: details(
                                  entry,
                                  props.fields[key],
                                  heading,
                              ),
                          }))
                    : [];
            return { ...section, entries };
        }),
);

const headingClass =
    'border-b border-[#d3dcda] pb-1 text-sm font-semibold wrap-anywhere text-[#176b63]';
</script>

<template>
    <template v-for="group in groups" :key="group.key">
        <header
            v-if="group.key === 'basics'"
            class="resume-heading space-y-2 border-b border-[#d3dcda] pb-4"
        >
            <h3 class="studio-title font-serif font-semibold wrap-anywhere">
                {{ name.trim() || 'Your name' }}
            </h3>
            <h4
                v-if="group.title !== 'Personal Information'"
                :class="headingClass"
            >
                {{ group.title }}
            </h4>
            <ul
                v-if="contact.length"
                class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-[#465654]"
            >
                <li
                    v-for="(detail, index) in contact"
                    :key="index"
                    class="max-w-full wrap-anywhere"
                >
                    <a
                        v-if="detail.url"
                        :href="detail.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline"
                        >{{ detail.text }}</a
                    >
                    <template v-else>{{ detail.text }}</template>
                </li>
            </ul>
        </header>
        <section
            v-else-if="
                group.key === 'profile' &&
                !draft.profile.hidden &&
                (summary.trim() || profile.length)
            "
            class="space-y-2"
        >
            <h4 :class="headingClass">{{ group.title }}</h4>
            <p
                v-if="summary.trim()"
                class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap"
            >
                {{ summary }}
            </p>
            <p
                v-for="field in profile"
                :key="field.key"
                class="text-sm wrap-anywhere whitespace-pre-wrap"
            >
                <strong>{{ field.label }}</strong> {{ field.value }}
            </p>
        </section>
        <section
            v-else-if="group.key === 'experience' && experience.length"
            class="space-y-3"
        >
            <h4 :class="headingClass">{{ group.title }}</h4>
            <article
                v-for="role in chronological(experience)"
                :key="role.id"
                class="space-y-1 text-sm wrap-anywhere"
            >
                <h5 class="font-semibold">
                    {{ [role.title, role.company].filter(Boolean).join(' · ') }}
                </h5>
                <p v-if="role.company_address" class="text-xs text-[#465654]">
                    {{ role.company_address }}
                </p>
                <p
                    v-if="role.start_date || role.end_date || role.current"
                    class="text-xs text-[#465654]"
                >
                    {{
                        [
                            role.start_date,
                            role.current ? 'Present' : role.end_date,
                        ]
                            .filter(Boolean)
                            .join(' – ')
                    }}
                </p>
                <ul v-if="role.bullets.length" class="list-disc space-y-1 pl-5">
                    <li v-for="(bullet, index) in role.bullets" :key="index">
                        {{ bullet }}
                    </li>
                </ul>
            </article>
        </section>
        <section
            v-else-if="group.key === 'skills' && skills.length"
            class="space-y-2"
        >
            <h4 :class="headingClass">{{ group.title }}</h4>
            <p class="text-sm wrap-anywhere">{{ skills.join(' · ') }}</p>
        </section>
        <template v-else-if="group.key === 'custom_sections'">
            <h4
                v-if="custom.length && group.title !== 'Custom Sections'"
                :class="headingClass"
            >
                {{ group.title }}
            </h4>
            <section
                v-for="section in custom"
                :key="section.id"
                class="space-y-2"
            >
                <h4 :class="headingClass">
                    {{ section.title.trim() || 'Section heading' }}
                </h4>
                <p
                    v-if="section.body.trim()"
                    class="text-sm wrap-anywhere whitespace-pre-wrap"
                >
                    {{ section.body }}
                </p>
            </section>
        </template>
        <section v-else-if="group.entries.length" class="space-y-3">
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
                    <template v-else
                        ><strong>{{ field.label }}</strong>
                        {{ field.value }}</template
                    >
                </p>
            </div>
        </section>
    </template>
</template>
