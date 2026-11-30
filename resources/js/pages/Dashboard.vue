<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import {
    ChevronRight,
    FileText,
    Home,
    Moon,
    Plus,
    Settings,
    ShieldCheck,
    Sun,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import InputError from '@/components/InputError.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes';
import { show, store } from '@/routes/documents';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

defineProps<{
    memberName: string;
    plan: 'Normal' | 'Plus';
    documentLimit: number | null;
    documents: {
        data: { id: string; title: string }[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
}>();

const { resolvedAppearance, updateAppearance } = useAppearance();
const links = [
    { label: 'Overview', href: dashboard(), icon: Home },
    { label: 'Settings', href: editProfile(), icon: Settings },
    { label: 'Security', href: editSecurity(), icon: ShieldCheck },
];
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="studio-theme grid min-h-dvh grid-cols-[3.625rem_minmax(0,1fr)] bg-background text-foreground lg:grid-cols-[15.375rem_minmax(0,1fr)]"
    >
        <aside
            class="sticky top-0 flex h-dvh flex-col items-center gap-7 border-r bg-card px-1.5 py-3 lg:items-stretch lg:px-4 lg:py-4"
            aria-label="Workspace sidebar"
        >
            <Link
                :href="dashboard()"
                aria-label="Resume Studio overview"
                class="flex min-h-11 items-center justify-center rounded-md focus-visible:outline-2 focus-visible:outline-ring lg:justify-start lg:px-2"
            >
                <AppLogo compact-on-mobile />
            </Link>

            <nav aria-label="Workspace" class="grid w-full gap-1">
                <Link
                    v-for="item in links"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="
                        item.label === 'Overview' ? 'page' : undefined
                    "
                    :title="item.label"
                    class="flex min-h-11 items-center justify-center gap-3 rounded-md text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring aria-[current=page]:bg-accent aria-[current=page]:text-accent-foreground lg:justify-start lg:px-3"
                >
                    <component
                        :is="item.icon"
                        class="size-[18px] shrink-0"
                        aria-hidden="true"
                    />
                    <span class="sr-only lg:not-sr-only">{{ item.label }}</span>
                </Link>
            </nav>

            <button
                type="button"
                :aria-label="
                    resolvedAppearance === 'dark'
                        ? 'Switch to light mode'
                        : 'Switch to dark mode'
                "
                class="mt-auto flex min-h-11 w-full items-center justify-center gap-3 rounded-md text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring lg:justify-start lg:px-3"
                @click="
                    updateAppearance(
                        resolvedAppearance === 'dark' ? 'light' : 'dark',
                    )
                "
            >
                <component
                    :is="resolvedAppearance === 'dark' ? Sun : Moon"
                    class="size-[18px]"
                    aria-hidden="true"
                />
                <span class="hidden lg:inline">{{
                    resolvedAppearance === 'dark' ? 'Light mode' : 'Dark mode'
                }}</span>
            </button>
        </aside>

        <div class="min-w-0">
            <header
                class="flex min-h-14 items-center justify-between gap-2 border-b bg-card px-4 lg:px-8"
            >
                <div
                    class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground sm:text-sm"
                >
                    <span>Workspace</span>
                    <ChevronRight class="size-3 shrink-0" aria-hidden="true" />
                    <span class="font-semibold text-foreground">Overview</span>
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            aria-label="Account menu"
                            class="grid size-11 shrink-0 place-items-center rounded-full focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <span
                                class="grid size-8 place-items-center rounded-full bg-accent text-xs font-semibold text-accent-foreground"
                                >{{ getInitials(memberName) }}</span
                            >
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <UserMenuContent :user="$page.props.auth.user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </header>

            <main
                class="mx-auto max-w-screen-2xl space-y-7 px-4 py-7 lg:space-y-8 lg:px-9 lg:py-8"
            >
                <h1
                    class="studio-title font-semibold tracking-tight wrap-anywhere"
                >
                    {{ memberName }}’s workspace
                </h1>

                <section
                    class="flex items-start gap-3 rounded-lg border bg-accent p-4 text-accent-foreground"
                    aria-label="Membership"
                >
                    <div
                        class="grid size-9 shrink-0 place-items-center rounded-lg bg-card"
                    >
                        <FileText class="size-[18px]" aria-hidden="true" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <h2 class="text-sm font-semibold">
                            {{ plan }} membership
                        </h2>
                        <p
                            v-if="documentLimit !== null && documents"
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ documents.total }} of {{ documentLimit }} saved
                            documents
                        </p>
                    </div>
                </section>

                <Form
                    v-if="documents"
                    v-bind="store.form()"
                    v-slot="{ errors, processing, recentlySuccessful }"
                    aria-labelledby="create-document"
                    reset-on-success
                    class="space-y-3 rounded-lg border bg-card p-5 lg:p-6"
                >
                    <h2 id="create-document" class="font-semibold">
                        Create a résumé draft
                    </h2>
                    <div
                        class="flex flex-col items-start gap-3 sm:flex-row sm:items-end"
                    >
                        <div class="grid w-full max-w-lg gap-2">
                            <Label for="document-title">Draft title</Label>
                            <Input
                                id="document-title"
                                name="title"
                                required
                                maxlength="120"
                                placeholder="e.g. Operations résumé"
                                class="h-12"
                                :aria-invalid="Boolean(errors.title)"
                                :aria-describedby="
                                    errors.title
                                        ? 'draft-title-error'
                                        : undefined
                                "
                            />
                        </div>
                        <Button
                            type="submit"
                            class="h-12 shrink-0"
                            :disabled="processing"
                        >
                            <Plus aria-hidden="true" /> Create document
                        </Button>
                    </div>
                    <InputError
                        id="draft-title-error"
                        role="alert"
                        :message="errors.title"
                    />
                    <InputError role="alert" :message="errors.quota" />
                    <p
                        v-if="recentlySuccessful"
                        role="status"
                        class="text-sm text-accent-foreground"
                    >
                        Draft created.
                    </p>
                </Form>

                <section v-if="documents" aria-labelledby="recent-documents">
                    <h2
                        id="recent-documents"
                        class="mb-3 text-base font-semibold"
                    >
                        Recent documents
                    </h2>
                    <ul
                        v-if="documents.data.length"
                        class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <li
                            v-for="document in documents.data"
                            :key="document.id"
                            class="min-w-0"
                        >
                            <Link
                                :href="show(document.id)"
                                class="flex h-full min-w-0 items-start gap-3 rounded-lg border bg-card p-4 hover:border-ring focus-visible:outline-2 focus-visible:outline-ring"
                            >
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground"
                                    ><FileText
                                        class="size-4"
                                        aria-hidden="true"
                                /></span>
                                <span class="min-w-0 space-y-1">
                                    <span
                                        class="block text-sm font-semibold wrap-anywhere"
                                        >{{ document.title }}</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >Private draft</span
                                    >
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <div
                        v-else
                        class="space-y-1 rounded-lg border bg-card p-5 lg:p-6"
                    >
                        <p class="text-sm font-semibold">No documents yet</p>
                        <p
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            Create a résumé draft to start your document list.
                        </p>
                    </div>
                    <nav
                        v-if="
                            documents.prev_page_url || documents.next_page_url
                        "
                        aria-label="Recent document pages"
                        class="mt-4 flex gap-4 text-sm"
                    >
                        <Link
                            v-if="documents.prev_page_url"
                            :href="documents.prev_page_url"
                            class="underline underline-offset-4"
                            >Previous</Link
                        >
                        <Link
                            v-if="documents.next_page_url"
                            :href="documents.next_page_url"
                            class="underline underline-offset-4"
                            >Next</Link
                        >
                    </nav>
                </section>
            </main>
        </div>
    </div>
</template>
