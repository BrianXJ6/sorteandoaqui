import { Form, Head, Link } from '@inertiajs/react';
import LeaveCompanyController from '@/actions/App/Http/Controllers/Companies/LeaveCompanyController';
import CompanySwitcher from '@/components/company-switcher';

type Props = {
    company: { name: string; slug: string };
    status: { value: 'suspended' | 'blocked'; label: string };
    reason: string | null;
    canLeave: boolean;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function CompanyUnavailable({
    company,
    status,
    reason,
    canLeave,
}: Props) {
    return (
        <>
            <Head title="Conta indisponível" />

            <CompanySwitcher />

            <h1>{company.name}</h1>
            <p>
                Esta conta está <strong>{status.label.toLowerCase()}</strong> e
                não pode ser usada por enquanto.
            </p>

            {reason && (
                <p>
                    Motivo informado pelo atendimento: <em>{reason}</em>
                </p>
            )}

            <p>
                Se você acha que isso foi um engano, fale com o atendimento da
                SorteandoAqui.
            </p>

            {canLeave && (
                <Form
                    {...LeaveCompanyController.form(company.slug)}
                    onSubmit={(event) => {
                        if (
                            !window.confirm(
                                `Sair da empresa ${company.name}? Para voltar será preciso um novo convite.`,
                            )
                        ) {
                            event.preventDefault();
                        }
                    }}
                >
                    <button type="submit">Sair desta empresa</button>
                </Form>
            )}

            <p>
                <Link href="/">Voltar ao início</Link>
            </p>
        </>
    );
}
