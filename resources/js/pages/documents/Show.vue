<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, LayoutDashboard, Lock, Plus, Trash2 } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import CvEntriesEditor from '@/components/CvEntriesEditor.vue';
import CvFields from '@/components/CvFields.vue';
import CvLayoutEditor from '@/components/CvLayoutEditor.vue';
import CvPreview from '@/components/CvPreview.vue';
import DocumentDraftDialog from '@/components/DocumentDraftDialog.vue';
import DocumentHealthDialog from '@/components/DocumentHealthDialog.vue';
import InputError from '@/components/InputError.vue';
import ProfessionalProfileDialog from '@/components/ProfessionalProfileDialog.vue';
import WebsiteLinksField from '@/components/WebsiteLinksField.vue';
import type { ProfileChoice } from '@/components/ProfessionalProfileDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { createDraftCipher } from '@/lib/draftRecovery';
import { dashboard } from '@/routes';
import {
    pdf,
    publish,
    restore,
    show,
    unpublish,
    update,
} from '@/routes/documents';
import { cvEntries, cvHeading, cvVariantLabels } from '@/types/cv';
import type {
    CvDraft,
    CvFields as CvFieldDefinitions,
    CvGroups,
    CvVariant,
} from '@/types/cv';

type Contact = {
    name: string;
    email: string;
    phone: string;
    location: string;
    websites: string[];
    website_labels: string[];
};

type WorkExperience = {
    id: string;
    title: string;
    company: string;
    company_address?: string;
    start_date: string;
    end_date: string;
    current: boolean;
    achievements: string;
    hidden?: boolean;
};

type CustomSection = {
    id: string;
    title: string;
    body: string;
    hidden?: boolean;
};
type ShareContact = 'location' | 'email' | 'phone' | 'website';

const props = defineProps<{
    id: string;
    title: string;
    type: 'resume' | 'cv';
    cvVariant: CvVariant | null;
    pageNumbers: boolean | null;
    hasSavedContent: boolean;
    revision: number;
    recoveryKey: string;
    template: string;
    templates: Record<string, string>;
    basics: Contact;
    websiteLimit: number;
    websiteLength: number;
    websiteLabelLength: number;
    summary: string;
    summaryHidden: boolean;
    experience: WorkExperience[];
    experienceLimit: number;
    companyAddressLength: number;
    skills: string;
    skillLimit: number;
    skillTextLimit: number;
    customSections: CustomSection[];
    customSectionLimit: number;
    cv: CvDraft | null;
    cvFields: CvFieldDefinitions | null;
    cvGroups: CvGroups | null;
    retainedHidden: string[];
    professionalProfile: {
        revision: number;
        sections: Record<string, { hidden: boolean; data: unknown }>;
    };
    cvEntryLimit: number;
    versions: { revision: number; saved_at: string }[];
    share: {
        path: string;
        contactFields: ShareContact[];
        allowPdf: boolean;
        revision: number;
    } | null;
}>();

const documentKind = computed(() => (props.type === 'cv' ? 'CV' : 'résumé'));
const documentCaption = computed(() => (props.type === 'cv' ? 'CV' : 'Résumé'));

const fields = [
    {
        key: 'name',
        label: 'Full name',
        type: 'text',
        max: 120,
        autocomplete: 'name',
    },
    {
        key: 'location',
        label: 'Location',
        type: 'text',
        max: 120,
        autocomplete: 'address-level2',
    },
    {
        key: 'email',
        label: 'Email address',
        type: 'email',
        max: 254,
        autocomplete: 'email',
    },
    {
        key: 'phone',
        label: 'Phone number',
        type: 'tel',
        max: 40,
        autocomplete: 'tel',
    },
] as const;

const roleFields = [
    { key: 'title', label: 'Job title', type: 'text', required: true },
    { key: 'company', label: 'Company', type: 'text', required: true },
    {
        key: 'company_address',
        label: 'Company address (optional)',
        type: 'text',
        required: false,
    },
    { key: 'start_date', label: 'Start month', type: 'month', required: false },
    { key: 'end_date', label: 'End month', type: 'month', required: false },
] as const;

function savedDraft() {
    return {
        basics: {
            ...props.basics,
            websites: [...props.basics.websites],
            website_labels: [...props.basics.website_labels],
        },
        summary: props.summary,
        summary_hidden: props.summaryHidden,
        page_numbers: props.pageNumbers,
        revision: props.revision,
        template: props.template,
        experience: props.experience.map((role) => ({ ...role })),
        skills: props.skills,
        custom_sections: props.customSections.map((section) => ({
            ...section,
        })),
        cv: props.cv ? (JSON.parse(JSON.stringify(props.cv)) as CvDraft) : null,
    };
}

const form = useForm(savedDraft());
type DraftData = ReturnType<typeof savedDraft>;
const recoveryStorageKey = `resume-studio:pending:${props.id}`;
const editor = useTemplateRef<HTMLFormElement>('editor');
const recovery = ref<DraftData | null>(null);
const readingRecovery = ref(true);
const olderRecoveryRevision = ref<number | null>(null);
const recoveredFromOlderVersion = computed(
    () => olderRecoveryRevision.value !== null,
);
let recoveryCipher: Awaited<ReturnType<typeof createDraftCipher>> = null;
let recoveryWrite = 0;
const saveMessage = ref('');
const savingDraft = ref(false);
const editingLocked = computed(
    () =>
        readingRecovery.value ||
        Boolean(recovery.value) ||
        (form.processing && !savingDraft.value),
);
let saveTimer: number | undefined;
let recoveryTimer: number | undefined;
const leaveDialog = useTemplateRef<HTMLDialogElement>('leave-dialog');
const exportDialog = useTemplateRef<HTMLDialogElement>('export-dialog');
const versionDialog = useTemplateRef<HTMLDialogElement>('version-dialog');
const shareDialog = useTemplateRef<HTMLDialogElement>('share-dialog');
const conversionDialog = useTemplateRef('conversion-dialog');
const healthDialog = useTemplateRef('document-health-dialog');
const professionalProfileDialog = useTemplateRef('professional-profile-dialog');
const conversionKind = computed(() => (props.type === 'cv' ? 'resume' : 'cv'));
const shareInput = useTemplateRef<HTMLInputElement>('share-input');
const shareMessage = ref('');
const confirmingRevoke = ref(false);
const shareForm = useForm<{
    revision: number;
    contact_fields: ShareContact[];
    allow_pdf: boolean;
}>({
    revision: props.revision,
    contact_fields: [],
    allow_pdf: false,
});
const shareContactLabels: Record<ShareContact, string> = {
    location: 'Location',
    email: 'Email address',
    phone: 'Phone number',
    website: 'Website links',
};
const shareUrl = computed(() =>
    props.share && typeof window !== 'undefined'
        ? new URL(props.share.path, window.location.origin).href
        : '',
);
const paper = ref<'a4' | 'letter'>('a4');
const showSavedPages = ref(false);
const CvPagePreview = defineAsyncComponent(
    () => import('@/components/CvPagePreview.vue'),
);
const selectedVersion = ref<number | null>(null);
const savedTimeFormat = new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Manila',
});
const contactDetails = computed(() => [
    ...fields
        .filter(({ key }) => key !== 'name')
        .map(({ key }) => form.basics[key].trim())
        .filter(Boolean)
        .map((text) => ({ text, url: '' })),
    ...form.basics.websites
        .map((link, index) => {
            const url = link.trim();
            return {
                text: form.basics.website_labels[index]?.trim() || url,
                url,
            };
        })
        .filter(({ url }) => /^https?:\/\/[^\s]+$/i.test(url)),
]);

