import { Form, Head } from '@inertiajs/react';
import PurchaseRecoveryController from '@/actions/App/Http/Controllers/Tickets/PurchaseRecoveryController';

// Provisional screen: raw markup to prove the flow until the design exists.
export default function RecoverPurchases() {
    return (
        <>
            <Head title="Reenviar meus bilhetes" />

            <h1>Reenviar meus bilhetes</h1>
            <p>
                Informe o e-mail que você usou na compra. Se houver compras com
                ele, enviamos os links para a sua caixa de entrada.
            </p>

            <Form {...PurchaseRecoveryController.store.form()} resetOnSuccess>
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="email">E-mail</label>
                            <br />
                            <input
                                id="email"
                                name="email"
                                type="email"
                                required
                            />
                            {errors.email && <span> {errors.email}</span>}
                        </p>
                        <button type="submit" disabled={processing}>
                            Enviar os links
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}
