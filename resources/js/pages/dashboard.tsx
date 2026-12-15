import { Head, Link } from '@inertiajs/react';
import CompanyProfileController from '@/actions/App/Http/Controllers/Companies/CompanyProfileController';
import ReceivingAccountController from '@/actions/App/Http/Controllers/Companies/ReceivingAccountController';
import { PlaceholderPattern } from '@/components/ui/placeholder-pattern';
import { dashboard } from '@/routes';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    canManage: boolean;
    profileComplete: boolean;
};

export default function Dashboard({
    company,
    canManage,
    profileComplete,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <h1 className="text-xl font-semibold">{company.name}</h1>
                {canManage && !profileComplete && (
                    <p>
                        Complete seu perfil: cadastre uma conta de recebimento
                        para publicar seus sorteios.
                    </p>
                )}
                {canManage && (
                    <>
                        <Link
                            href={ReceivingAccountController.index(
                                company.slug,
                            )}
                        >
                            Contas de recebimento
                        </Link>
                        <Link
                            href={CompanyProfileController.edit(company.slug)}
                        >
                            Perfil da empresa
                        </Link>
                    </>
                )}
                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                    <div className="relative aspect-video overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                    <div className="relative aspect-video overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                    <div className="relative aspect-video overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                </div>
                <div className="relative min-h-[100vh] flex-1 overflow-hidden rounded-xl border border-sidebar-border/70 md:min-h-min dark:border-sidebar-border">
                    <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
