<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ChevronRight,
    FileText,
    FileUp,
    Home,
    Moon,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    Settings,
    ShieldCheck,
    Sun,
} from '@lucide/vue';
import { useMediaQuery, useStorage } from '@vueuse/core';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import DocumentDraftDialog from '@/components/DocumentDraftDialog.vue';
import DocumentImportDialog from '@/components/DocumentImportDialog.vue';
import DeveloperModeSelect from '@/components/DeveloperModeSelect.vue';
import type { DeveloperMode } from '@/components/DeveloperModeSelect.vue';
import InputError from '@/components/InputError.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { dashboard } from '@/routes';
import { show as developerConsole } from '@/routes/developer';
import { lifecycle, show } from '@/routes/documents';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { cvVariantLabels } from '@/types/cv';
import type { CvVariant } from '@/types/cv';

type Draft = {
    id: string;
    title: string;
    type: 'resume' | 'cv';
    cvVariant: CvVariant | null;
    revision: number;
    recoveryEndsAt: string | null;
    canRestore: boolean;
};

defineProps<{
    memberName: string;
    plan: 'Normal' | 'Plus';
    documentLimit: number | null;
    websiteLimit: number;
    websiteLength: number;
    websiteLabelLength: number;
    companyAddressLength: number;
    savedDocumentCount: number | null;
    documentView: 'active' | 'archive' | 'trash';
    documentStatus?: string;
    recoveryDays: number;
    developerMode: DeveloperMode | null;
    developerEnrollment: boolean;
    documents: {
        data: Draft[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
}>();

const documentViews = [
    { id: 'active', label: 'Recent documents', empty: 'No documents yet' },
    { id: 'archive', label: 'Archive', empty: 'No archived drafts' },
    { id: 'trash', label: 'Trash', empty: 'Trash is empty' },
] as const;
const viewLabel = Object.fromEntries(
    documentViews.map((view) => [view.id, view.label]),
);
const emptyLabel = Object.fromEntries(
    documentViews.map((view) => [view.id, view.empty]),
);
const dateFormat = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeZone: 'Asia/Manila',
});
const trashDialog = useTemplateRef<HTMLDialogElement>('trash-dialog');
const draftDialog = useTemplateRef('draft-dialog');
const importDialog = useTemplateRef('import-dialog');
const importDropActive = ref(false);
const documentsHeading =
    useTemplateRef<HTMLHeadingElement>('documents-heading');
const trashTarget = ref<Draft | null>(null);
const actionForm = useForm<{
    action: 'archive' | 'trash' | 'restore';
    revision: number;
}>({
    action: 'archive',
    revision: 0,
});

function changeState(draft: Draft, action: 'archive' | 'trash' | 'restore') {
    actionForm.clearErrors();
    actionForm.action = action;
    actionForm.revision = draft.revision;
    actionForm.patch(lifecycle.url(draft.id), {
        preserveScroll: true,
        onSuccess: async () => {
            trashDialog.value?.close();
            await nextTick();
            documentsHeading.value?.focus();
        },
    });
}

function confirmTrash(draft: Draft) {
    actionForm.clearErrors();
    trashTarget.value = draft;
    trashDialog.value?.showModal();
}

const { resolvedAppearance, updateAppearance } = useAppearance();
const wideWorkspace = useMediaQuery('(min-width: 1024px)');
const sidebarPreference = useStorage<'auto' | 'collapsed' | 'expanded'>(
    'resume-studio:sidebar',
    'auto',
);
const sidebarCollapsed = computed(() =>
    sidebarPreference.value === 'auto'
        ? !wideWorkspace.value
        : sidebarPreference.value === 'collapsed',
);
const links = [
    { label: 'Overview', href: dashboard(), icon: Home },
    { label: 'Settings', href: editProfile(), icon: Settings },
    { label: 'Security', href: editSecurity(), icon: ShieldCheck },
];
</script>

