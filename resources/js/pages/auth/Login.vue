<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import GoogleSignInButton from '@/components/GoogleSignInButton.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Sign in to your workspace',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    canRegister: boolean;
    googleAvailable: boolean;
    googlePreview: boolean;
}>();

const page = usePage();
</script>

<template>
    <Head title="Sign in" />

    <div v-if="googleAvailable || googlePreview" class="mb-4 grid gap-2">
        <GoogleSignInButton :available="googleAvailable" />
        <InputError role="alert" :message="page.props.errors.google" />
    </div>

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-4"
    >
        <div class="grid gap-4">
            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="username"
                    spellcheck="false"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Password"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center justify-between">
                <Label for="remember" class="flex items-center space-x-3">
                    <Checkbox id="remember" name="remember" />
                    <span>Remember me</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="h-11 w-full"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Sign in
            </Button>
        </div>

        <TextLink
            v-if="canResetPassword"
            :href="request()"
            class="self-center text-sm text-accent-foreground"
        >
            Forgot your password?
        </TextLink>

        <div
            v-if="canRegister"
            class="text-center text-sm text-muted-foreground"
        >
            Don't have an account?
            <TextLink href="/register">Sign up</TextLink>
        </div>
    </Form>
</template>
