import { Head, Link, usePage } from '@inertiajs/react';
import AuditController from '@/actions/App/Http/Controllers/Admin/AuditController';
import AdminCompanyController from '@/actions/App/Http/Controllers/Admin/CompanyController';
import CompanyController from '@/actions/App/Http/Controllers/Companies/CompanyController';
import DashboardController from '@/actions/App/Http/Controllers/Companies/DashboardController';
import SupportRaffleController from '@/actions/App/Http/Controllers/Support/RaffleController';
import SupportReportController from '@/actions/App/Http/Controllers/Support/ReportController';
import { dashboard, login, register } from '@/routes';
import { recover } from '@/routes/purchases';

type Props = {
    staff: { admin: boolean; support: boolean };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Landing({ staff }: Props) {
    const { auth, myCompanies, name } = usePage().props;

    return (
        <>
            <Head title="Início">
                <meta
                    name="description"
                    content="Plataforma para organizadores criarem a página do sorteio, reservarem os números e acompanharem as vendas."
                />
            </Head>

            <h1>{name}</h1>

            <p>
                Plataforma para quem organiza um sorteio: criar a página,
                reservar os números, acompanhar as vendas e registrar o
                resultado, tudo por um link que o próprio organizador
                compartilha.
            </p>
            <p>
                A plataforma não faz o sorteio e não divulga sorteios. Quem
                organiza responde pelo sorteio dele.
            </p>

            <h2>Para quem organiza</h2>
            {auth.user ? (
                <>
                    <p>
                        Você entrou como <strong>{auth.user.name}</strong>.
                    </p>
                    <p>
                        <Link href={dashboard()}>Abrir o meu painel</Link> ·{' '}
                        <Link href={CompanyController.create()}>
                            Criar outra empresa
                        </Link>
                    </p>
                    {myCompanies.length > 1 && (
                        <ul>
                            {myCompanies.map((company) => (
                                <li key={company.slug}>
                                    {company.can_operate ? (
                                        <Link
                                            href={DashboardController(
                                                company.slug,
                                            )}
                                        >
                                            {company.name}
                                        </Link>
                                    ) : (
                                        `${company.name} · ${company.status_label}`
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            ) : (
                <p>
                    <Link href={login()}>Entrar</Link> ·{' '}
                    <Link href={register()}>Criar uma conta</Link>
                </p>
            )}

            <h2>Para quem comprou</h2>
            <p>
                Cada sorteio tem o próprio link, que o organizador compartilha.
                Já comprou e perdeu o link da compra?{' '}
                <Link href={recover()}>Reenviar meus bilhetes</Link>
            </p>

            {(staff.admin || staff.support) && (
                <>
                    <h2>Equipe da plataforma</h2>
                    <ul>
                        {staff.admin && (
                            <>
                                <li>
                                    <Link href={AdminCompanyController.index()}>
                                        Administração: contas
                                    </Link>
                                </li>
                                <li>
                                    <Link href={AuditController.index()}>
                                        Administração: auditoria
                                    </Link>
                                </li>
                            </>
                        )}
                        {staff.support && (
                            <>
                                <li>
                                    <Link
                                        href={SupportRaffleController.index()}
                                    >
                                        Suporte: sorteios
                                    </Link>
                                </li>
                                <li>
                                    <Link
                                        href={SupportReportController.index()}
                                    >
                                        Suporte: denúncias
                                    </Link>
                                </li>
                            </>
                        )}
                    </ul>
                </>
            )}
        </>
    );
}
