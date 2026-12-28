import { Form, Head, Link } from '@inertiajs/react';
import ReceivingAccountController from '@/actions/App/Http/Controllers/Companies/ReceivingAccountController';
import ActivationController from '@/actions/App/Http/Controllers/Raffles/ActivationController';
import PublishRaffleController from '@/actions/App/Http/Controllers/Raffles/PublishRaffleController';
import RaffleDetailsController from '@/actions/App/Http/Controllers/Raffles/RaffleDetailsController';
import RaffleNumbersController from '@/actions/App/Http/Controllers/Raffles/RaffleNumbersController';
import RafflePreviewController from '@/actions/App/Http/Controllers/Raffles/RafflePreviewController';
import RaffleReceivingAccountController from '@/actions/App/Http/Controllers/Raffles/RaffleReceivingAccountController';
import RafflePackagesController from '@/actions/App/Http/Controllers/Raffles/RafflePackagesController';
import RafflePrizesController from '@/actions/App/Http/Controllers/Raffles/RafflePrizesController';
import RaffleRulesController from '@/actions/App/Http/Controllers/Raffles/RaffleRulesController';
import RaffleSalesController from '@/actions/App/Http/Controllers/Raffles/RaffleSalesController';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    raffle: {
        id: number;
        prize_name: string;
        description: string | null;
        total_numbers: number | null;
        number_price: string | null;
        modality_label: string | null;
        tier_label: string | null;
        has_packages: boolean;
        can_have_extra_prizes: boolean;
        activation_fee: string | null;
        activation_fee_is_paid: boolean;
        potential_revenue: string | null;
        reservation_expiry_hours: number;
        max_simultaneous_reservations: number;
        expected_draw_date: string | null;
        receiving_account_id: number | null;
        can_preview: boolean;
        public_url: string | null;
        is_draft: boolean;
        is_closed: boolean;
        is_cancelled: boolean;
    };
    accounts: { id: number; name: string }[];
    canManageAccounts: boolean;
    pixKeyTypes: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function ShowRaffle({
    company,
    raffle,
    accounts,
    canManageAccounts,
    pixKeyTypes,
}: Props) {
    const target = { company: company.slug, raffle: raffle.id };

    return (
        <>
            <Head title="Revisão do sorteio" />

            <h1>{raffle.prize_name}</h1>

            {raffle.is_draft ? (
                <p>Rascunho: confira os dados antes de publicar.</p>
            ) : raffle.is_closed ? (
                <p>Sorteio encerrado: o resultado já foi registrado.</p>
            ) : raffle.is_cancelled ? (
                <p>Sorteio cancelado: as vendas pararam.</p>
            ) : (
                <p>Seu sorteio está no ar.</p>
            )}

            {raffle.public_url && (
                <p>
                    Link para compartilhar:{' '}
                    <a href={raffle.public_url}>{raffle.public_url}</a>
                </p>
            )}

            {!raffle.is_draft && (
                <p>
                    <Link href={RaffleSalesController.index(target)}>
                        Ver as vendas
                    </Link>
                </p>
            )}

            {raffle.can_preview && (
                <p>
                    <Link href={RafflePreviewController(target)}>
                        Ver como o comprador vai ver
                    </Link>
                </p>
            )}

            <ul>
                <li>
                    Descrição: {raffle.description ?? '—'}{' '}
                    <Link href={RaffleDetailsController.edit(target)}>
                        Editar
                    </Link>
                </li>
                <li>
                    Números: {raffle.total_numbers ?? '—'} · Valor: R${' '}
                    {raffle.number_price ?? '—'} ·{' '}
                    {raffle.modality_label ?? '—'}{' '}
                    <Link href={RaffleNumbersController.edit(target)}>
                        Editar
                    </Link>
                </li>
                <li>
                    Faixa: {raffle.tier_label ?? '—'} · Faturamento potencial:
                    R$ {raffle.potential_revenue ?? '—'}
                </li>
                <li>
                    Reserva garantida por {raffle.reservation_expiry_hours}h ·
                    Limite por comprador: {raffle.max_simultaneous_reservations}{' '}
                    · Data prevista: {raffle.expected_draw_date ?? 'sem data'}{' '}
                    <Link href={RaffleRulesController.edit(target)}>
                        Editar
                    </Link>
                </li>
                {raffle.has_packages && (
                    <li>
                        Pacotes de cotas e promoções:{' '}
                        <Link href={RafflePackagesController.edit(target)}>
                            {raffle.is_draft ? 'Editar' : 'Ver'}
                        </Link>
                    </li>
                )}
                {raffle.can_have_extra_prizes && (
                    <li>
                        Prêmios extras (cota premiada e ranking):{' '}
                        <Link href={RafflePrizesController.edit(target)}>
                            {raffle.is_draft ? 'Editar' : 'Ver'}
                        </Link>
                    </li>
                )}
            </ul>

            <h2>Recebendo em</h2>

            {accounts.length > 0 ? (
                <Form {...RaffleReceivingAccountController.update.form(target)}>
                    {({ errors, processing }) => (
                        <>
                            <select
                                name="receiving_account_id"
                                defaultValue={raffle.receiving_account_id ?? ''}
                                disabled={!raffle.is_draft}
                            >
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                    </option>
                                ))}
                            </select>
                            {raffle.is_draft && (
                                <button type="submit" disabled={processing}>
                                    Trocar
                                </button>
                            )}
                            {errors.receiving_account_id && (
                                <span> {errors.receiving_account_id}</span>
                            )}
                        </>
                    )}
                </Form>
            ) : canManageAccounts ? (
                <>
                    <p>
                        Cadastre a conta onde você recebe o dinheiro das vendas.
                    </p>
                    <Form
                        {...ReceivingAccountController.store.form(company.slug)}
                    >
                        {({ errors, processing }) => (
                            <>
                                <p>
                                    <input
                                        name="name"
                                        placeholder="Nome da conta"
                                        required
                                    />
                                    {errors.name && <span> {errors.name}</span>}
                                </p>
                                <p>
                                    <select name="pix_key_type" required>
                                        {pixKeyTypes.map((type) => (
                                            <option
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        name="pix_key"
                                        placeholder="Chave Pix"
                                        required
                                    />
                                    {errors.pix_key && (
                                        <span> {errors.pix_key}</span>
                                    )}
                                </p>
                                <p>
                                    <input
                                        name="holder_name"
                                        placeholder="Nome do titular"
                                        maxLength={25}
                                        required
                                    />
                                    <input
                                        name="city"
                                        placeholder="Cidade"
                                        maxLength={15}
                                        required
                                    />
                                </p>
                                <button type="submit" disabled={processing}>
                                    Cadastrar conta
                                </button>
                            </>
                        )}
                    </Form>
                </>
            ) : (
                <p>
                    A empresa ainda não tem conta de recebimento. Peça ao dono
                    para cadastrar uma.
                </p>
            )}

            {raffle.is_draft &&
                raffle.activation_fee &&
                !raffle.activation_fee_is_paid && (
                    <p>
                        Este sorteio precisa da taxa de ativação de R${' '}
                        {raffle.activation_fee}.{' '}
                        <Link href={ActivationController.show(target)}>
                            Pagar a taxa e publicar
                        </Link>
                    </p>
                )}

            {raffle.is_draft &&
                (!raffle.activation_fee || raffle.activation_fee_is_paid) && (
                    <Form {...PublishRaffleController.form(target)}>
                        {({ errors, processing }) => (
                            <>
                                <button type="submit" disabled={processing}>
                                    Publicar sorteio
                                </button>
                                {errors.raffle && <p>{errors.raffle}</p>}
                                {errors.total_numbers && (
                                    <p>{errors.total_numbers}</p>
                                )}
                                {errors.receiving_account_id && (
                                    <p>{errors.receiving_account_id}</p>
                                )}
                            </>
                        )}
                    </Form>
                )}
        </>
    );
}
