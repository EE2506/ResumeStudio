<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { mode as switchMode } from '@/routes/developer';
import { Button } from '@/components/ui/button';

export type DeveloperMode = 'developer' | 'normal' | 'plus';

const props = defineProps<{ mode: DeveloperMode }>();
const form = useForm({ mode: props.mode });
</script>

<template>
    <form
        class="flex flex-wrap items-center gap-2"
        @submit.prevent="form.patch(switchMode.url())"
    >
        <label for="developer-workspace-mode" class="text-sm font-medium"
            >Workspace mode</label
        >
        <select
            id="developer-workspace-mode"
            v-model="form.mode"
            class="h-10 rounded-md border bg-card px-2 text-sm"
        >
            <option value="developer">Developer</option>
            <option value="normal">Normal member</option>
            <option value="plus">Plus member</option>
        </select>
        <Button
            type="submit"
            size="sm"
            variant="outline"
            :disabled="form.processing || form.mode === mode"
            >Switch</Button
        >
    </form>
</template>
