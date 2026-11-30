<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

type Policy = { id: number; version: string; body: string };

defineProps<{
    policies: { terms: Policy; privacy: Policy };
    errors: Partial<Record<string, string>>;
}>();
</script>

<template>
    <fieldset
        :key="`${policies.terms.id}-${policies.privacy.id}`"
        class="grid gap-3"
    >
        <legend class="mb-2 text-sm font-medium">Account policies</legend>
        <input type="hidden" name="terms_version" :value="policies.terms.id" />
        <input
            type="hidden"
            name="privacy_version"
            :value="policies.privacy.id"
        />
        <details class="rounded-md border px-3 py-2 text-sm">
            <summary class="cursor-pointer font-medium">
                Terms of Service · {{ policies.terms.version }}
            </summary>
            <p class="mt-2 text-muted-foreground">
                {{ policies.terms.body }}
            </p>
        </details>
        <details class="rounded-md border px-3 py-2 text-sm">
            <summary class="cursor-pointer font-medium">
                Privacy Notice · {{ policies.privacy.version }}
            </summary>
            <p class="mt-2 text-muted-foreground">
                {{ policies.privacy.body }}
            </p>
        </details>
        <Label for="acceptance" class="items-start">
            <input
                id="acceptance"
                class="mt-0.5 size-4 accent-teal-700"
                type="checkbox"
                name="acceptance"
                value="1"
                required
            />
            I accept the Terms of Service.
        </Label>
        <InputError :message="errors.acceptance" />
        <Label for="acknowledgement" class="items-start">
            <input
                id="acknowledgement"
                class="mt-0.5 size-4 accent-teal-700"
                type="checkbox"
                name="acknowledgement"
                value="1"
                required
            />
            I acknowledge the Privacy Notice.
        </Label>
        <InputError :message="errors.acknowledgement" />
        <InputError
            :message="
                errors.policies ||
                errors.terms_version ||
                errors.privacy_version
            "
        />
    </fieldset>
</template>
