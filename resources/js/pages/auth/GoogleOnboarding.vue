<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import RegistrationPolicyFields from '@/components/RegistrationPolicyFields.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import { register } from '@/routes/google';

type Policy = { id: number; version: string; body: string };

defineProps<{
    email: string;
    policies: { terms: Policy; privacy: Policy };
}>();

defineOptions({
    layout: {
        title: 'Finish creating your account',
        description: 'Review the account policies to continue with Google.',
    },
});
</script>

<template>
    <Head title="Finish Google sign-in" />
    <p class="mb-4 text-sm break-all text-muted-foreground">{{ email }}</p>
    <Form
        v-bind="register.form()"
        class="grid gap-4"
        v-slot="{ errors, processing }"
    >
        <RegistrationPolicyFields :policies="policies" :errors="errors" />
        <Button type="submit" class="h-11 w-full" :disabled="processing"
            >Create account</Button
        >
        <TextLink :href="login()" class="text-center text-sm"
            >Back to sign in</TextLink
        >
    </Form>
</template>
