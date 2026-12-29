import { Head, Link } from '@inertiajs/react';
import AuditController from '@/actions/App/Http/Controllers/Admin/AuditController';
import CompanyController from '@/actions/App/Http/Controllers/Admin/CompanyController';

type Audit = {
    id: number;
    when: string | null;
    who: string | null;
    event: string;
    kind: 'company' | 'raffle';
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
    filter: { kind: 'company' | 'raffle' | null };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Audits({ audits, pagination, filter }: Props) {
    return (
        <>
            <Head title="Administração: auditoria" />

            <h1>Administração: auditoria</h1>

            <p>
                <Link href={CompanyController.index()}>Contas</Link> ·{' '}
                <Link href={AuditController.index()}>Tudo</Link> ·{' '}
                <Link
                    href={AuditController.index({ query: { kind: 'company' } })}
                >
                    Só contas
                </Link>{' '}
                ·{' '}
                <Link
                    href={AuditController.index({ query: { kind: 'raffle' } })}
                >
                    Só sorteios
                </Link>
                {filter.kind &&
                    ` (filtro: ${filter.kind === 'company' ? 'contas' : 'sorteios'})`}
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
