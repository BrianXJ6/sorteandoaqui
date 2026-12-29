import { Form, Head } from '@inertiajs/react';
import InvitationController from '@/actions/App/Http/Controllers/Companies/InvitationController';

type Props = {
    token: string;
    company: string;
    email: string;
    usable: boolean;
    for_this_account: boolean;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Invitation({
    token,
    company,
    email,
    usable,
    for_this_account,
}: Props) {
    return (
        <>
            <Head title="Convite" />

            <h1>Convite para colaborar</h1>

            <p>
                {company} convidou <strong>{email}</strong> para ajudar a cuidar
                dos sorteios.
            </p>

            {!usable && (
                <p>
                    Este convite não vale mais: ele venceu, já foi usado ou foi
                    cancelado. Peça um novo ao dono da empresa.
                </p>
            )}

            {usable && !for_this_account && (
                <p>
                    Este convite é para outro e-mail. Entre com a conta de{' '}
                    {email} para aceitar.
                </p>
            )}

            {usable && for_this_account && (
                <Form {...InvitationController.accept.form(token)}>
                    {({ errors, processing }) => (
                        <>
                            <button type="submit" disabled={processing}>
                                Aceitar o convite
                            </button>
                            {errors.invitation && <p>{errors.invitation}</p>}
                        </>
                    )}
                </Form>
            )}
        </>
    );
}
