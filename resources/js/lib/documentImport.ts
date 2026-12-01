import { parseWorkExperience } from '@/lib/workExperienceImport';
import type { emptyImportedRole } from '@/lib/workExperienceImport';

export const importLimits = {
    title: 120,
    summary: 2000,
    skills: 40,
    skill: 80,
    experience: 20,
    section: 10,
    sectionTitle: 80,
    body: 1500,
};

const maxText = 32000;
const maxPdfSize = 10 * 1024 * 1024;
const maxMarkdownSize = 256 * 1024;
const maxPages = 30;

export const contactFields = [
    { key: 'name', label: 'Full name', max: 120, type: 'text' },
    { key: 'email', label: 'Email address', max: 254, type: 'email' },
    { key: 'phone', label: 'Phone number', max: 40, type: 'tel' },
    { key: 'location', label: 'Location', max: 120, type: 'text' },
] as const;

type ContactKey = (typeof contactFields)[number]['key'];
type Role = ReturnType<typeof emptyImportedRole>;
type Section = { id: string; title: string; body: string };

export function blankImport() {
    return {
        title: '',
        basics: {
            name: '',
            email: '',
            phone: '',
            location: '',
            websites: [] as string[],
            website_labels: [] as string[],
        },
        summary: '',
        experience: [] as Role[],
        skills: '',
        custom_sections: [] as Section[],
    };
}

export async function readImportFile(file: File, signal: AbortSignal) {
    const extension = file.name.split('.').at(-1)?.toLowerCase();
    if (extension !== 'pdf' && extension !== 'md') {
        throw new Error('Choose a PDF or Markdown (.md) file.');
    }
    const markdown = extension === 'md';
    if (file.size > (markdown ? maxMarkdownSize : maxPdfSize)) {
        throw new Error(
            markdown
                ? 'Markdown files must be 256 KB or smaller.'
                : 'PDFs must be 10 MB or smaller.',
        );
    }

    let emptyPages = 0;
    let text = '';
    if (markdown) {
        text = await file.text();
    } else {
        const [{ getDocument, GlobalWorkerOptions }, { default: workerUrl }] =
            await Promise.all([
                import('pdfjs-dist'),
                import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
            ]);
        const data = await file.arrayBuffer();
        signal.throwIfAborted();
        GlobalWorkerOptions.workerSrc = workerUrl;
        const task = getDocument({
            data,
            useWasm: false,
            useWorkerFetch: false,
            enableXfa: false,
        });
        const abort = () => void task.destroy().catch(() => {});
        signal.addEventListener('abort', abort, { once: true });
        try {
            const pdf = await task.promise;
            if (pdf.numPages > maxPages) {
                throw new Error('Import a PDF with 30 pages or fewer.');
            }
            for (let i = 1; i <= pdf.numPages; i++) {
                const page = await pdf.getPage(i);
                const { items } = await page.getTextContent();
                let pageText = '';
                let previousY: number | undefined;
                for (const item of items) {
                    if (!('str' in item)) continue;
                    const y = item.transform[5];
                    if (
                        previousY !== undefined &&
                        Math.abs(previousY - y) > 3
                    ) {
                        pageText += '\n';
                    }
                    pageText += item.str + (item.hasEOL ? '\n' : ' ');
                    previousY = item.hasEOL ? undefined : y;
                    if (pageText.length + text.length > maxText) {
                        throw new Error(
                            'The file contains too much text. Import a shorter document.',
                        );
                    }
                }
                if (!pageText.trim()) emptyPages++;
                text += pageText + '\n';
                page.cleanup();
            }
        } catch (error) {
            if (error instanceof Error && error.name === 'PasswordException') {
                throw new Error('Remove the PDF password, then try again.');
            }
            if (error instanceof Error && error.name === 'Error') throw error;
            throw new Error(
                'This PDF could not be read. Try another PDF or use Markdown.',
            );
        } finally {
            signal.removeEventListener('abort', abort);
            await task.destroy().catch(() => {});
        }
    }

    text = text
        .replace(/\r\n?/g, '\n')
        .replace(/^\uFEFF/, '')
        .trim();
    if (!text || (markdown && /[\0\uFFFD]/u.test(text))) {
        throw new Error(
            markdown
                ? 'Choose a UTF-8 Markdown file with text.'
                : 'This PDF has no selectable text. Use a text-based PDF or Markdown.',
        );
    }
    if (text.length > maxText) {
        throw new Error(
            'The file contains too much text. Import a shorter document.',
        );
    }
    return { text, markdown, emptyPages };
}

