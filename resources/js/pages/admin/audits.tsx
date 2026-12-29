import { Form, Head, Link } from '@inertiajs/react';
import AuditController from '@/actions/App/Http/Controllers/Admin/AuditController';
import CompanyController from '@/actions/App/Http/Controllers/Admin/CompanyController';

type Audit = {
    id: number;
    when: string | null;
    who: string | null;
    event: string;
    kind: 'company' | 'raffle' | 'purchase' | 'receiving_account';
    subject: { name: string; detail: string | null };
    before: Record<string, unknown> | null;
    after: Record<string, unknown>;
    reason: string | null;
};

type Props = {
    audits: Audit[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
    filter: {
        kind: string | null;
        q: string;
        from: string | null;
        to: string | null;
    };
    kinds: { value: string; label: string }[];
    exportLimit: number;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Audits({
    audits,
    pagination,
    filter,
    kinds,
    exportLimit,
}: Props) {
    return (
        <>
            <Head title="Administração: auditoria" />

            <h1>Administração: auditoria</h1>

            <p>
                <Link href={CompanyController.index()}>Contas</Link>
            </p>

            <Form {...AuditController.index.form()}>
                {({ errors }) => (
                    <>
                        <p>
                            <label htmlFor="kind">Assunto</label>{' '}
                            <select
                                id="kind"
                                name="kind"
                                defaultValue={filter.kind ?? ''}
                            >
                                <option value="">Tudo</option>
                                {kinds.map((kind) => (
                                    <option key={kind.value} value={kind.value}>
                                        {kind.label}
                                    </option>
                                ))}
                            </select>{' '}
                            <label htmlFor="q">Quem fez (nome ou e-mail)</label>{' '}
                            <input
                                id="q"
                                name="q"
                                defaultValue={filter.q}
                                maxLength={100}
                            />
                        </p>
                        <p>
                            <label htmlFor="from">De</label>{' '}
                            <input
                                id="from"
                                name="from"
                                type="date"
                                defaultValue={filter.from ?? ''}
                            />{' '}
                            <label htmlFor="to">até</label>{' '}
                            <input
                                id="to"
                                name="to"
                                type="date"
                                defaultValue={filter.to ?? ''}
                            />{' '}
                            <button type="submit">Filtrar</button>
                            {errors.to && <span> {errors.to}</span>}
                            {errors.from && <span> {errors.from}</span>}
                        </p>
                    </>
                )}
            </Form>

            <p>
                <a
                    href={AuditController.export.url({
                        query: Object.fromEntries(
                            Object.entries(filter).filter(
                                ([, value]) => value !== null && value !== '',
                            ),
                        ),
                    })}
                >
                    Baixar esta busca em CSV (até {exportLimit} linhas)
                </a>
            </p>

            {audits.length === 0 && <p>Nada registrado ainda.</p>}

            <table>
                <tbody>
                    {audits.map((audit) => (
                        <tr key={audit.id}>
                            <td>
                                {audit.when &&
                                    new Date(audit.when).toLocaleString(
                                        'pt-BR',
                                    )}
                            </td>
                            <td>{audit.who ?? 'sistema'}</td>
                            <td>
                                <strong>{audit.event}</strong>
                                <br />
                                {audit.subject.name}
                                {audit.subject.detail &&
                                    ` (${audit.subject.detail})`}
                            </td>
                            <td>
                                {audit.before && (
                                    <>
                                        antes: {JSON.stringify(audit.before)}
                                        <br />
                                    </>
                                )}
                                depois: {JSON.stringify(audit.after)}
                                {audit.reason && (
                                    <>
                                        <br />
                                        motivo: {audit.reason}
                                    </>
                                )}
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
