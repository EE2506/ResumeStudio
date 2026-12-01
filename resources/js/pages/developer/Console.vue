<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';
import DeveloperModeSelect from '@/components/DeveloperModeSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { account, membership, show } from '@/routes/developer';

type Member = {
    id: string;
    name: string;
    email: string;
    suspended: boolean;
    joined: string | null;
    plus: boolean;
    expires: string | null;
};
const props = defineProps<{
    stats: Record<string, number>;
    search: string;
    users: {
        data: Member[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const query = ref(props.search);
const selected = ref<Member | null>(null);
const dialog = useTemplateRef<HTMLDialogElement>('member-dialog');
const plan = useForm({ plan: 'normal', expires: '', search: props.search });
const status = useForm({ status: 'active', search: props.search });

function open(member: Member) {
    selected.value = member;
    plan.resetAndClearErrors();
    status.resetAndClearErrors();
    plan.plan = member.plus ? 'plus' : 'normal';
    plan.expires = member.plus ? (member.expires ?? '') : '';
    plan.search = props.search;
    status.status = member.suspended ? 'suspended' : 'active';
    status.search = props.search;
    dialog.value?.showModal();
}
</script>

<template>
    <Head title="Developer Console" />
    <main class="studio-theme min-h-dvh bg-background text-foreground">
        <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-8">
            <header
                class="flex flex-wrap items-start justify-between gap-4 border-b pb-4"
            >
                <div class="space-y-2">
                    <Link
                        :href="dashboard()"
                        class="text-sm text-accent-foreground underline"
                        >Back to workspace</Link
                    >
                    <h1 class="text-2xl font-semibold">Developer Console</h1>
                </div>
                <DeveloperModeSelect mode="developer" />
            </header>
            <section aria-labelledby="analytics-heading" class="space-y-3">
                <h2 id="analytics-heading" class="text-lg font-semibold">
                    Platform analytics
                </h2>
                <dl
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-5"
                >
                    <div
                        v-for="(value, label) in stats"
                        :key="label"
                        class="rounded-lg border bg-card p-3"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ label }}
                        </dt>
                        <dd class="mt-1 text-xl font-semibold tabular-nums">
                            {{ value.toLocaleString() }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section aria-labelledby="members-heading" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="members-heading" class="text-lg font-semibold">
                        User management
                    </h2>
                    <form
                        class="flex gap-2"
                        @submit.prevent="
                            router.get(
                                show.url(),
                                query.trim() ? { search: query.trim() } : {},
                                { preserveState: true },
                            )
                        "
                    >
                        <Input
                            v-model="query"
                            type="search"
                            aria-label="Search users"
                            placeholder="Search names or emails"
                            maxlength="120"
                        />
                        <Button type="submit" variant="outline">Search</Button>
                    </form>
                </div>
                <p
                    v-if="!users.data.length"
                    class="text-sm text-muted-foreground"
                >
                    No members match this search.
                </p>
                <ul v-else class="divide-y rounded-lg border bg-card">
                    <li
                        v-for="member in users.data"
                        :key="member.id"
                        class="flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="font-medium wrap-anywhere">
                                {{ member.name }}
                            </p>
                            <p
                                class="text-sm wrap-anywhere text-muted-foreground"
                            >
                                {{ member.email }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ member.plus ? 'Plus' : 'Normal' }} ·
                                {{ member.suspended ? 'Suspended' : 'Active'
                                }}<template
                                    v-if="member.plus && member.expires"
                                >
                                    · Ends {{ member.expires }}</template
                                >
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :aria-label="`Manage ${member.email}`"
                            @click="open(member)"
                            >Manage</Button
                        >
                    </li>
                </ul>
                <nav
                    v-if="users.prev_page_url || users.next_page_url"
                    aria-label="User pages"
                    class="flex gap-3 text-sm"
                >
                    <Link
                        v-if="users.prev_page_url"
                        :href="users.prev_page_url"
                        class="underline"
                        >Previous</Link
                    >
                    <Link
                        v-if="users.next_page_url"
                        :href="users.next_page_url"
                        class="underline"
                        >Next</Link
                    >
                </nav>
            </section>
        </div>
        <dialog
            ref="member-dialog"
            aria-labelledby="member-dialog-title"
            class="m-auto w-[calc(100%-2rem)] max-w-md rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
        >
            <div v-if="selected" class="space-y-4">
                <div class="flex items-start justify-between gap-2">
                    <h2
                        id="member-dialog-title"
                        class="font-semibold wrap-anywhere"
                    >
                        Manage {{ selected.name }}
                    </h2>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        autofocus
                        @click="dialog?.close()"
                        >Close</Button
                    >
                </div>
                <form
                    class="space-y-2"
                    @submit.prevent="
                        plan.patch(membership.url(selected.id), {
                            preserveScroll: true,
                            onSuccess: () => dialog?.close(),
                        })
                    "
                >
                    <label class="grid gap-1 text-sm"
                        >Membership
                        <select
                            v-model="plan.plan"
                            class="h-10 rounded-md border bg-card px-2"
                        >
                            <option value="normal">Normal</option>
                            <option value="plus">Plus</option>
                        </select>
                    </label>
                    <label
                        v-if="plan.plan === 'plus'"
                        class="grid gap-1 text-sm"
                        >Last day of Plus access (optional, Philippine time)
                        <Input v-model="plan.expires" type="date" />
                    </label>
                    <InputError
                        :message="plan.errors.plan || plan.errors.expires"
                    />
                    <Button
                        type="submit"
                        :disabled="plan.processing || status.processing"
                        >Save membership</Button
                    >
                </form>
                <form
                    class="space-y-2 border-t pt-3"
                    @submit.prevent="
                        status.patch(account.url(selected.id), {
                            preserveScroll: true,
                            onSuccess: () => dialog?.close(),
                        })
                    "
                >
                    <label class="grid gap-1 text-sm"
                        >Account status
                        <select
                            v-model="status.status"
                            class="h-10 rounded-md border bg-card px-2"
                        >
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </label>
                    <p
                        v-if="status.status === 'suspended'"
                        class="text-xs text-muted-foreground"
                    >
                        Suspension signs this member out and pauses their public
                        links.
                    </p>
                    <InputError :message="status.errors.status" />
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="
                            status.processing ||
                            plan.processing ||
                            status.status ===
                                (selected.suspended ? 'suspended' : 'active')
                        "
                        >Save account status</Button
                    >
                </form>
            </div>
        </dialog>
    </main>
</template>