<template>
    <Head title="Dashboard" />

    <div
        class="studio-theme grid min-h-dvh bg-background text-foreground"
        :class="
            sidebarCollapsed
                ? 'grid-cols-[3.625rem_minmax(0,1fr)]'
                : 'grid-cols-[3.625rem_minmax(0,1fr)] lg:grid-cols-[15.375rem_minmax(0,1fr)]'
        "
    >
        <aside
            class="sticky top-0 z-20 flex h-dvh flex-col gap-4 overflow-x-hidden overflow-y-auto border-r bg-card px-1.5 py-3 lg:py-4"
            :class="
                sidebarCollapsed
                    ? 'w-[3.625rem]'
                    : 'w-[15.375rem] shadow-sm lg:shadow-none'
            "
            aria-label="Workspace sidebar"
        >
            <Link
                :href="dashboard()"
                aria-label="Resume Studio overview"
                class="flex h-11 shrink-0 items-center rounded-md pl-1.5 focus-visible:outline-2 focus-visible:outline-ring"
            >
                <AppLogo :compact="sidebarCollapsed" />
            </Link>

            <button
                type="button"
                aria-controls="workspace-navigation"
                :aria-expanded="!sidebarCollapsed"
                :aria-label="
                    sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'
                "
                :title="
                    sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'
                "
                class="flex h-11 w-full shrink-0 items-center gap-3 rounded-md pl-3 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring"
                @click="
                    sidebarPreference = sidebarCollapsed
                        ? 'expanded'
                        : 'collapsed'
                "
            >
                <component
                    :is="sidebarCollapsed ? PanelLeftOpen : PanelLeftClose"
                    class="size-[18px] shrink-0"
                    aria-hidden="true"
                />
                <span v-if="!sidebarCollapsed" class="truncate"
                    >Collapse sidebar</span
                >
            </button>

            <nav
                id="workspace-navigation"
                aria-label="Workspace"
                class="grid w-full shrink-0 gap-1"
            >
                <Link
                    v-for="item in links"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="
                        item.label === 'Overview' ? 'page' : undefined
                    "
                    :title="item.label"
                    class="flex h-11 items-center gap-3 rounded-md pl-3 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring aria-[current=page]:bg-accent aria-[current=page]:text-accent-foreground"
                >
                    <component
                        :is="item.icon"
                        class="size-[18px] shrink-0"
                        aria-hidden="true"
                    />
                    <span :class="sidebarCollapsed ? 'sr-only' : 'truncate'">{{
                        item.label
                    }}</span>
                </Link>
            </nav>

            <button
                type="button"
                :aria-label="
                    resolvedAppearance === 'dark'
                        ? 'Switch to light mode'
                        : 'Switch to dark mode'
                "
                class="mt-auto flex h-11 w-full shrink-0 items-center gap-3 rounded-md pl-3 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring"
                @click="
                    updateAppearance(
                        resolvedAppearance === 'dark' ? 'light' : 'dark',
                    )
                "
            >
                <component
                    :is="resolvedAppearance === 'dark' ? Sun : Moon"
                    class="size-[18px] shrink-0"
                    aria-hidden="true"
                />
                <span v-if="!sidebarCollapsed" class="truncate">{{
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
                            {{ savedDocumentCount }} of
                            {{ documentLimit }} saved documents
                        </p>
                    </div>
                </section>

                <section
                    v-if="documents && documentView === 'active'"
                    aria-labelledby="create-document"
                    class="grid gap-4 rounded-lg border bg-card p-5 sm:grid-cols-[1fr_auto] sm:items-center lg:p-6"
                >
                    <div class="min-w-0 space-y-3">
                        <h2 id="create-document" class="font-semibold">
                            Create a résumé or CV
                        </h2>
                        <div class="flex flex-wrap gap-3">
                            <Button
                                type="button"
                                class="min-h-11"
                                @click="draftDialog?.open('resume')"
                            >
                                <Plus aria-hidden="true" /> Create résumé
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                @click="draftDialog?.open('cv')"
                            >
                                <Plus aria-hidden="true" /> Create CV
                            </Button>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-16 items-center gap-3 rounded-md border border-dashed px-4 py-2 text-left hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring"
                        :class="
                            importDropActive
                                ? 'border-primary bg-accent'
                                : 'border-input'
                        "
                        aria-label="Import document"
                        aria-describedby="quick-import-hint"
                        @click="importDialog?.open()"
                        @dragover.prevent="importDropActive = true"
                        @dragleave="importDropActive = false"
                        @drop.prevent="
                            importDropActive = false;
                            importDialog?.open($event.dataTransfer?.files);
                        "
                    >
                        <FileUp class="size-5 shrink-0" aria-hidden="true" />
                        <span>
                            <span class="block text-sm font-medium"
                                >Import document</span
                            >
                            <span
                                id="quick-import-hint"
                                class="block text-xs text-muted-foreground"
                                >Drop a PDF or Markdown file here</span
                            >
                        </span>
                    </button>
                    <DocumentDraftDialog ref="draft-dialog" />
                    <DocumentImportDialog
                        ref="import-dialog"
                        :website-limit="websiteLimit"
                        :website-length="websiteLength"
                        :website-label-length="websiteLabelLength"
                        :company-address-length="companyAddressLength"
                    />
                </section>
                <section
                    v-if="developerMode || developerEnrollment"
                    aria-label="Developer workspace"
                    class="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-4"
                >
                    <template v-if="developerMode">
                        <Link
                            v-if="developerMode === 'developer'"
                            :href="developerConsole()"
                            class="text-sm font-medium underline"
                            >Developer Console</Link
                        >
                        <DeveloperModeSelect :mode="developerMode" />
                    </template>
                    <p v-else class="text-sm">
                        To activate Developer access, enroll an authenticator in
                        <Link :href="editSecurity()" class="underline"
                            >Security settings</Link
                        >, then sign out and sign back in using it.
                    </p>
                </section>

                <section v-if="documents" aria-labelledby="recent-documents">
                    <nav
                        aria-label="Document views"
                        class="mb-4 flex flex-wrap gap-2"
                    >
                        <Link
                            v-for="view in documentViews"
                            :key="view.id"
                            :href="
                                dashboard({
                                    query:
                                        view.id === 'active'
                                            ? {}
                                            : { view: view.id },
                                })
                            "
                            :aria-current="
                                documentView === view.id ? 'page' : undefined
                            "
                            class="rounded-md px-3 py-2 text-sm font-medium hover:bg-muted aria-[current=page]:bg-accent aria-[current=page]:text-accent-foreground"
                            >{{ view.label }}</Link
                        >
                    </nav>
                    <p
                        v-if="documentStatus"
                        role="status"
                        class="mb-3 text-sm text-accent-foreground"
                    >
                        {{ documentStatus }}
                    </p>
                    <InputError
                        v-if="!trashTarget"
                        role="alert"
                        class="mb-3"
                        :message="Object.values(actionForm.errors)[0]"
                    />
                    <h2
                        id="recent-documents"
                        ref="documents-heading"
                        tabindex="-1"
                        class="mb-3 text-base font-semibold"
                    >
                        {{ viewLabel[documentView] }}
                    </h2>
                    <ul
                        v-if="documents.data.length"
                        class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <li
                            v-for="document in documents.data"
                            :key="document.id"
                            class="min-w-0 rounded-lg border bg-card"
                        >
                            <Link
                                v-if="documentView === 'active'"
                                :href="show(document.id)"
                                class="flex min-w-0 items-start gap-3 rounded-t-lg p-4 hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring"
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
                                        >{{
                                            document.cvVariant
                                                ? cvVariantLabels[
                                                      document.cvVariant
                                                  ]
                                                : 'Private draft'
                                        }}</span
                                    >
                                </span>
                            </Link>
                            <div v-else class="space-y-1 p-4">
                                <p class="text-sm font-semibold wrap-anywhere">
                                    {{ document.title }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        document.type === 'cv' ? 'CV' : 'Résumé'
                                    }}
                                </p>
                                <p
                                    v-if="document.recoveryEndsAt"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        document.canRestore
                                            ? 'Recover by'
                                            : 'Recovery ended'
                                    }}
                                    {{
                                        dateFormat.format(
                                            new Date(document.recoveryEndsAt),
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-2 border-t px-3 py-2"
                            >
                                <Button
                                    v-if="documentView === 'active'"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="actionForm.processing"
                                    :aria-label="`Archive ${document.title}`"
                                    @click="changeState(document, 'archive')"
                                    >Archive</Button
                                >
                                <Button
                                    v-else-if="document.canRestore"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="actionForm.processing"
                                    :aria-label="`Restore ${document.title}`"
                                    @click="changeState(document, 'restore')"
                                    >Restore</Button
                                >
                                <Button
                                    v-if="documentView !== 'trash'"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    :disabled="actionForm.processing"
                                    :aria-label="`Move ${document.title} to Trash`"
                                    @click="confirmTrash(document)"
                                    >Move to Trash</Button
                                >
                            </div>
                        </li>
                    </ul>
                    <div
                        v-else
                        class="space-y-1 rounded-lg border bg-card p-5 lg:p-6"
                    >
                        <p class="text-sm font-semibold">
                            {{ emptyLabel[documentView] }}
                        </p>
                        <p
                            v-if="documentView === 'active'"
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            Create a résumé or CV to start your document list.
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
                <dialog
                    ref="trash-dialog"
                    aria-labelledby="trash-title"
                    aria-describedby="trash-note"
                    class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
                    @cancel="actionForm.processing && $event.preventDefault()"
                    @close="trashTarget = null"
                >
                    <form
                        class="space-y-4"
                        @submit.prevent="
                            trashTarget && changeState(trashTarget, 'trash')
                        "
                    >
                        <h2 id="trash-title" class="text-lg font-semibold">
                            Move draft to Trash?
                        </h2>
                        <p
                            id="trash-note"
                            class="text-sm text-muted-foreground"
                        >
                            You can restore this draft for
                            {{ recoveryDays }} days. Moving it to Trash revokes
                            its public link.
                        </p>
                        <InputError
                            role="alert"
                            :message="
                                actionForm.errors.revision ||
                                actionForm.errors.action
                            "
                        />
                        <div class="flex flex-wrap justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                autofocus
                                :disabled="actionForm.processing"
                                @click="trashDialog?.close()"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="actionForm.processing"
                                >Move to Trash</Button
                            >
                        </div>
                    </form>
                </dialog>
            </main>
        </div>
    </div>
</template>
