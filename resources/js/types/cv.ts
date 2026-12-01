export type CvField = {
    label: string;
    type: 'text' | 'textarea' | 'url' | 'month' | 'date' | 'year';
    max?: number;
    required?: boolean;
};
export type CvFields = Record<string, Record<string, CvField>>;
export type CvGroups = Record<string, [title: string, item: string]>;
export type CvLayoutSection = { key: string; title: string; hidden: boolean };
export type CvValues = Record<string, string | boolean> & { hidden: boolean };
export type CvEntry = CvValues & { id: string };
export type CvDraft = {
    [key: string]: CvValues | CvEntry[] | CvLayoutSection[];
    profile: CvValues;
    layout: CvLayoutSection[];
    projects: CvEntry[];
    certifications: CvEntry[];
};

export function cvEntries(draft: CvDraft, key: string): CvEntry[] {
    return (draft[key] ?? []) as CvEntry[];
}

export function cvHeading(key: string) {
    return key === 'projects' ? 'name' : 'title';
}

export function chronological<T extends object>(entries: T[]): T[] {
    const date = (entry: T) => {
        const values = entry as Record<string, unknown>;
        if (values.current === true) return '9999';
        return (
            ['end_date', 'start_date', 'issued_on', 'date', 'year']
                .map((key) => {
                    const value = values[key];
                    return typeof value === 'string' ? value : '';
                })
                .sort()
                .at(-1) ?? ''
        );
    };
    return [...entries].sort((a, b) => date(b).localeCompare(date(a)));
}
export const cvVariantLabels = {
    professional: 'Professional CV',
    academic: 'Academic CV',
} as const;
export type CvVariant = keyof typeof cvVariantLabels;