function updateWebsites(links: string[], labels: string[]) {
    form.basics.websites = links;
    form.basics.website_labels = labels;
    form.clearErrors(
        'basics.websites',
        'basics.website_labels',
        ...Object.keys(form.errors).filter(
            (key): key is `basics.${'websites' | 'website_labels'}.${number}` =>
                key.startsWith('basics.websites.') ||
                key.startsWith('basics.website_labels.'),
        ),
    );
}

const previewSkills = computed(() =>
    (!form.cv && props.retainedHidden.includes('skills') ? '' : form.skills)
        .split(/\r\n|[\n\r\v\f\u0085\u2028\u2029]/)
        .map((line) => line.trim())
        .filter(Boolean),
);
const railSkills = computed(() => {
    if (!['modern-two-column', 'editorial-serif'].includes(form.template)) {
        return [];
    }
    let characters = 0;
    return previewSkills.value.slice(0, 4).filter((skill) => {
        characters += Array.from(skill).length;
        return characters <= 128;
    });
});
const previewSections = computed(() =>
    (!form.cv && props.retainedHidden.includes('custom_sections')
        ? []
        : form.custom_sections
    ).filter(
        (section) =>
            !section.hidden && (section.title.trim() || section.body.trim()),
    ),
);

const monthFormat = new Intl.DateTimeFormat('en-PH', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatMonth(month: string) {
    return /^\d{4}-(0[1-9]|1[0-2])$/.test(month)
        ? monthFormat.format(new Date(`${month}-01T00:00:00Z`))
        : '';
}

const previewExperience = computed(() =>
    (!form.cv && props.retainedHidden.includes('experience')
        ? []
        : form.experience
    )
        .filter((role) => !role.hidden)
        .map((role) => ({
            ...role,
            title: role.title.trim(),
            company: role.company.trim(),
            company_address: role.company_address?.trim() ?? '',
            period: [
                formatMonth(role.start_date),
                role.current ? 'Present' : formatMonth(role.end_date),
            ]
                .filter(Boolean)
                .join(' – '),
            bullets: role.achievements
                .split(/\r?\n/)
                .map((line) => line.trim())
                .filter(Boolean),
        }))
        .filter(
            (role) =>
                role.title ||
                role.company ||
                role.period ||
                role.bullets.length,
        ),
);

async function addRole(source?: WorkExperience) {
    const id = window.crypto.randomUUID();
    form.experience.push({
        title: '',
        company: '',
        company_address: '',
        start_date: '',
        end_date: '',
        current: false,
        achievements: '',
        ...source,
        id,
    });
    await nextTick();
    document.getElementById(`experience-${id}-title`)?.focus();
}

const sharedProfileGroups = {
    basics: ['Personal Information', ''],
    profile: ['Professional Profile', ''],
    experience: ['Experience', ''],
    skills: ['Skills', ''],
    custom_sections: ['Custom Sections', ''],
} satisfies CvGroups;
const profileSections = computed(() =>
    Object.entries(props.cvGroups ?? sharedProfileGroups).map(
        ([id, [label]]) => ({
            id,
            label,
            saved: Object.hasOwn(props.professionalProfile.sections, id),
        }),
    ),
);

type ImportChoice = ProfileChoice & { apply: () => void };

const importChoices = computed(() => {
    const choices: ImportChoice[] = [];
    for (const { id, label: section } of profileSections.value) {
        const source = props.professionalProfile.sections[id];
        if (!source) continue;
        const add = (
            key: string,
            label: string,
            blocked: boolean,
            apply: () => void,
        ) => {
            choices.push({
                id: `${id}:${key}`,
                section,
                label,
                blocked,
                apply,
            });
        };
        if (id === 'basics') {
            const data = source.data as Partial<Contact>;
            const layout = form.cv?.layout.find((item) => item.key === id);
            const hiddenConflict =
                source.hidden &&
                (!layout ||
                    (!layout.hidden &&
                        (fields.some(({ key }) =>
                            Boolean(form.basics[key].trim()),
                        ) ||
                            form.basics.websites.some(Boolean))));
            for (const { key, label } of fields) {
                const value = data[key];
                if (!value) continue;
                const blocked =
                    Boolean(form.basics[key].trim()) || hiddenConflict;
                add(key, `${label}: ${value}`, blocked, () => {
                    form.basics[key] = value;
                    if (source.hidden && layout) layout.hidden = true;
                });
            }
            const missing =
                data.websites
                    ?.map((url, index) => ({
                        url,
                        label: data.website_labels?.[index] ?? '',
                    }))
                    .filter(({ url }) => !form.basics.websites.includes(url)) ??
                [];
            if (missing.length) {
                const available =
                    props.websiteLimit - form.basics.websites.length;
                add(
                    'websites',
                    `Website links: ${missing
                        .slice(0, Math.max(1, available))
                        .map(({ label, url }) => label || url)
                        .join(', ')}`,
                    hiddenConflict || available <= 0,
                    () => {
                        const selected = missing.slice(0, available);
                        updateWebsites(
                            [
                                ...form.basics.websites,
                                ...selected.map(({ url }) => url),
                            ],
                            [
                                ...form.basics.website_labels,
                                ...selected.map(({ label }) => label),
                            ],
                        );
                        if (source.hidden && layout) layout.hidden = true;
                    },
                );
            }
        } else if (id === 'profile') {
            const data = source.data as Record<string, string | boolean>;
            const current = form.cv?.profile;
            const layout = form.cv?.layout.find(
                (item) => item.key === 'profile',
            );
            const occupied = Boolean(
                form.summary.trim() ||
                (current &&
                    Object.entries(current).some(
                        ([key, value]) => key !== 'hidden' && value,
                    )),
            );
            const effectiveHidden = current
                ? current.hidden || layout?.hidden
                : form.summary_hidden;
            const preserveVisibility =
                source.hidden && occupied && !effectiveHidden;
            if (typeof data.summary === 'string' && data.summary.trim()) {
                const value = data.summary;
                add(
                    'summary',
                    value,
                    Boolean(form.summary.trim()) || preserveVisibility,
                    () => {
                        form.summary = value;
                        if (source.hidden) {
                            if (current) current.hidden = true;
                            else form.summary_hidden = true;
                        }
                    },
                );
            }
            if (current && props.cvFields) {
                for (const [key, field] of Object.entries(
                    props.cvFields.profile,
                )) {
                    const value = data[key];
                    if (typeof value !== 'string' || !value.trim()) continue;
                    add(
                        key,
                        `${field.label}: ${value}`,
                        Boolean(current[key]) || preserveVisibility,
                        () => {
                            current[key] = value;
                            if (source.hidden) current.hidden = true;
                        },
                    );
                }
            }
        } else if (id === 'skills') {
            const current = form.skills
                .split(/\r?\n/)
                .map((line) => line.trim())
                .filter(Boolean);
            const layout = form.cv?.layout.find(
                (item) => item.key === 'skills',
            );
            let slots = props.skillLimit - current.length;
            for (const skill of new Set(source.data as string[])) {
                const blocked =
                    current.includes(skill) ||
                    slots <= 0 ||
                    (source.hidden &&
                        (!layout || (current.length > 0 && !layout.hidden)));
                if (!blocked) slots--;
                add(skill, skill, blocked, () => {
                    form.skills = [form.skills.trim(), skill]
                        .filter(Boolean)
                        .join('\n');
                    if (source.hidden && layout) layout.hidden = true;
                });
            }
        } else {
            const append = <T extends { id: string; hidden?: boolean }>(
                entries: T[],
                candidates: T[],
                limit: number,
                title: (entry: T) => string,
            ) => {
                let slots = limit - entries.length;
                for (const entry of candidates) {
                    const blocked =
                        entries.some((existing) => existing.id === entry.id) ||
                        slots <= 0;
                    if (!blocked) slots--;
                    add(entry.id, title(entry), blocked, () =>
                        entries.push({
                            ...entry,
                            hidden: source.hidden || Boolean(entry.hidden),
                        }),
                    );
                }
            };
            if (id === 'experience')
                append(
                    form.experience,
                    source.data as WorkExperience[],
                    props.experienceLimit,
                    (entry) => entry.title,
                );
            else if (id === 'custom_sections')
                append(
                    form.custom_sections,
                    source.data as CustomSection[],
                    props.customSectionLimit,
                    (entry) => entry.title,
                );
            else if (form.cv)
                append(
                    cvEntries(form.cv, id),
                    source.data as ReturnType<typeof cvEntries>,
                    props.cvEntryLimit,
                    (entry) => String(entry[cvHeading(id)]),
                );
        }
    }
    return choices;
});

function importProfile(ids: string[]) {
    for (const choice of importChoices.value) {
        if (!choice.blocked && ids.includes(choice.id)) choice.apply();
    }
}

async function removeRole(index: number) {
    form.experience.splice(index, 1);
    form.clearErrors(
        ...Object.keys(form.errors).filter(
            (key): key is `experience.${number}.${keyof WorkExperience}` =>
                key.startsWith('experience.'),
        ),
    );
    await nextTick();
    document.getElementById('add-experience-role')?.focus();
}

function loadSavedDraft() {
    clearRecovery();
    olderRecoveryRevision.value = null;
    saveMessage.value = '';
    form.defaults(savedDraft());
    form.resetAndClearErrors();
}

onMounted(async () => {
    try {
        recoveryCipher = await createDraftCipher(props.recoveryKey);
        const raw = window.sessionStorage.getItem(recoveryStorageKey);
        if (raw && recoveryCipher) {
            const pending = JSON.parse(
                await recoveryCipher.open(raw),
            ) as DraftData & { basics: { website?: string } };
            const { website, ...basics } = pending.basics;
            const websites = basics.websites ?? (website ? [website] : []);
            pending.basics = {
                ...basics,
                websites,
                website_labels: websites.map(
                    (_, index) => basics.website_labels?.[index] ?? '',
                ),
            };
            recovery.value = pending;
        }
    } catch {
        // A different login cannot decrypt an older session's copy.
        clearRecovery();
    } finally {
        readingRecovery.value = false;
    }
});

async function keepRecovery() {
    if (!form.isDirty || recovery.value || !recoveryCipher) {
        return;
    }
    const write = ++recoveryWrite;
    const data = {
        ...form.data(),
        revision: olderRecoveryRevision.value ?? form.revision,
    };
    try {
        const encrypted = await recoveryCipher.seal(JSON.stringify(data));
        if (write === recoveryWrite && form.isDirty) {
            window.sessionStorage.setItem(recoveryStorageKey, encrypted);
        }
    } catch {
        // A restricted browser can still save directly to the server.
    }
}

function clearRecovery() {
    recoveryWrite++;
    recovery.value = null;
    if (typeof window !== 'undefined') {
        window.clearTimeout(recoveryTimer);
        try {
            window.sessionStorage.removeItem(recoveryStorageKey);
        } catch {
            // Storage may be disabled.
        }
    }
}

function recoverDraft() {
    const pending = recovery.value;
    if (!pending) {
        return;
    }
    olderRecoveryRevision.value =
        pending.revision !== props.revision ? pending.revision : null;
    recovery.value = null;
    const cv = form.cv && pending.cv ? { ...form.cv, ...pending.cv } : form.cv;
    Object.assign(form, pending, { cv, revision: props.revision });
}

async function loadLatestVersion() {
    await keepRecovery();
    router.get(show.url(props.id), {}, { preserveScroll: true });
}

async function addSection(source?: CustomSection) {
    const id = window.crypto.randomUUID();
    form.custom_sections.push({ title: '', body: '', ...source, id });
    await nextTick();
    document.getElementById(`section-${id}-title`)?.focus();
}

async function removeSection(index: number) {
    form.custom_sections.splice(index, 1);
    form.clearErrors(
        ...Object.keys(form.errors).filter(
            (key): key is `custom_sections.${number}.${keyof CustomSection}` =>
                key.startsWith('custom_sections.'),
        ),
    );
    await nextTick();
    document.getElementById('add-custom-section')?.focus();
}

function saveDraft() {
    if (
        !form.isDirty ||
        form.processing ||
        recovery.value ||
        form.errors.revision
    ) {
        return;
    }
    window.clearTimeout(saveTimer);
    keepRecovery();
    saveMessage.value = '';
    const submitted = JSON.stringify(form.data());
    form.patch(update.url(props.id), {
        preserveScroll: true,
        onStart: () => {
            savingDraft.value = true;
        },
        onSuccess: () => {
            if (submitted === JSON.stringify(form.data())) {
                loadSavedDraft();
                return;
            }

            // Preserve keystrokes sent after this request began and save them against its new revision.
            form.defaults(savedDraft());
            form.revision = props.revision;
            olderRecoveryRevision.value = null;
            keepRecovery();
        },
        onError: () => {
            saveMessage.value = 'Changes need review';
        },
        onNetworkError: () => {
            saveMessage.value = 'Could not save · Try again';
            return false;
        },
        onFinish: () => {
            savingDraft.value = false;
            if (submitted !== JSON.stringify(form.data())) {
                scheduleSave();
            }
        },
    });
}

function openShare() {
    shareForm.revision = props.revision;
    shareForm.contact_fields = [...(props.share?.contactFields ?? [])];
    shareForm.allow_pdf = props.share?.allowPdf ?? false;
    shareForm.clearErrors();
    shareMessage.value = '';
    confirmingRevoke.value = false;
    shareDialog.value?.showModal();
}

function publishShare() {
    if (
        form.isDirty ||
        form.processing ||
        recovery.value ||
        shareForm.processing
    ) {
        return;
    }
    shareForm.post(publish.url(props.id), {
        errorBag: 'share',
        preserveScroll: true,
        onSuccess: () => {
            shareMessage.value = 'Public link published';
        },
    });
}

function revokeShare() {
    shareForm.delete(unpublish.url(props.id), {
        preserveScroll: true,
        onSuccess: () => {
            shareForm.contact_fields = [];
            shareForm.allow_pdf = false;
            confirmingRevoke.value = false;
            shareMessage.value = 'Public link revoked';
        },
    });
}

async function copyShare() {
    try {
        await navigator.clipboard.writeText(shareUrl.value);
        shareMessage.value = 'Link copied';
    } catch {
        shareInput.value?.select();
        shareMessage.value = 'Link selected. Copy it to share.';
    }
}

function scheduleSave() {
    window.clearTimeout(saveTimer);
    if (
        form.isDirty &&
        !recovery.value &&
        !recoveredFromOlderVersion.value &&
        !form.errors.revision
    ) {
        saveTimer = window.setTimeout(() => {
            if (
                !leaveDialog.value?.open &&
                !shareDialog.value?.open &&
                !editor.value?.matches(':invalid')
            ) {
                saveDraft();
            }
        }, 1500);
    }
}

function openDashboard() {
    if (form.processing) {
        return;
    }
    if (form.isDirty) {
        leaveDialog.value?.showModal();
        return;
    }

    router.get(dashboard.url());
}

function finishLeaving(event: Event) {
    const dialog = event.currentTarget as HTMLDialogElement;
    const discard = dialog.returnValue === 'discard';
    dialog.returnValue = '';

    if (discard) {
        window.clearTimeout(saveTimer);
        clearRecovery();
        router.get(dashboard.url());
    } else {
        scheduleSave();
    }
}

function confirmRestore(version: number) {
    selectedVersion.value = version;
    versionDialog.value?.showModal();
}

function finishRestore(event: Event) {
    const dialog = event.currentTarget as HTMLDialogElement;
    const version = selectedVersion.value;
    selectedVersion.value = null;
    const confirmed = dialog.returnValue === 'restore';
    dialog.returnValue = '';

    if (confirmed && version !== null && !form.isDirty && !form.processing) {
        form.transform(({ revision }) => ({ revision })).post(
            restore.url({ document: props.id, version }),
            {
                preserveScroll: true,
                onSuccess: loadSavedDraft,
                onFinish: () => form.transform((data) => data),
            },
        );
    }
}

function protectUnsavedDraft(event: BeforeUnloadEvent) {
    keepRecovery();
    event.preventDefault();
    event.returnValue = true;
}

watch(
    () => form.isDirty,
    (dirty) => {
        if (dirty) {
            window.addEventListener('beforeunload', protectUnsavedDraft);
        } else {
            window.removeEventListener('beforeunload', protectUnsavedDraft);
        }
    },
);
watch(
    () => form.data(),
    () => {
        window.clearTimeout(recoveryTimer);
        if (form.isDirty && !recovery.value) {
            recoveryTimer = window.setTimeout(keepRecovery, 200);
        } else if (!form.isDirty && !recovery.value) {
            clearRecovery();
        }
        scheduleSave();
    },
    { deep: true },
);
onUnmounted(() => {
    window.clearTimeout(saveTimer);
    window.clearTimeout(recoveryTimer);
    window.removeEventListener('beforeunload', protectUnsavedDraft);
});
</script>

<template>
    <Head :title="`${documentCaption} editor`" />
    <main class="studio-theme min-h-dvh bg-background text-foreground">
        <header
            class="sticky top-0 z-10 flex min-h-16 items-center gap-3 border-b bg-card px-4 py-2 sm:px-6"
        >
            <button
                type="button"
                aria-label="Dashboard"
                title="Dashboard"
                :disabled="form.processing"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-md border px-2 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring sm:px-3"
                @click="openDashboard"
            >
                <LayoutDashboard class="size-4" aria-hidden="true" />
                <span class="hidden sm:inline">Dashboard</span>
            </button>
            <div class="min-w-0 flex-1">
                <h1
                    class="truncate text-sm font-semibold sm:text-base"
                    :title="title"
                >
                    {{ title }}
                </h1>
                <p
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <Lock class="size-3" aria-hidden="true" />
                    {{
                        cvVariant ? cvVariantLabels[cvVariant] : 'Private draft'
                    }}
                </p>
            </div>
            <p
                role="status"
                class="max-w-20 text-right text-xs text-muted-foreground sm:max-w-none"
            >
                {{
                    form.processing
                        ? 'Saving…'
                        : form.isDirty
                          ? saveMessage || 'Unsaved changes'
                          : 'Saved'
                }}
            </p>
            <Button
                type="button"
                variant="outline"
                aria-label="Export PDF"
                class="min-h-11 shrink-0"
                @click="exportDialog?.showModal()"
            >
                <Download aria-hidden="true" /> <span class="hidden sm:inline"
                    >Export PDF</span
                >
            </Button>
            <Button
                type="submit"
                form="resume-editor"
                :disabled="
                    form.processing ||
                    !form.isDirty ||
                    Boolean(recovery) ||
                    Boolean(form.errors.revision)
                "
                class="min-h-11 shrink-0"
                >Save draft</Button
            >
        </header>

        <dialog
            ref="leave-dialog"
            aria-labelledby="leave-draft-title"
            aria-describedby="leave-draft-description"
            class="editor-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
            @close="finishLeaving"
        >
            <h1 id="leave-draft-title" class="text-lg font-semibold">
                Leave this draft?
            </h1>
            <p
                id="leave-draft-description"
                class="mt-2 text-sm text-muted-foreground"
            >
                You have unsaved changes.
            </p>
            <form method="dialog" class="mt-5 flex flex-wrap justify-end gap-2">
                <Button type="submit" value="discard" variant="outline"
                    >Discard changes</Button
                >
                <Button type="submit" value="keep" autofocus
                    >Keep editing</Button
                >
            </form>
        </dialog>

        <dialog
            ref="export-dialog"
            aria-labelledby="export-draft-title"
            class="editor-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
        >
            <h1 id="export-draft-title" class="text-lg font-semibold">
                Export PDF
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                {{ templates[template] }} · Last saved version
            </p>
            <div class="mt-5 grid gap-2">
                <Label for="export-paper">Paper size</Label>
                <select
                    id="export-paper"
                    v-model="paper"
                    class="h-11 rounded-md border bg-card px-3 text-sm focus-visible:outline-2 focus-visible:outline-ring"
                    autofocus
                >
                    <option value="a4">A4</option>
                    <option value="letter">US Letter</option>
                </select>
            </div>
            <div class="mt-5 flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="exportDialog?.close()"
                    >Close</Button
                >
                <Button as-child
                    ><a
                        :href="pdf.url({ document: id, paper })"
                        @click="exportDialog?.close()"
                        >Download PDF</a
                    ></Button
                >
            </div>
        </dialog>

        <dialog
            ref="share-dialog"
            aria-labelledby="share-title"
            class="editor-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
            @close="scheduleSave"
        >
            <h2 id="share-title" class="text-lg font-semibold">
                Share {{ documentKind }}
            </h2>
            <p class="mt-2 text-sm text-muted-foreground">
                Anyone with the link can view the published version. Review your
                {{ documentKind }} text and choose which contact fields to
                include.
            </p>
            <div v-if="share" class="mt-4 space-y-2">
                <Label for="share-link">Public link</Label>
                <div class="flex gap-2">
                    <input
                        id="share-link"
                        ref="share-input"
                        class="min-w-0 flex-1 rounded-md border bg-card px-3 text-sm"
                        :value="shareUrl"
                        readonly
                    />
                    <Button type="button" variant="outline" @click="copyShare"
                        >Copy link</Button
                    >
                </div>
                <p class="text-xs text-muted-foreground">
                    Published version {{ share.revision }}. Select Update
                    published version to share later saves.
                </p>
                <a
                    :href="share.path"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-block text-sm underline underline-offset-4"
                    >Open public view</a
                >
            </div>
            <form class="mt-4 space-y-4" @submit.prevent="publishShare">
                <fieldset
                    class="grid grid-cols-1 gap-2 sm:grid-cols-2"
                    :disabled="shareForm.processing"
                >
                    <legend class="mb-2 text-sm font-semibold">
                        Public contact details
                    </legend>
                    <label
                        v-for="(label, key) in shareContactLabels"
                        :key="key"
                        class="flex min-h-9 items-center gap-2 text-sm"
                    >
                        <input
                            v-model="shareForm.contact_fields"
                            type="checkbox"
                            :value="key"
                            class="accent-primary"
                        />{{ label }}
                    </label>
                </fieldset>
                <label class="flex min-h-9 items-center gap-2 text-sm">
                    <input
                        v-model="shareForm.allow_pdf"
                        :disabled="shareForm.processing"
                        type="checkbox"
                        class="accent-primary"
                    />Allow PDF download
                </label>
                <p
                    v-if="form.isDirty || recovery || !hasSavedContent"
                    class="text-sm text-muted-foreground"
                >
                    Save the draft before publishing.
                </p>
                <InputError :message="Object.values(shareForm.errors)[0]" />
                <p v-if="shareMessage" role="status" class="text-sm">
                    {{ shareMessage }}
                </p>
                <div class="flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        autofocus
                        @click="shareDialog?.close()"
                        >Close</Button
                    >
                    <Button
                        type="submit"
                        :disabled="
                            shareForm.processing ||
                            form.processing ||
                            form.isDirty ||
                            Boolean(recovery) ||
                            !hasSavedContent
                        "
                        >{{
                            share
                                ? 'Update published version'
                                : 'Publish saved version'
                        }}</Button
                    >
                </div>
            </form>
            <div v-if="share" class="mt-4 border-t pt-3">
                <Button
                    v-if="!confirmingRevoke"
                    type="button"
                    variant="outline"
                    :disabled="shareForm.processing"
                    @click="confirmingRevoke = true"
                    >Revoke link</Button
                >
                <div v-else class="space-y-2">
                    <p class="text-sm">
                        Anyone using the current link will lose access.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        @click="confirmingRevoke = false"
                        >Keep link</Button
                    >
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="shareForm.processing"
                        @click="revokeShare"
                        >Confirm revoke</Button
                    >
                </div>
            </div>
        </dialog>

        <dialog
            ref="version-dialog"
            aria-labelledby="restore-version-title"
            class="editor-dialog m-auto w-[calc(100%-2rem)] max-w-sm rounded-lg border bg-card p-5 text-card-foreground backdrop:bg-black/40"
            @close="finishRestore"
        >
            <h1 id="restore-version-title" class="text-lg font-semibold">
                Restore version {{ selectedVersion }}?
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                The current version will remain in your history.
            </p>
            <form method="dialog" class="mt-5 flex flex-wrap justify-end gap-2">
                <Button type="submit" value="cancel" variant="outline" autofocus
                    >Cancel</Button
                >
                <Button type="submit" value="restore">Restore version</Button>
            </form>
        </dialog>

        <DocumentDraftDialog
            ref="conversion-dialog"
            :source="{ id, title, revision }"
        />
        <DocumentHealthDialog
            ref="document-health-dialog"
            v-model:paper="paper"
            :document-id="id"
            :revision="revision"
            :dirty="form.isDirty"
        />
        <ProfessionalProfileDialog
            ref="professional-profile-dialog"
            :document-id="id"
            :revision="revision"
            :profile-revision="professionalProfile.revision"
            :sections="profileSections"
            :import-choices="importChoices"
            @import="importProfile"
        />
        <div
            class="mx-auto grid max-w-screen-2xl lg:grid-cols-[minmax(19rem,24rem)_minmax(0,1fr)]"
        >
            <form
                id="resume-editor"
                ref="editor"
                :action="update.url(id)"
                method="post"
                aria-labelledby="resume-content"
                class="min-w-0 border-b bg-card lg:min-h-[calc(100dvh-4rem)] lg:border-r lg:border-b-0"
                @submit.prevent="saveDraft"
            >
                <div
                    v-if="recovery"
                    class="space-y-2 border-b bg-accent px-5 py-4 sm:px-6"
                >
                    <p role="status" class="text-sm">
                        Unsaved edits are available from this tab.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button type="button" @click="recoverDraft"
                            >Recover edits</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            @click="clearRecovery"
                            >Discard recovery</Button
                        >
                    </div>
                </div>
                <p
                    v-if="recoveredFromOlderVersion"
                    role="status"
                    class="border-b bg-accent px-5 py-4 text-sm sm:px-6"
                >
                    These recovered edits started from an older version. Review
                    them before selecting Save draft.
                </p>
                <div
                    class="flex flex-wrap items-center gap-2 border-b px-5 py-4 sm:px-6"
                >
                    <h2 id="resume-content" class="mr-auto font-semibold">
                        Content
                    </h2>
                    <a
                        href="#live-preview"
                        class="text-sm font-medium text-accent-foreground underline underline-offset-4 lg:hidden"
                        >Jump to preview</a
                    >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="openShare"
                        >Share {{ documentKind }}</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="
                            editingLocked ||
                            form.processing ||
                            form.isDirty ||
                            Boolean(form.errors.revision)
                        "
                        @click="conversionDialog?.open(conversionKind)"
                    >
                        Convert to
                        {{ conversionKind === 'cv' ? 'CV' : 'résumé' }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="
                            editingLocked ||
                            form.processing ||
                            form.isDirty ||
                            Boolean(form.errors.revision)
                        "
                        @click="professionalProfileDialog?.open()"
                        >Master Professional Profile</Button
                    >
                </div>
                <CvLayoutEditor
                    v-if="form.cv"
                    :sections="form.cv.layout"
                    :disabled="editingLocked"
                />
                <div
                    v-if="form.errors.revision"
                    class="space-y-2 border-b bg-accent px-5 py-4 sm:px-6"
                >
                    <p role="alert" class="text-sm text-card-foreground">
                        {{ form.errors.revision }}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        @click="loadLatestVersion"
                        >Load saved version</Button
                    >
                </div>
                <fieldset
                    :disabled="editingLocked"
                    class="grid gap-4 border-b px-5 pt-3 pb-5 sm:px-6"
                >
                    <legend class="text-sm font-semibold">
                        Personal information
                    </legend>
                    <div
                        v-for="field in fields"
                        :key="field.key"
                        class="grid gap-2"
                    >
                        <Label :for="`resume-${field.key}`">{{
                            field.label
                        }}</Label>
                        <Input
                            :id="`resume-${field.key}`"
                            v-model="form.basics[field.key]"
                            :type="field.type"
                            :name="`basics[${field.key}]`"
                            :maxlength="field.max"
                            :autocomplete="field.autocomplete"
                            :aria-invalid="
                                Boolean(form.errors[`basics.${field.key}`])
                            "
                            :aria-describedby="
                                form.errors[`basics.${field.key}`]
                                    ? `resume-error-${field.key}`
                                    : undefined
                            "
                            class="h-11"
                        />
                        <InputError
                            :id="`resume-error-${field.key}`"
                            role="alert"
                            :message="form.errors[`basics.${field.key}`]"
                        />
                    </div>
                    <WebsiteLinksField
                        :links="form.basics.websites"
                        :labels="form.basics.website_labels"
                        :limit="websiteLimit"
                        :maxlength="websiteLength"
                        :label-length="websiteLabelLength"
                        :error="form.errors['basics.websites']"
                        :label-error="form.errors['basics.website_labels']"
                        :label-errors="
                            form.basics.websites.map(
                                (_, index) =>
                                    form.errors[
                                        `basics.website_labels.${index}`
                                    ],
                            )
                        "
                        :link-errors="
                            form.basics.websites.map(
                                (_, index) =>
                                    form.errors[`basics.websites.${index}`],
                            )
                        "
                        @change="updateWebsites"
                    />
                </fieldset>
                <div class="grid gap-2 px-5 py-5 sm:px-6">
                    <h3 v-if="form.cv" class="mb-2 text-sm font-semibold">
                        Professional Profile
                    </h3>
                    <Label for="resume-summary">Professional summary</Label>
                    <textarea
                        id="resume-summary"
                        v-model="form.summary"
                        name="summary"
                        rows="5"
                        maxlength="2000"
                        :disabled="editingLocked"
                        :aria-invalid="Boolean(form.errors.summary)"
                        :aria-describedby="
                            form.errors.summary
                                ? 'resume-error-summary'
                                : undefined
                        "
                        class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none md:text-sm"
                    />
                    <InputError
                        id="resume-error-summary"
                        role="alert"
                        :message="form.errors.summary"
                    />
                    <label
                        v-if="!form.cv"
                        class="flex w-fit items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.summary_hidden"
                            type="checkbox"
                            class="size-4"
                            :disabled="editingLocked"
                        />
                        Hide professional summary
                    </label>
                    <fieldset
                        v-if="form.cv && cvFields"
                        :disabled="editingLocked"
                        class="grid min-w-0 gap-3"
                    >
                        <CvFields
                            :values="form.cv.profile"
                            :fields="cvFields.profile"
                            prefix="cv.profile"
                            :errors="form.errors"
                        />
                        <label class="flex w-fit items-center gap-2 text-sm">
                            <input
                                v-model="form.cv.profile.hidden"
                                type="checkbox"
                                class="size-4"
                            />
                            Hide Professional Profile
                        </label>
                    </fieldset>
                </div>

                <section
                    aria-labelledby="work-experience"
                    class="space-y-4 border-t px-5 py-5 sm:px-6"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h3 id="work-experience" class="text-sm font-semibold">
                            Work experience
                        </h3>
                        <Button
                            id="add-experience-role"
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="
                                form.processing ||
                                form.experience.length >= experienceLimit
                            "
                            @click="addRole()"
                        >
                            <Plus aria-hidden="true" /> Add role
                        </Button>
                    </div>
                    <p
                        v-if="!form.experience.length"
                        class="text-sm text-muted-foreground"
                    >
                        Add a role to include it in your {{ documentKind }}.
                    </p>
                    <p
                        v-if="form.experience.length >= experienceLimit"
                        class="text-sm text-muted-foreground"
                    >
                        This {{ documentKind }} has {{ experienceLimit }} roles,
                        the maximum for a draft.
                    </p>
                    <InputError
                        role="alert"
                        :message="form.errors.experience"
                    />

                    <fieldset
                        v-for="(role, index) in form.experience"
                        :key="role.id"
                        :disabled="editingLocked"
                        class="space-y-3 rounded-md border p-4"
                    >
                        <legend class="px-1 text-sm font-semibold">
                            Role {{ index + 1 }}
                        </legend>
                        <label
                            v-if="form.cv"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input v-model="role.hidden" type="checkbox" /> Hide
                            this role
                        </label>
                        <Button
                            v-if="form.cv"
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="
                                form.experience.length >= experienceLimit
                            "
                            @click="addRole(role)"
                            >Duplicate role</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            :aria-label="`Remove role ${index + 1}`"
                            class="min-h-11 text-muted-foreground"
                            @click="removeRole(index)"
                        >
                            <Trash2 aria-hidden="true" /> Remove role
                        </Button>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="field in roleFields"
                                :key="field.key"
                                class="grid min-w-0 gap-1.5"
                                :class="
                                    field.type === 'text' ? 'sm:col-span-2' : ''
                                "
                            >
                                <Label
                                    :for="`experience-${role.id}-${field.key}`"
                                    >{{ field.label }}</Label
                                >
                                <Input
                                    :id="`experience-${role.id}-${field.key}`"
                                    v-model="role[field.key]"
                                    :type="field.type"
                                    :name="`experience[${index}][${field.key}]`"
                                    :required="field.required"
                                    :maxlength="
                                        field.key === 'company_address'
                                            ? companyAddressLength
                                            : field.required
                                              ? 120
                                              : undefined
                                    "
                                    :placeholder="
                                        field.type === 'month'
                                            ? 'YYYY-MM'
                                            : undefined
                                    "
                                    :disabled="
                                        field.key === 'end_date' && role.current
                                    "
                                    :aria-invalid="
                                        Boolean(
                                            form.errors[
                                                `experience.${index}.${field.key}`
                                            ],
                                        )
                                    "
                                    :aria-describedby="
                                        form.errors[
                                            `experience.${index}.${field.key}`
                                        ]
                                            ? `experience-error-${role.id}-${field.key}`
                                            : undefined
                                    "
                                    class="h-11"
                                />
                                <InputError
                                    :id="`experience-error-${role.id}-${field.key}`"
                                    role="alert"
                                    :message="
                                        form.errors[
                                            `experience.${index}.${field.key}`
                                        ]
                                    "
                                />
                            </div>
                        </div>
                        <Label
                            :for="`experience-${role.id}-current`"
                            class="min-h-11"
                        >
                            <input
                                :id="`experience-${role.id}-current`"
                                v-model="role.current"
                                :name="`experience[${index}][current]`"
                                type="checkbox"
                                class="size-4 accent-teal-700"
                            />
                            I currently work here
                        </Label>
                        <div class="grid gap-2">
                            <Label :for="`experience-${role.id}-achievements`"
                                >Achievements</Label
                            >
                            <textarea
                                :id="`experience-${role.id}-achievements`"
                                v-model="role.achievements"
                                :name="`experience[${index}][achievements]`"
                                rows="3"
                                maxlength="1500"
                                placeholder="One achievement per line"
                                :aria-invalid="
                                    Boolean(
                                        form.errors[
                                            `experience.${index}.achievements`
                                        ],
                                    )
                                "
                                :aria-describedby="
                                    form.errors[
                                        `experience.${index}.achievements`
                                    ]
                                        ? `experience-error-${role.id}-achievements`
                                        : undefined
                                "
                                class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none md:text-sm"
                            />
                            <InputError
                                :id="`experience-error-${role.id}-achievements`"
                                role="alert"
                                :message="
                                    form.errors[
                                        `experience.${index}.achievements`
                                    ]
                                "
                            />
                        </div>
                    </fieldset>
                </section>
                <section
                    aria-labelledby="resume-skills-label"
                    class="grid gap-2 border-t px-5 py-5 sm:px-6"
                >
                    <Label id="resume-skills-label" for="resume-skills"
                        >Skills</Label
                    >
                    <p
                        id="resume-skills-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Enter one skill per line, up to {{ skillLimit }}.
                    </p>
                    <textarea
                        id="resume-skills"
                        v-model="form.skills"
                        name="skills"
                        rows="4"
                        :maxlength="skillTextLimit"
                        :disabled="editingLocked"
                        :aria-invalid="Boolean(form.errors.skills)"
                        :aria-describedby="
                            form.errors.skills
                                ? 'resume-skills-hint resume-skills-error'
                                : 'resume-skills-hint'
                        "
                        class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none md:text-sm"
                    />
                    <InputError
                        id="resume-skills-error"
                        role="alert"
                        :message="form.errors.skills"
                    />
                </section>

                <section
                    aria-labelledby="custom-sections"
                    class="space-y-4 border-t px-5 py-5 sm:px-6"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h3 id="custom-sections" class="text-sm font-semibold">
                            Custom sections
                        </h3>
                        <Button
                            id="add-custom-section"
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="
                                form.processing ||
                                form.custom_sections.length >=
                                    customSectionLimit
                            "
                            @click="addSection()"
                        >
                            <Plus aria-hidden="true" /> Add section
                        </Button>
                    </div>
                    <p
                        v-if="!form.custom_sections.length"
                        class="text-sm text-muted-foreground"
                    >
                        Use your own headings for things like volunteering,
                        awards, or selected clients.
                    </p>
                    <p
                        v-if="form.custom_sections.length >= customSectionLimit"
                        class="text-sm text-muted-foreground"
                    >
                        This {{ documentKind }} has
                        {{ customSectionLimit }} custom sections, the maximum
                        for a draft.
                    </p>
                    <InputError
                        role="alert"
                        :message="form.errors.custom_sections"
                    />
                    <fieldset
                        v-for="(section, index) in form.custom_sections"
                        :key="section.id"
                        :disabled="editingLocked"
                        class="space-y-3 rounded-md border p-4"
                    >
                        <legend class="px-1 text-sm font-semibold">
                            Custom section {{ index + 1 }}
                        </legend>
                        <label
                            v-if="form.cv"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input v-model="section.hidden" type="checkbox" />
                            Hide this custom section
                        </label>
                        <Button
                            v-if="form.cv"
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="
                                form.custom_sections.length >=
                                customSectionLimit
                            "
                            @click="addSection(section)"
                            >Duplicate section</Button
                        >
                        <div class="grid gap-2">
                            <Label :for="`section-${section.id}-title`"
                                >Section heading</Label
                            >
                            <Input
                                :id="`section-${section.id}-title`"
                                v-model="section.title"
                                :name="`custom_sections[${index}][title]`"
                                required
                                maxlength="80"
                                class="h-11"
                                :aria-invalid="
                                    Boolean(
                                        form.errors[
                                            `custom_sections.${index}.title`
                                        ],
                                    )
                                "
                                :aria-describedby="
                                    form.errors[
                                        `custom_sections.${index}.title`
                                    ]
                                        ? `section-${section.id}-title-error`
                                        : undefined
                                "
                            />
                            <InputError
                                :id="`section-${section.id}-title-error`"
                                role="alert"
                                :message="
                                    form.errors[
                                        `custom_sections.${index}.title`
                                    ]
                                "
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label :for="`section-${section.id}-body`"
                                >Section content</Label
                            >
                            <textarea
                                :id="`section-${section.id}-body`"
                                v-model="section.body"
                                :name="`custom_sections[${index}][body]`"
                                rows="4"
                                maxlength="1500"
                                :aria-invalid="
                                    Boolean(
                                        form.errors[
                                            `custom_sections.${index}.body`
                                        ],
                                    )
                                "
                                :aria-describedby="
                                    form.errors[`custom_sections.${index}.body`]
                                        ? `section-${section.id}-body-error`
                                        : undefined
                                "
                                class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:outline-none md:text-sm"
                            />
                            <InputError
                                :id="`section-${section.id}-body-error`"
                                role="alert"
                                :message="
                                    form.errors[`custom_sections.${index}.body`]
                                "
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            :aria-label="`Remove custom section ${index + 1}`"
                            class="min-h-11 text-muted-foreground"
                            @click="removeSection(index)"
                        >
                            <Trash2 aria-hidden="true" /> Remove section
                        </Button>
                    </fieldset>
                </section>
                <CvEntriesEditor
                    v-if="form.cv && cvFields && cvGroups"
                    :draft="form.cv"
                    :fields="cvFields"
                    :groups="cvGroups"
                    :errors="form.errors"
                    :limit="cvEntryLimit"
                    :disabled="editingLocked"
                />
                <section
                    aria-labelledby="draft-versions"
                    class="space-y-3 border-t px-5 py-5 sm:px-6"
                >
                    <h3 id="draft-versions" class="text-sm font-semibold">
                        Version history
                    </h3>
                    <p
                        v-if="!versions.length"
                        class="text-sm text-muted-foreground"
                    >
                        Earlier saves will appear here.
                    </p>
                    <p
                        v-else-if="form.isDirty"
                        class="text-sm text-muted-foreground"
                    >
                        Save your edits before restoring a version.
                    </p>
                    <ul
                        v-if="versions.length"
                        class="divide-y rounded-md border px-3"
                    >
                        <li
                            v-for="version in versions"
                            :key="version.revision"
                            class="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-medium">
                                    Version {{ version.revision }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        savedTimeFormat.format(
                                            new Date(
                                                `${version.saved_at.replace(' ', 'T')}Z`,
                                            ),
                                        )
                                    }}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                :aria-label="`Restore version ${version.revision}`"
                                :disabled="
                                    form.isDirty ||
                                    form.processing ||
                                    Boolean(form.errors.revision)
                                "
                                @click="confirmRestore(version.revision)"
                                >Restore</Button
                            >
                        </li>
                    </ul>
                </section>
            </form>

            <section
                aria-labelledby="live-preview"
                class="min-w-0 bg-muted lg:sticky lg:top-16 lg:h-[calc(100dvh-4rem)] lg:overflow-y-auto"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-b bg-card px-5 py-4 sm:px-6"
                >
                    <h2
                        id="live-preview"
                        class="scroll-mt-20 text-sm font-semibold"
                    >
                        Live preview
                    </h2>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="!hasSavedContent || editingLocked"
                        @click="healthDialog?.open()"
                    >
                        Document health
                    </Button>
                    <div class="flex items-center gap-2">
                        <Label for="resume-template">Template</Label>
                        <select
                            id="resume-template"
                            v-model="form.template"
                            :disabled="editingLocked"
                            class="min-h-10 rounded-md border bg-card px-2 text-sm"
                        >
                            <option
                                v-for="(label, value) in templates"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="form.cv"
                        class="flex w-full flex-wrap items-center gap-3"
                    >
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="form.page_numbers"
                                type="checkbox"
                                :disabled="editingLocked"
                            />
                            Add page numbers from page 2
                        </label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="!hasSavedContent"
                            @click="showSavedPages = !showSavedPages"
                        >
                            {{
                                showSavedPages
                                    ? 'Back to live preview'
                                    : 'Preview saved pages'
                            }}
                        </Button>
                        <p
                            v-if="!hasSavedContent || showSavedPages"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                hasSavedContent
                                    ? 'Showing the last saved PDF.'
                                    : 'Save your draft to preview PDF pages.'
                            }}
                        </p>
                    </div>
                    <p
                        v-if="
                            [
                                'modern-two-column',
                                'editorial-serif',
                                'portfolio-grid',
                            ].includes(form.template)
                        "
                        class="w-full text-xs text-muted-foreground"
                    >
                        This creative layout can change how applicant tracking
                        systems read your {{ documentKind }}.
                    </p>
                    <InputError :message="form.errors.template" />
                </div>
                <CvPagePreview
                    v-if="showSavedPages && form.cv && hasSavedContent"
                    v-model:paper="paper"
                    :document-id="id"
                    :revision="revision"
                />
                <div v-else class="px-3 py-5 sm:px-6 sm:py-8">
                    <article
                        :aria-label="`${documentCaption} preview`"
                        :data-template="form.template"
                        class="mx-auto aspect-[210/297] w-full max-w-[39rem] space-y-4 bg-white p-6 text-[#242a2b] shadow-sm sm:p-10 lg:p-12"
                    >
                        <CvPreview
                            v-if="form.cv && cvFields"
                            :draft="form.cv"
                            :fields="cvFields"
                            :summary="form.summary"
                            :name="form.basics.name"
                            :contact="contactDetails"
                            :experience="previewExperience"
                            :skills="previewSkills"
                            :custom="previewSections"
                        />
                        <template v-else>
                            <header
                                v-if="!retainedHidden.includes('basics')"
                                class="resume-heading space-y-2 border-b border-[#d3dcda] pb-4"
                            >
                                <h3
                                    class="studio-title font-serif font-semibold wrap-anywhere"
                                >
                                    {{ form.basics.name.trim() || 'Your name' }}
                                </h3>
                                <ul
                                    v-if="contactDetails.length"
                                    class="flex flex-wrap gap-x-3 gap-y-1 text-xs leading-relaxed text-[#465654]"
                                >
                                    <li
                                        v-for="(
                                            detail, index
                                        ) in contactDetails"
                                        :key="index"
                                        class="max-w-full wrap-anywhere"
                                    >
                                        <a
                                            v-if="detail.url"
                                            :href="detail.url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="underline"
                                            >{{ detail.text }}</a
                                        >
                                        <template v-else>{{
                                            detail.text
                                        }}</template>
                                    </li>
                                </ul>
                            </header>
                            <div
                                class="resume-columns"
                                :class="{ 'has-rail': railSkills.length }"
                            >
                                <aside
                                    v-if="railSkills.length"
                                    class="skills-rail min-w-0 space-y-2 p-2 sm:p-3"
                                >
                                    <h4 class="text-sm font-semibold">
                                        Skills
                                    </h4>
                                    <ul class="space-y-1 text-xs wrap-anywhere">
                                        <li
                                            v-for="(skill, index) in railSkills"
                                            :key="index"
                                        >
                                            {{ skill }}
                                        </li>
                                    </ul>
                                </aside>
                                <div class="min-w-0 space-y-4">
                                    <section
                                        v-if="
                                            !form.summary_hidden &&
                                            form.summary.trim()
                                        "
                                        class="space-y-2"
                                    >
                                        <h4
                                            class="border-b border-[#d3dcda] pb-1 text-sm font-semibold text-[#176b63]"
                                        >
                                            Professional Summary
                                        </h4>
                                        <p
                                            class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap"
                                        >
                                            {{ form.summary }}
                                        </p>
                                    </section>
                                    <section
                                        v-if="previewExperience.length"
                                        class="space-y-3"
                                    >
                                        <h4
                                            class="border-b border-[#d3dcda] pb-1 text-sm font-semibold text-[#176b63]"
                                        >
                                            Experience
                                        </h4>
                                        <article
                                            v-for="role in previewExperience"
                                            :key="role.id"
                                            class="space-y-1 text-sm leading-relaxed wrap-anywhere"
                                        >
                                            <div
                                                class="flex flex-wrap justify-between gap-x-3"
                                            >
                                                <h5
                                                    v-if="
                                                        role.title ||
                                                        role.company
                                                    "
                                                    class="font-semibold"
                                                >
                                                    {{
                                                        [
                                                            role.title,
                                                            role.company,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')
                                                    }}
                                                </h5>
                                                <p
                                                    v-if="role.period"
                                                    class="text-xs text-[#465654]"
                                                >
                                                    {{ role.period }}
                                                </p>
                                            </div>
                                            <p
                                                v-if="role.company_address"
                                                class="text-xs text-[#465654]"
                                            >
                                                {{ role.company_address }}
                                            </p>
                                            <ul
                                                v-if="role.bullets.length"
                                                class="list-disc space-y-1 pl-5"
                                            >
                                                <li
                                                    v-for="(
                                                        bullet, index
                                                    ) in role.bullets"
                                                    :key="index"
                                                >
                                                    {{ bullet }}
                                                </li>
                                            </ul>
                                        </article>
                                    </section>
                                </div>
                            </div>
                            <section
                                v-if="previewSkills.length > railSkills.length"
                                class="space-y-2"
                            >
                                <h4
                                    class="border-b border-[#d3dcda] pb-1 text-sm font-semibold text-[#176b63]"
                                >
                                    {{
                                        railSkills.length
                                            ? 'Additional Skills'
                                            : 'Skills'
                                    }}
                                </h4>
                                <p
                                    class="text-sm leading-relaxed wrap-anywhere"
                                >
                                    {{
                                        previewSkills
                                            .slice(railSkills.length)
                                            .join(' · ')
                                    }}
                                </p>
                            </section>
                            <div class="resume-sections">
                                <section
                                    v-for="section in previewSections"
                                    :key="section.id"
                                    :class="{
                                        'wide-panel':
                                            Array.from(
                                                section.title + section.body,
                                            ).length > 200 ||
                                            section.body.split('\n').length > 4,
                                    }"
                                    class="space-y-2"
                                >
                                    <h4
                                        class="border-b border-[#d3dcda] pb-1 text-sm font-semibold wrap-anywhere text-[#176b63]"
                                    >
                                        {{
                                            section.title.trim() ||
                                            'Section heading'
                                        }}
                                    </h4>
                                    <p
                                        v-if="section.body.trim()"
                                        class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap"
                                    >
                                        {{ section.body }}
                                    </p>
                                </section>
                            </div>
                        </template>
                    </article>
                </div>
            </section>
        </div>
    </main>
