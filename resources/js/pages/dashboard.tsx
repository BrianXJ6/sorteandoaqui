import { Form, Head, Link } from '@inertiajs/react';
import LeaveCompanyController from '@/actions/App/Http/Controllers/Companies/LeaveCompanyController';
import TeamController from '@/actions/App/Http/Controllers/Companies/TeamController';
import CompanyProfileController from '@/actions/App/Http/Controllers/Companies/CompanyProfileController';
import ReceivingAccountController from '@/actions/App/Http/Controllers/Companies/ReceivingAccountController';
import RaffleController from '@/actions/App/Http/Controllers/Raffles/RaffleController';
import RaffleDetailsController from '@/actions/App/Http/Controllers/Raffles/RaffleDetailsController';
import RaffleSalesController from '@/actions/App/Http/Controllers/Raffles/RaffleSalesController';
import CompanySwitcher from '@/components/company-switcher';
import { PlaceholderPattern } from '@/components/ui/placeholder-pattern';
import { dashboard } from '@/routes';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    canManage: boolean;
    canManageTeam: boolean;
    profileComplete: boolean;
    raffles: {
        id: number;
        prize_name: string;
        status_label: string;
        has_sales: boolean;
        to_check: number;
        tier_label: string | null;
    }[];
};

export default function Dashboard({
    company,
    canManage,
    canManageTeam,
    profileComplete,
    raffles,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <CompanySwitcher />
                <h1 className="text-xl font-semibold">{company.name}</h1>
                {raffles.length === 0 ? (
                    <div>
                        <p>Você ainda não possui nenhum sorteio ativo.</p>
                        <Link
                            href={RaffleDetailsController.create(company.slug)}
                        >
                            Criar meu primeiro sorteio grátis
                        </Link>
                    </div>
                ) : (
                    <div>
                        <Link
                            href={RaffleDetailsController.create(company.slug)}
                        >
                            Novo sorteio
                        </Link>
                        <ul>
                            {raffles.map((raffle) => (
                                <li key={raffle.id}>
                                    <Link
                                        href={RaffleController.show({
                                            company: company.slug,
                                            raffle: raffle.id,
                                        })}
                                    >
                                        {raffle.prize_name}
                                    </Link>{' '}
                                    · {raffle.status_label}
                                    {raffle.tier_label &&
                                        ` · ${raffle.tier_label}`}
                                    {raffle.has_sales && (
                                        <>
                                            {' · '}
                                            <Link
                                                href={RaffleSalesController.index(
                                                    {
                                                        company: company.slug,
                                                        raffle: raffle.id,
                                                    },
                                                )}
                                            >
                                                Vendas
                                            </Link>
                                        </>
                                    )}
                                    {raffle.to_check > 0 &&
                                        ` · ${raffle.to_check} para conferir`}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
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
                        {canManageTeam && (
                            <Link href={TeamController.index(company.slug)}>
                                Equipe
                            </Link>
                        )}
                    </>
                )}
                {!canManageTeam && (
                    <Form
                        {...LeaveCompanyController.form(company.slug)}
                        onSubmit={(event) => {
                            if (
                                !window.confirm(
                                    `Sair da empresa ${company.name}? Os sorteios continuam com ela, e para voltar será preciso um novo convite.`,
                                )
                            ) {
                                event.preventDefault();
                            }
                        }}
                    >
                        <button type="submit">Sair desta empresa</button>
                    </Form>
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
