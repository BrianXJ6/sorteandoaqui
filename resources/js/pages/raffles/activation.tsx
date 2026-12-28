import { Form, Head, Link, usePoll } from '@inertiajs/react';
import ActivationController from '@/actions/App/Http/Controllers/Raffles/ActivationController';
import RaffleController from '@/actions/App/Http/Controllers/Raffles/RaffleController';

type Charge = {
    status: string;
    amount: string;
    expires_at: string;
    is_payable: boolean;
    qr_code: string | null;
    qr_svg: string | null;
    ticket_url: string | null;
};

type Props = {
    company: { name: string; slug: string };
    raffle: { id: number; prize_name: string };
    fee: string | null;
    paid: boolean;
    charge: Charge | null;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Activation({
    company,
    raffle,
    fee,
    paid,
    charge,
}: Props) {
    const target = { company: company.slug, raffle: raffle.id };

    // While there is a PIX to pay, look again every few seconds: the notification of the
    // gateway or the check of the server publishes the raffle and this page leaves by itself.
    usePoll(
        5000,
        { only: ['charge', 'paid'] },
        { autoStart: charge?.is_payable ?? false },
    );

    return (
        <>
            <Head title="Taxa de ativação" />

            <h1>Taxa de ativação: {raffle.prize_name}</h1>

            <p>
                <Link href={RaffleController.show(target)}>
                    Voltar para o sorteio
                </Link>
            </p>

            {paid && (
                <>
                    <p>
                        A taxa já foi paga, mas o sorteio ainda não foi
                        publicado. Volte para o sorteio, confira o que falta
                        (por exemplo, uma conta de recebimento) e publique de
                        novo, sem pagar outra vez.
                    </p>
                </>
            )}

            {!paid && charge?.is_payable && (
                <>
                    <p>
                        Pague R$ {charge.amount} por PIX para colocar o sorteio
                        no ar. A página confere o pagamento sozinha e publica o
                        sorteio assim que ele for confirmado.
                    </p>
                    {charge.qr_svg && (
                        <div
                            dangerouslySetInnerHTML={{ __html: charge.qr_svg }}
                        />
                    )}
                    {charge.qr_code && (
                        <p>
                            Copia e cola:
                            <br />
                            <textarea
                                readOnly
                                rows={4}
                                cols={50}
                                value={charge.qr_code}
                            />
                            <br />
                            <button
                                type="button"
                                onClick={() =>
                                    navigator.clipboard.writeText(
                                        charge.qr_code ?? '',
                                    )
                                }
                            >
                                Copiar código
                            </button>
                        </p>
                    )}
                    <p>
                        O PIX vale até{' '}
                        {new Date(charge.expires_at).toLocaleString('pt-BR')}.
                    </p>
                    {charge.ticket_url && (
                        <p>
                            <a
                                href={charge.ticket_url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Abrir a página do pagamento
                            </a>
                        </p>
                    )}
                    <Form {...ActivationController.verify.form(target)}>
                        {({ errors, processing }) => (
                            <>
                                <button type="submit" disabled={processing}>
                                    Já paguei, conferir agora
                                </button>
                                {errors.payment && <p>{errors.payment}</p>}
                            </>
                        )}
                    </Form>
                </>
            )}

            {!paid && !charge?.is_payable && fee && (
                <Form {...ActivationController.store.form(target)}>
                    {({ errors, processing }) => (
                        <>
                            <p>
                                A taxa de ativação deste sorteio é R$ {fee}.
                                Gere um PIX para pagar.
                            </p>
                            <button type="submit" disabled={processing}>
                                Gerar PIX de R$ {fee}
                            </button>
                            {errors.payment && <p>{errors.payment}</p>}
                            {errors.raffle && <p>{errors.raffle}</p>}
                            {errors.receiving_account_id && (
                                <p>{errors.receiving_account_id}</p>
                            )}
                            {errors.total_numbers && (
                                <p>{errors.total_numbers}</p>
                            )}
                        </>
                    )}
                </Form>
            )}

            {!paid && !charge?.is_payable && !fee && (
                <p>Este sorteio não tem taxa de ativação. Basta publicá-lo.</p>
            )}
        </>
    );
}