const headings: Record<string, string> = {
    summary: 'Summary',
    'professional summary': 'Summary',
    'professional profile': 'Summary',
    profile: 'Summary',
    'about me': 'Summary',
    experience: 'Experience',
    'professional experience': 'Experience',
    'work experience': 'Experience',
    employment: 'Experience',
    'employment history': 'Experience',
    'work history': 'Experience',
    'career history': 'Experience',
    'relevant experience': 'Experience',
    skills: 'Skills',
    'technical skills': 'Skills',
    'additional skills': 'Skills',
    education: 'Education',
    'education and training': 'Education',
    'academic background': 'Education',
    references: 'References',
    'professional references': 'References',
    projects: 'Projects',
    'selected projects': 'Projects',
    certifications: 'Certifications',
    publications: 'Publications',
    'research experience': 'Research Experience',
    'teaching experience': 'Teaching Experience',
    'volunteer experience': 'Volunteer Experience',
    awards: 'Awards',
    contact: 'Contact',
    'contact information': 'Contact',
    links: 'Contact',
    websites: 'Contact',
    'website links': 'Contact',
};

const noBullets = (line: string) =>
    line.replace(/^(?:[-*+•▪]|\d+[.)])\s+/u, '').trim();

const isRestricted = (title: string) =>
    title === 'Education' || title === 'References';

