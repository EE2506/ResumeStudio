<script setup lang="ts">
import type { FormComponentRef } from '@inertiajs/core';
import { Form, Head, usePage } from '@inertiajs/vue3';
/* @chisel-email-verification */
import { Link } from '@inertiajs/vue3';
/* @end-chisel-email-verification */
import { computed, useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import GoogleWord from '@/components/GoogleWord.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { link as linkGoogle } from '@/routes/google';
import { edit } from '@/routes/profile';
/* @chisel-email-verification */
import { notice } from '@/routes/verification';
/* @end-chisel-email-verification */

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const exportForm =
    useTemplateRef<FormComponentRef<{ current_password: string }>>(
        'exportForm',
    );

defineProps<{
    googleAvailable: boolean;
    googleConnected: boolean;
    googleStatus?: string;
    canExportAccount: boolean;
    canDeleteAccount: boolean;
}>();
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profile"
            description="Update your name and email address"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <!-- @chisel-email-verification -->
            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="notice()"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Verify your email address.
                    </Link>
                </p>
            </div>
            <!-- @end-chisel-email-verification -->

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>
    </div>

    <section
        v-if="googleAvailable"
        class="space-y-3"
        aria-label="Google sign-in"
    >
        <Heading
            variant="small"
            title="Google sign-in"
            description="Manage the Google account you use to sign in"
        />
        <p v-if="googleStatus" role="status" class="text-sm">
            {{ googleStatus }}
        </p>
        <p v-else-if="googleConnected" class="text-sm text-muted-foreground">
            Google account connected.
        </p>
        <Form v-else v-bind="linkGoogle.form()" v-slot="{ processing }">
            <Button type="submit" variant="outline" :disabled="processing">
                <span>Link <GoogleWord /> account</span>
            </Button>
        </Form>
        <InputError role="alert" :message="page.props.errors.google" />
    </section>

    <section
        v-if="canExportAccount"
        class="space-y-4"
        aria-labelledby="account-export-title"
    >
        <div>
            <h2 id="account-export-title" class="font-medium">
                Download your data
            </h2>
            <p class="text-sm text-muted-foreground">
                Download a JSON file with your profile, résumés, CVs, and saved
                versions. The file contains personal information.
            </p>
        </div>
        <Form
            ref="exportForm"
            v-bind="ProfileController.authorizeExport.form()"
            @finish="() => exportForm?.reset('current_password')"
            class="space-y-3"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="export-password">Current password</Label>
                <PasswordInput
                    id="export-password"
                    name="current_password"
                    autocomplete="current-password"
                    :aria-invalid="Boolean(errors.current_password)"
                    :aria-describedby="
                        errors.current_password
                            ? 'export-password-error'
                            : undefined
                    "
                    required
                />
                <InputError
                    id="export-password-error"
                    role="alert"
                    :message="errors.current_password"
                />
            </div>
            <Button type="submit" variant="outline" :disabled="processing"
                >Download account data</Button
            >
        </Form>
    </section>

    <DeleteUser v-if="canDeleteAccount" />
</template>
