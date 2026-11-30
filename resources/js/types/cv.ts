export type CvSection = 'profile' | 'projects' | 'certifications';
export type CvField = {
    label: string;
    type: 'text' | 'textarea' | 'url' | 'month' | 'date';
    max?: number;
    required?: boolean;
};
export type CvFields = Record<CvSection, Record<string, CvField>>;
export type CvValues = Record<string, string | boolean> & { hidden: boolean };
export type CvEntry = CvValues & { id: string };
export type CvDraft = {
    profile: CvValues;
    projects: CvEntry[];
    certifications: CvEntry[];
};

export const cvEntrySections = [
    { key: 'projects', title: 'Projects', item: 'project', heading: 'name' },
    {
        key: 'certifications',
        title: 'Certifications and Licenses',
        item: 'certification or license',
        heading: 'title',
    },
] as const;
export const cvVariantLabels = {
    professional: 'Professional CV',
    academic: 'Academic CV',
} as const;
export type CvVariant = keyof typeof cvVariantLabels;