</template>

<style scoped>
.has-rail {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 2.1fr);
    align-items: start;
    gap: 0.75rem;
}
.skills-rail {
    background: #eef3f1;
    color: #245b55;
}
[data-template='professional-cv'] :deep(.resume-heading) {
    border-color: #255850;
}
[data-template='professional-cv'] :deep(.studio-title) {
    font-family: var(--font-sans);
}
[data-template='academic-cv'] :deep(.resume-heading) {
    border-color: #495a73;
}
[data-template='academic-cv'] :deep(h4) {
    font-family: var(--font-serif);
    color: #33445f;
    border-color: #97a4b7;
}
[data-template='modern-two-column'] :deep(.resume-heading) {
    border-top: 3px solid #245b55;
    padding-top: 0.75rem;
}
[data-template='editorial-serif'] :deep(.resume-heading) {
    background: #faf4ea;
    border-color: #763c42;
    padding: 1rem;
}
[data-template='editorial-serif'] .skills-rail {
    background: #faf4ea;
    color: #763c42;
}
[data-template='editorial-serif'] :deep(h4) {
    color: #763c42;
}
[data-template='portfolio-grid'] :deep(.resume-heading) {
    border-bottom: 2px solid #3e5c7c;
}
[data-template='portfolio-grid'] :deep(h4) {
    color: #294964;
}
.resume-sections {
    display: grid;
    gap: 1rem;
}
[data-template='portfolio-grid'] .resume-sections {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr));
}
[data-template='portfolio-grid'] .resume-sections section {
    background: #edf2f7;
    border-top: 2px solid #526d8b;
    padding: 0.75rem;
}
[data-template='portfolio-grid'] .resume-sections .wide-panel {
    grid-column: 1 / -1;
}
.editor-dialog:modal {
    overscroll-behavior: contain;
}
.editor-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
}
</style>
