import type { Auth } from '@/types/auth';
import type { CompanyOption } from '@/types/company';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            myCompanies: CompanyOption[];
            currentCompany: string | null;
            [key: string]: unknown;
        };
    }
}
