import { Form, Head, Link } from '@inertiajs/react';
import AuditController from '@/actions/App/Http/Controllers/Admin/AuditController';
import CompanyController from '@/actions/App/Http/Controllers/Admin/CompanyController';
import CompanyStatusController from '@/actions/App/Http/Controllers/Admin/CompanyStatusController';

type Company = {
    name: string;
    slug: string;
    owner_name: string | null;
    owner_email: string | null;
    status: 'active' | 'suspended' | 'blocked';
    status_label: string;
    status_reason: string | null;
    raffles_count: number;
    created_at: string | null;
};

type Props = {
    companies: Company[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
    filter: { status: string | null; q: string };
    statuses: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function AdminCompanies({
    companies,
    pagination,
    filter,
    statuses,
}: Props) {
    return (
        <>
            <Head title="Administração: contas" />

            <h1>Administração: contas</h1>

            <p>
                <Link href={AuditController.index()}>Auditoria</Link>
            </p>

            <Form {...CompanyController.index.form()}>
                <p>
                    <label htmlFor="q">
                        Buscar por nome, endereço ou e-mail
                    </label>
                    <br />
                    <input id="q" name="q" defaultValue={filter.q} />{' '}
                    <select name="status" defaultValue={filter.status ?? ''}>
                        <option value="">Todos os status</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>{' '}
                    <button type="submit">Filtrar</button>
                </p>
            </Form>

            {companies.length === 0 && <p>Nenhuma conta encontrada.</p>}

            <table>
                <tbody>
                    {companies.map((company) => (
                        <tr key={company.slug}>
                            <td>
                                <strong>{company.name}</strong>
                                <br />
                                {company.slug}
                                <br />
                                {company.owner_name} · {company.owner_email}
                            </td>
                            <td>
                                {company.raffles_count}{' '}
                                {company.raffles_count === 1
                                    ? 'sorteio'
                                    : 'sorteios'}
                                <br />
                                <strong>{company.status_label}</strong>
                                {company.status_reason &&
                                    ` · ${company.status_reason}`}
                            </td>
                            <td>
                                <Form
                                    {...CompanyStatusController.form({
                                        managedCompany: company.slug,
                                    })}
                                    onSubmit={(event) => {
                                        const field =
                                            event.currentTarget.elements.namedItem(
                                                'status',
                                            );
                                        const chosen =
                                            field instanceof HTMLSelectElement
                                                ? field.value
                                                : '';
                                        const status = statuses.find(
                                            (item) => item.value === chosen,
                                        );

                                        if (
                                            !window.confirm(
                                                `Mudar a conta ${company.name} para "${status?.label ?? ''}"? O organizador e os compradores sentem isso na hora.`,
                                            )
                                        ) {
                                            event.preventDefault();
                                        }
                                    }}
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <select
                                                name="status"
                                                defaultValue={company.status}
                                            >
                                                {statuses.map((status) => (
                                                    <option
                                                        key={status.value}
                                                        value={status.value}
                                                    >
                                                        {status.label}
                                                    </option>
                                                ))}
                                            </select>{' '}
                                            <input
                                                name="reason"
                                                maxLength={500}
                                                placeholder="Motivo (obrigatório ao suspender ou bloquear)"
                                                defaultValue={
                                                    company.status_reason ?? ''
                                                }
                                            />{' '}
                                            <button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                Salvar
                                            </button>
                                            {errors.status && (
                                                <p>{errors.status}</p>
                                            )}
                                            {errors.reason && (
                                                <p>{errors.reason}</p>
                                            )}
                                        </>
                                    )}
                                </Form>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <p>
                {pagination.previous_url && (
                    <Link href={pagination.previous_url}>Anterior</Link>
                )}{' '}
                Página {pagination.current_page} de {pagination.last_page}{' '}
                {pagination.next_url && (
                    <Link href={pagination.next_url}>Próxima</Link>
                )}
            </p>
        </>
    );
}
