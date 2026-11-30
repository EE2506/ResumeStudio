<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';

type Policy = { id: number; version: string; body: string };

defineProps<{
    passwordRules: string;
    policies: { terms: Policy; privacy: Policy };
}>();

defineOptions({
    layout: {
        title: 'Create your free account',
        description: 'Use fictional details to try the local workspace.',
    },
});
</script>

<template>
    <Head title="Register" />

    <Form
        action="/register"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-4"
    >
        <div class="grid gap-4">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autocomplete="name"
                    name="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autocomplete="username"
                    spellcheck="false"
                    name="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    autocomplete="new-password"
                    name="password"
                    placeholder="Password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Confirm password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <fieldset
                :key="`${policies.terms.id}-${policies.privacy.id}`"
                class="grid gap-3"
            >
                <legend class="mb-2 text-sm font-medium">
                    Account policies
                </legend>
                <input
                    type="hidden"
                    name="terms_version"
                    :value="policies.terms.id"
                />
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

            <Button
                type="submit"
                class="mt-2 h-11 w-full"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create account
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink :href="login()" class="underline underline-offset-4"
                >Sign in</TextLink
            >
        </div>
    </Form>
</template>
