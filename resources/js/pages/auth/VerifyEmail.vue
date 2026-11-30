<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { code, send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Email verification',
        description: 'Enter the six-digit code sent to your email address.',
    },
});

defineProps<{
    status?: string;
}>();

const enteredCode = ref('');

const messages: Record<string, string> = {
    'verification-code-sent':
        'Check your inbox for a verification code. It expires in 5 minutes.',
    'verification-cooldown': 'Wait 60 seconds between code requests.',
    'verification-hourly-limit':
        'You have reached the hourly limit. Try again later.',
    'verification-delivery-unavailable':
        'Email delivery is unavailable. Try again later.',
    'verification-delivery-failed':
        'We could not send the code. Try requesting a new one in a minute.',
};
</script>

<template>
    <Head title="Email verification" />

    <div
        v-if="status && messages[status]"
        role="status"
        class="mb-4 text-center text-sm text-muted-foreground"
    >
        {{ messages[status] }}
    </div>

    <Form
        v-bind="code.form()"
        @error="enteredCode = ''"
        class="space-y-4"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="verification-code">Verification code</Label>
            <Input
                id="verification-code"
                v-model="enteredCode"
                name="verification_code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                pattern="[0-9]{6}"
                required
                :aria-invalid="Boolean(errors.verification_code)"
                :aria-describedby="
                    errors.verification_code
                        ? 'verification-code-error'
                        : undefined
                "
                class="h-11"
            />
            <InputError
                id="verification-code-error"
                role="alert"
                :message="errors.verification_code"
            />
        </div>
        <Button type="submit" :disabled="processing" class="w-full">
            <Spinner v-if="processing" />
            Verify email
        </Button>
    </Form>

    <Form v-bind="send.form()" class="mt-3 text-center" v-slot="{ processing }">
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            Send a new code
        </Button>
    </Form>
    <TextLink :href="logout()" as="button" class="mx-auto mt-3 block text-sm">
        Log out
    </TextLink>
</template>
