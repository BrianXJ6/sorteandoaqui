export type CompanyOption = {
    name: string;
    slug: string;
    status: 'active' | 'suspended' | 'blocked';
    status_label: string;
    status_reason: string | null;
    can_operate: boolean;
};
