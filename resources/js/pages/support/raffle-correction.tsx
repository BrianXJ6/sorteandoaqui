import { Form, Head, Link } from '@inertiajs/react';
import RaffleController from '@/actions/App/Http/Controllers/Support/RaffleController';
import RaffleCorrectionController from '@/actions/App/Http/Controllers/Support/RaffleCorrectionController';

type Values = {
    prize_name?: string;
    total_numbers?: number;
    number_price_cents?: number;
};

type Props = {
    raffle: {
        id: number;
        prize_name: string;
        status_label: string;
        tier_label: string | null;
        modality_label: string | null;
        total_numbers: number | null;
        number_price: string | null;
        number_price_input: string;
        company_name: string;
        company_status_label: string;
        can_correct: boolean;
    };
    corrections: {
        who: string | null;
        when: string | null;
        before: Values;
        after: Values;
        reason: string | null;
    }[];
    limits: { prize_name: number; reason: number };
};

function describe(values: Values): string {
    return [
        values.prize_name,
        values.total_numbers !== undefined && `${values.total_numbers} números`,
        values.number_price_cents !== undefined &&
            `R$ ${(values.number_price_cents / 100).toFixed(2).replace('.', ',')}`,
    ]
        .filter(Boolean)
        .join(' · ');
}

// Provisional screen: raw markup to prove the flow until the design exists.
export default function SupportRaffleCorrection({
    raffle,
    corrections,
    limits,
}: Props) {
    return (
        <>
            <Head title="Corrigir sorteio" />

            <h1>Corrigir: {raffle.prize_name}</h1>
            <p>
                Conta {raffle.company_name} ({raffle.company_status_label}) ·{' '}
                {raffle.status_label}
                {raffle.tier_label && ` · ${raffle.tier_label}`}
                {raffle.modality_label && ` · ${raffle.modality_label}`}
            </p>

            {raffle.can_correct ? (
                <Form
                    {...RaffleCorrectionController.update.form({
                        raffle: raffle.id,
                    })}
                    onSubmit={(event) => {
                        if (
                            !window.confirm(
                                `Corrigir o sorteio "${raffle.prize_name}"? A correção fica registrada na auditoria com o seu nome.`,
                            )
                        ) {
                            event.preventDefault();
                        }
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            <p>
                                A faixa e a modalidade não mudam, e a quantidade
                                não pode ficar abaixo do que já foi reservado ou
                                vendido. As compras já feitas mantêm o valor.
                            </p>
                            <p>
                                <label htmlFor="prize_name">Prêmio</label>
                                <br />
                                <input
                                    id="prize_name"
                                    name="prize_name"
                                    maxLength={limits.prize_name}
                                    defaultValue={raffle.prize_name}
                                    required
                                />
                                {errors.prize_name && (
                                    <span> {errors.prize_name}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="total_numbers">
                                    Quantidade de números
                                </label>
                                <br />
                                <input
                                    id="total_numbers"
                                    name="total_numbers"
                                    type="number"
                                    min={2}
                                    defaultValue={raffle.total_numbers ?? ''}
                                    required
                                />
                                {errors.total_numbers && (
                                    <span> {errors.total_numbers}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="number_price">
                                    Valor por número (R$)
                                </label>
                                <br />
                                <input
                                    id="number_price"
                                    name="number_price"
                                    defaultValue={raffle.number_price_input}
                                    required
                                />
                                {errors.number_price && (
                                    <span> {errors.number_price}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="reason">
                                    Motivo da correção (fica na auditoria)
                                </label>
                                <br />
                                <textarea
                                    id="reason"
                                    name="reason"
                                    maxLength={limits.reason}
                                    rows={3}
                                    required
                                />
                                {errors.reason && <span> {errors.reason}</span>}
                            </p>
                            {errors.raffle && <p>{errors.raffle}</p>}
                            <button type="submit" disabled={processing}>
                                Registrar correção
                            </button>
                        </>
                    )}
                </Form>
            ) : (
                <p>
                    Este sorteio não pode ser corrigido pelo atendimento: só
                    sorteios no ar podem.
                </p>
            )}

            <h2>Correções já feitas</h2>
            {corrections.length === 0 && <p>Nenhuma correção ainda.</p>}
            <ul>
                {corrections.map((correction) => (
                    <li key={`${correction.when}-${correction.who}`}>
                        {correction.when} · {correction.who ?? 'sistema'}
                        <br />
                        De: {describe(correction.before)}
                        <br />
                        Para: {describe(correction.after)}
                        <br />
                        Motivo: {correction.reason}
                    </li>
                ))}
            </ul>

            <p>
                <Link href={RaffleController.index()}>Voltar à lista</Link>
            </p>
        </>
    );
}
