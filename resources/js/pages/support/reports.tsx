import { Form, Head, Link } from '@inertiajs/react';
import CompanyController from '@/actions/App/Http/Controllers/Admin/CompanyController';
import ReportController from '@/actions/App/Http/Controllers/Support/ReportController';

type Report = {
    id: number;
    raffle: {
        id: number;
        prize_name: string;
        slug: string;
        status_label: string;
        company_name: string;
        company_slug: string;
        company_status_label: string;
        open_reports: number;
    };
    reason_label: string;
    message: string;
    reporter_email: string | null;
    status: string;
    status_label: string;
    created_at: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    can_review: boolean;
};

type Props = {
    reports: Report[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
    filter: { status: string };
    canManageAccounts: boolean;
    statuses: { value: string; label: string }[];
    decisions: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function SupportReports({
    reports,
    pagination,
    filter,
    statuses,
    decisions,
    canManageAccounts,
}: Props) {
    return (
        <>
            <Head title="Suporte: denúncias" />

            <h1>Suporte: denúncias</h1>

            <Form {...ReportController.index.form()}>
                <p>
                    <select name="status" defaultValue={filter.status}>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>{' '}
                    <button type="submit">Filtrar</button>
                </p>
            </Form>

            {reports.length === 0 && <p>Nenhuma denúncia nesta fila.</p>}

            {reports.map((report) => (
                <section key={report.id}>
                    <h2>
                        {report.raffle.prize_name} ({report.raffle.slug})
                    </h2>
                    <p>
                        {report.raffle.company_name} (
                        {report.raffle.company_status_label}) · sorteio:{' '}
                        {report.raffle.status_label}
                        {report.status === 'open' &&
                            report.raffle.open_reports > 1 &&
                            ` · ${report.raffle.open_reports} denúncias abertas sobre este sorteio`}
                        {canManageAccounts && report.status === 'escalated' && (
                            <>
                                {' · '}
                                <Link
                                    href={CompanyController.index({
                                        query: {
                                            q: report.raffle.company_slug,
                                        },
                                    })}
                                >
                                    Abrir a conta no Admin
                                </Link>
                            </>
                        )}
                    </p>
                    <p>
                        <strong>{report.reason_label}</strong>
                        {report.created_at &&
                            ` · ${new Date(report.created_at).toLocaleString('pt-BR')}`}
                        {report.reporter_email && ` · ${report.reporter_email}`}
                    </p>
                    <p>{report.message}</p>

                    {report.can_review ? (
                        <Form
                            {...ReportController.review.form({
                                report: report.id,
                            })}
                        >
                            {({ errors, processing }) => (
                                <>
                                    <p>
                                        <label
                                            htmlFor={`decision_${report.id}`}
                                        >
                                            Decisão
                                        </label>{' '}
                                        <select
                                            id={`decision_${report.id}`}
                                            name="decision"
                                            defaultValue=""
                                        >
                                            <option value="" disabled>
                                                Escolha
                                            </option>
                                            {decisions.map((decision) => (
                                                <option
                                                    key={decision.value}
                                                    value={decision.value}
                                                >
                                                    {decision.label}
                                                </option>
                                            ))}
                                        </select>
                                        {errors.decision && (
                                            <span> {errors.decision}</span>
                                        )}
                                    </p>
                                    <p>
                                        <label htmlFor={`note_${report.id}`}>
                                            Por quê (o Admin lê)
                                        </label>
                                        <br />
                                        <textarea
                                            id={`note_${report.id}`}
                                            name="review_note"
                                            rows={3}
                                            cols={50}
                                            maxLength={500}
                                        />
                                        {errors.review_note && (
                                            <span> {errors.review_note}</span>
                                        )}
                                    </p>
                                    {report.raffle.open_reports > 1 && (
                                        <p>
                                            <input
                                                type="hidden"
                                                name="apply_to_raffle"
                                                value="0"
                                            />
                                            <label>
                                                <input
                                                    type="checkbox"
                                                    name="apply_to_raffle"
                                                    value="1"
                                                />{' '}
                                                Aplicar a todas as{' '}
                                                {report.raffle.open_reports}{' '}
                                                denúncias abertas deste sorteio
                                            </label>
                                        </p>
                                    )}
                                    {errors.report && <p>{errors.report}</p>}
                                    <button type="submit" disabled={processing}>
                                        Registrar análise
                                    </button>
                                </>
                            )}
                        </Form>
                    ) : (
                        <p>
                            {report.status_label} por{' '}
                            {report.reviewed_by ?? '—'}
                            {report.reviewed_at &&
                                ` em ${new Date(report.reviewed_at).toLocaleString('pt-BR')}`}
                            : {report.review_note}
                        </p>
                    )}
                </section>
            ))}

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
