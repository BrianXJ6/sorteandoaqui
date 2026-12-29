import { Form, Head, Link } from '@inertiajs/react';
import DashboardController from '@/actions/App/Http/Controllers/Companies/DashboardController';
import TeamController from '@/actions/App/Http/Controllers/Companies/TeamController';

type Props = {
    company: { name: string; slug: string };
    members: { id: number; name: string; email: string; is_owner: boolean }[];
    invitations: {
        id: number;
        email: string;
        expires_at: string;
        expired: boolean;
    }[];
    limit: number;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Team({ company, members, invitations, limit }: Props) {
    return (
        <>
            <Head title="Equipe" />

            <h1>Equipe de {company.name}</h1>

            <p>
                <Link href={DashboardController(company.slug)}>
                    Voltar para o painel
                </Link>
            </p>

            <h2>Pessoas</h2>
            <ul>
                {members.map((member) => (
                    <li key={member.id}>
                        {member.name} · {member.email} ·{' '}
                        {member.is_owner ? 'dono' : 'colaborador'}
                        {!member.is_owner && (
                            <Form
                                {...TeamController.transfer.form({
                                    company: company.slug,
                                    member: member.id,
                                })}
                                onSubmit={(event) => {
                                    if (
                                        !window.confirm(
                                            `Passar a titularidade para ${member.name}? Você vira colaborador e deixa de convidar pessoas e de mexer nas contas de recebimento.`,
                                        )
                                    ) {
                                        event.preventDefault();
                                    }
                                }}
                            >
                                {({ errors }) => (
                                    <>
                                        <button type="submit">
                                            Passar a titularidade
                                        </button>
                                        {errors.member && (
                                            <span> {errors.member}</span>
                                        )}
                                    </>
                                )}
                            </Form>
                        )}
                        {!member.is_owner && (
                            <Form
                                {...TeamController.remove.form({
                                    company: company.slug,
                                    member: member.id,
                                })}
                                onSubmit={(event) => {
                                    if (
                                        !window.confirm(
                                            `Remover ${member.name} da empresa?`,
                                        )
                                    ) {
                                        event.preventDefault();
                                    }
                                }}
                            >
                                {({ errors }) => (
                                    <>
                                        <button type="submit">Remover</button>
                                        {errors.member && (
                                            <span> {errors.member}</span>
                                        )}
                                    </>
                                )}
                            </Form>
                        )}
                    </li>
                ))}
            </ul>

            <h2>Convites em aberto</h2>
            {invitations.length === 0 && <p>Nenhum.</p>}
            <ul>
                {invitations.map((invitation) => (
                    <li key={invitation.id}>
                        {invitation.email} ·{' '}
                        {invitation.expired
                            ? 'venceu'
                            : `vale até ${new Date(invitation.expires_at).toLocaleDateString('pt-BR')}`}
                        <Form
                            {...TeamController.resend.form({
                                company: company.slug,
                                invitation: invitation.id,
                            })}
                        >
                            <button type="submit">
                                Reenviar com um link novo
                            </button>
                        </Form>
                        <Form
                            {...TeamController.revoke.form({
                                company: company.slug,
                                invitation: invitation.id,
                            })}
                        >
                            <button type="submit">Cancelar</button>
                        </Form>
                    </li>
                ))}
            </ul>

            <h2>Convidar um colaborador</h2>
            <p>
                O colaborador cuida dos sorteios (cria, edita e acompanha as
                vendas), mas não mexe nas contas de recebimento nem na equipe. A
                empresa tem no máximo {limit} pessoas, contando o dono e os
                convites em aberto.
            </p>
            <Form {...TeamController.invite.form(company.slug)} resetOnSuccess>
                {({ errors, processing }) => (
                    <p>
                        <label htmlFor="email">E-mail</label>
                        <br />
                        <input
                            id="email"
                            name="email"
                            type="email"
                            required
                            maxLength={120}
                        />{' '}
                        <button type="submit" disabled={processing}>
                            Enviar convite
                        </button>
                        {errors.email && <span> {errors.email}</span>}
                    </p>
                )}
            </Form>
        </>
    );
}
