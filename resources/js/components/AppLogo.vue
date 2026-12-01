<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

defineProps<{ compactOnMobile?: boolean; compact?: boolean }>();
</script>

<template>
    <div class="flex min-w-0 items-center gap-2.5">
        <span
            class="grid size-8 shrink-0 place-items-center rounded-lg border border-teal-700 bg-teal-50 text-teal-800 dark:border-teal-500 dark:bg-teal-950 dark:text-teal-200"
        >
            <AppLogoIcon class="size-4" />
        </span>
        <span
            v-if="!compact"
            class="truncate text-base tracking-tight"
            :class="{ 'hidden lg:inline': compactOnMobile }"
        >
            <strong class="font-semibold">resume</strong
            ><span class="ml-0.5 text-muted-foreground">studio</span>
        </span>
    </div>
</template>