export function suggestImport(
    filename: string,
    text: string,
    markdown: boolean,
    websiteLimit: number,
    websiteLength: number,
    websiteLabelLength: number,
    companyAddressLength: number,
) {
    const draft = blankImport();
    let limited = false;
    let restrictedSections = false;
    function limitedText(value: string, max: number) {
        if (value.length <= max) return value;
        limited = true;
        return value.slice(0, max).replace(/[\uD800-\uDBFF]$/, '');
    }

    const groups = [{ title: '', depth: 0, lines: [] as string[] }];
    for (const line of text.split('\n')) {
        const trimmed = line.trim();
        const marker = markdown
            ? trimmed.match(/^(#{1,6})\s+(.+?)\s*#*$/)
            : null;
        const heading = marker?.[2];
        const depth = marker?.[1].length ?? 0;
        const current = groups[groups.length - 1];
        if (
            (isRestricted(current.title) || current.title === 'Experience') &&
            current.depth &&
            depth > current.depth
        ) {
            current.lines.push(line);
            continue;
        }
        const value = (heading ?? trimmed).replace(/^\*\*(.*?)\*\*$/, '$1');
        const key = value.toLowerCase().replace(/:$/, '');
        const standard = Object.hasOwn(headings, key)
            ? headings[key]
            : undefined;
        if (
            heading &&
            groups.length === 1 &&
            groups[0].lines.length === 0 &&
            !standard &&
            /^#\s/.test(trimmed)
        ) {
            groups[0].lines.push(heading);
        } else if (standard || heading) {
            groups.push({ title: standard ?? heading!, depth, lines: [] });
        } else {
            groups.at(-1)?.lines.push(line);
        }
    }

    function addSection(title: string, text: string) {
        if (!text.trim()) return;
        if (draft.custom_sections.length >= importLimits.section) {
            limited = true;
            return;
        }
        draft.custom_sections.push({
            id: crypto.randomUUID(),
            title: limitedText(title, importLimits.sectionTitle),
            body: limitedText(text.trim(), importLimits.body),
        });
    }

    const contact: Array<[ContactKey, RegExp]> = [
        ['email', /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i],
        ['phone', /(?:^|\s)(\+?\d[\d ().-]{6,}\d)(?=\s|$)/],
        ['location', /^(?:location|address)\s*:\s*(.+)$/i],
    ];

    function addLink(link: string, name: string) {
        const label = name.trim();
        const index = draft.basics.websites.indexOf(link);
        if (index >= 0) {
            if (label && !draft.basics.website_labels[index]) {
                draft.basics.website_labels[index] = limitedText(
                    label,
                    websiteLabelLength,
                );
            }
        } else if (
            link.length > websiteLength ||
            draft.basics.websites.length >= websiteLimit
        ) {
            limited = true;
        } else {
            draft.basics.websites.push(link);
            draft.basics.website_labels.push(
                limitedText(label, websiteLabelLength),
            );
        }
        return ' ';
    }

    const remainingHeader: string[] = [];
    for (const group of groups.filter(
        ({ title }) => title === '' || title === 'Contact',
    )) {
        for (const raw of group.lines) {
            let line = noBullets(raw);
            if (!line) continue;
            line = line.replace(
                /\[([^\]]*)\]\((https?:\/\/[^\s()<>]+)\)|(https?:\/\/[^\s<>()|]+)/gi,
                (
                    _,
                    label: string | undefined,
                    namedUrl: string | undefined,
                    plainUrl: string | undefined,
                ) =>
                    namedUrl
                        ? addLink(
                              namedUrl,
                              label === namedUrl ? '' : (label ?? ''),
                          )
                        : addLink((plainUrl ?? '').replace(/[.,;]+$/, ''), ''),
            );
            for (const [key, pattern] of contact) {
                const match = line.match(pattern);
                if (
                    match &&
                    !draft.basics[key] &&
                    (key !== 'phone' ||
                        (match[0].match(/\d/g)?.length ?? 0) >= 8)
                ) {
                    const field = contactFields.find(
                        (field) => field.key === key,
                    )!;
                    draft.basics[key] = limitedText(
                        (match[1] ?? match[0]).trim().replace(/[.,;]+$/, ''),
                        field.max,
                    );
                    line = line.replace(match[0], ' ').trim();
                }
            }
            line = line
                .replace(/^(?:email|phone|website)\s*:\s*$/i, '')
                .replace(/^[\s·|;,]+|[\s·|;,]+$/g, '');
            if (!line) continue;
            if (
                !draft.basics.name &&
                group.title === '' &&
                /^[\p{L}\p{M}][\p{L}\p{M} .’'-]+$/u.test(line) &&
                line.split(/\s+/).length <= 6
            ) {
                draft.basics.name = limitedText(line, 120);
            } else {
                remainingHeader.push(line);
            }
        }
    }
    const summaries: string[] = [];
    const skills: string[] = [];
    for (const { title, lines } of groups) {
        const content = lines.join('\n').trim();
        if (!content || title === '' || title === 'Contact') continue;

        if (isRestricted(title)) {
            restrictedSections = true;
        } else if (title === 'Summary') {
            summaries.push(content);
        } else if (title === 'Skills') {
            skills.push(
                ...lines.flatMap((line) =>
                    noBullets(line)
                        .split(/[·•|,;]/)
                        .map((skill) => skill.trim())
                        .filter(Boolean),
                ),
            );
        } else if (title === 'Experience') {
            const { roles, notes } = parseWorkExperience(lines);
            for (const role of roles) {
                if (draft.experience.length >= importLimits.experience) {
                    limited = true;
                    notes.push(
                        [
                            role.title,
                            role.company,
                            role.company_address,
                            role.achievements,
                        ]
                            .filter(Boolean)
                            .join('\n'),
                    );
                    continue;
                }
                draft.experience.push({
                    ...role,
                    title: limitedText(role.title, importLimits.title),
                    company: limitedText(role.company, importLimits.title),
                    company_address: limitedText(
                        role.company_address,
                        companyAddressLength,
                    ),
                    achievements: limitedText(
                        role.achievements,
                        importLimits.body,
                    ),
                });
            }
            addSection('Experience notes', notes.join('\n'));
        } else {
            addSection(title, content);
        }
    }
    addSection('Imported notes', remainingHeader.join('\n'));
    draft.summary = limitedText(summaries.join('\n\n'), importLimits.summary);
    const uniqueSkills = [...new Set(skills)];
    if (uniqueSkills.length > importLimits.skills) limited = true;
    draft.skills = uniqueSkills
        .slice(0, importLimits.skills)
        .map((skill) => limitedText(skill, importLimits.skill))
        .join('\n');
    draft.title = limitedText(
        filename.replace(/\.(pdf|md)$/i, '').trim() || 'Imported document',
        importLimits.title,
    );
    return { draft, limited, restrictedSections };
}
