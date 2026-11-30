<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { Monitor, Smartphone, Tablet } from '@lucide/vue';
import { nextTick, useTemplateRef } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { revoke } from '@/routes/security/sessions';

type Session = {
    handle: string | null;
    current: boolean;
    device: string;
    browser: string;
    platform: string;
    ip: string | null;
    lastActivity: number;
};

export type SessionPage = {
    data: Session[];
    next_page_url: string | null;
    prev_page_url: string | null;
};

const props = defineProps<{ sessions: SessionPage }>();
const dialog = useTemplateRef<HTMLDialogElement>('confirmation');
const section = useTemplateRef<HTMLElement>('sessions-section');
const form = useForm<{ scope: 'one' | 'others'; session: string | null }>({
    scope: 'one',
    session: null,
});
const activityFormat = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Manila',
});
const deviceIcons = { Computer: Monitor, Phone: Smartphone, Tablet };

function confirmRevocation(handle: string | null) {
    form.clearErrors();
    form.scope = handle === null ? 'others' : 'one';
    form.session = handle;
    dialog.value?.showModal();
}

function revokeSessions() {
    form.delete(revoke.url(), {
        preserveScroll: true,
        onSuccess: async () => {
            dialog.value?.close();
            await nextTick();
            section.value?.focus();
        },
    });
}
</script>

<template>
    <section
        ref="sessions-section"
        aria-label="Active sessions"
        tabindex="-1"
        class="space-y-4"
    >
        <Heading
            variant="small"
            title="Active sessions"
            description="See which browsers are signed in to your account"
        />
        <p
            v-if="sessions.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            No active sessions on this page
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="session in sessions.data"
                :key="session.handle ?? 'current'"
                class="flex flex-wrap items-center gap-3 px-4 py-3"
            >
                <component
                    :is="
                        deviceIcons[
                            session.device as keyof typeof deviceIcons
                        ] ?? Monitor
                    "
                    class="size-5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1 space-y-1">
                    <p class="text-sm font-medium">
                        {{ session.browser }} on {{ session.platform }}
                    </p>
                    <p class="text-xs wrap-anywhere text-muted-foreground">
                        {{ session.device
                        }}<template v-if="session.ip">
                            · {{ session.ip }}</template
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Last active
                        <time
                            :datetime="
                                new Date(
                                    session.lastActivity * 1000,
                                ).toISOString()
                            "
                        >
                            {{
                                activityFormat.format(
                                    session.lastActivity * 1000,
                                )
                            }}
                        </time>
                    </p>
                </div>
                <span
                    v-if="session.current"
                    class="text-sm font-medium text-muted-foreground"
                    >Current session</span
                >
                <Button
                    v-else-if="session.handle"
                    type="button"
                    variant="outline"
                    size="sm"
                    :aria-label="`Sign out ${session.browser} on ${session.platform}`"
                    @click="confirmRevocation(session.handle)"
                >
                    Sign out
                </Button>
            </li>
        </ul>
        <nav
            v-if="sessions.prev_page_url || sessions.next_page_url"
            aria-label="Session pages"
            class="flex gap-4 text-sm underline underline-offset-4"
        >
            <Link
                v-if="sessions.prev_page_url"
                :href="sessions.prev_page_url"
                preserve-scroll
                >Previous</Link
            >
            <Link
                v-if="sessions.next_page_url"
                :href="sessions.next_page_url"
                preserve-scroll
                >Next</Link
            >
        </nav>
        <Button
            type="button"
            variant="outline"
            @click="confirmRevocation(null)"
        >
            Sign out other sessions
        </Button>

        <dialog
            ref="confirmation"
            aria-labelledby="session-confirm-title"
            aria-describedby="session-confirm-description"
            class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
            @cancel="form.processing && $event.preventDefault()"
        >
            <form class="space-y-4" @submit.prevent="revokeSessions">
                <h2 id="session-confirm-title" class="text-lg font-semibold">
                    {{
                        form.scope === 'others'
                            ? 'Sign out other sessions?'
                            : 'Sign out this session?'
                    }}
                </h2>
                <p
                    id="session-confirm-description"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        form.scope === 'others'
                            ? 'Other browsers will need to sign in again. This browser will stay signed in.'
                            : 'This browser session will need to sign in again. Your current session will stay signed in.'
                    }}
                </p>
                <InputError
                    role="alert"
                    :message="form.errors.session ?? form.errors.scope"
                />
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        autofocus
                        :disabled="form.processing"
                        @click="dialog?.close()"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="form.processing"
                    >
                        Sign out
                    </Button>
                </div>
            </form>
        </dialog>
    </section>
</template>
