<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { CvField, CvValues } from '@/types/cv';

const props = defineProps<{
    values: CvValues;
    fields: Record<string, CvField>;
    prefix: string;
    errors: Partial<Record<string, string>>;
}>();

// The field definitions only contain text controls. Visibility is edited separately.
const textValues = computed(() => props.values as Record<string, string>);

const controlClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none md:text-sm';
</script>

<template>
    <div
        v-for="(field, key) in fields"
        :key="key"
        class="grid gap-2"
        :class="{ 'sm:col-span-2': field.type === 'textarea' }"
    >
        <Label :for="`${prefix}.${key}`">{{ field.label }}</Label>
        <textarea
            v-if="field.type === 'textarea'"
            :id="`${prefix}.${key}`"
            v-model="textValues[key]"
            rows="3"
            :maxlength="field.max"
            :aria-invalid="Boolean(errors[`${prefix}.${key}`])"
            :aria-describedby="`${prefix}.${key}-error`"
            :class="[controlClass, 'resize-y']"
        />
        <input
            v-else
            :id="`${prefix}.${key}`"
            v-model="textValues[key]"
            :type="field.type === 'year' ? 'text' : field.type"
            :inputmode="field.type === 'year' ? 'numeric' : undefined"
            :pattern="field.type === 'year' ? '[0-9]{4}' : undefined"
            :maxlength="field.max"
            :required="field.required"
            :aria-invalid="Boolean(errors[`${prefix}.${key}`])"
            :aria-describedby="`${prefix}.${key}-error${key === 'credential_id' ? ` ${prefix}.${key}-privacy` : ''}`"
            :class="[controlClass, 'h-11']"
        />
        <p
            v-if="key === 'credential_id'"
            class="text-xs text-muted-foreground"
            :id="`${prefix}.${key}-privacy`"
        >
            Appears in your private preview and PDF only.
        </p>
        <InputError
            :id="`${prefix}.${key}-error`"
            role="alert"
            :message="errors[`${prefix}.${key}`]"
        />
    </div>
</template>
