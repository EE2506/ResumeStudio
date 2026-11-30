<script setup lang="ts">
import { useId } from 'vue';
import GoogleWord from '@/components/GoogleWord.vue';
import { Button } from '@/components/ui/button';
import { redirect as googleRedirect } from '@/routes/google';

defineProps<{ available: boolean }>();

const setupNote = useId();
</script>

<template>
    <div class="grid gap-2">
        <Button v-if="available" as-child variant="outline" class="h-11 w-full">
            <a :href="googleRedirect.url()">
                <span>Continue with <GoogleWord /></span>
            </a>
        </Button>
        <template v-else>
            <Button
                type="button"
                variant="outline"
                class="h-11 w-full disabled:opacity-100"
                disabled
                :aria-describedby="setupNote"
            >
                <span>Continue with <GoogleWord /></span>
            </Button>
            <p
                :id="setupNote"
                class="text-center text-xs text-muted-foreground"
            >
                Google sign-in setup is pending.
            </p>
        </template>
    </div>
</template>
