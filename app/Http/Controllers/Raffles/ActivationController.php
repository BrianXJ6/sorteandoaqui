<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Payments\ConfirmActivationPaymentAction;
use App\Actions\Payments\StartActivationChargeAction;
use App\Enums\Payments\ActivationChargeStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Payments\ActivationChargeResource;
use App\Models\ActivationCharge;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ActivationController extends Controller
{
    /**
     * Show the payment of the activation fee: the PIX that can still be paid, or the button to ask for one. A raffle
     * that is not a draft any more goes back to its own screen, which is where the page leaves when the payment is
     * confirmed and the raffle is published. A raffle that already paid, but is still a draft because it could not be
     * published, says so, since the way out is to publish it again.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response|\Illuminate\Http\RedirectResponse
     */
    public function show(Company $company, Raffle $raffle): Response|RedirectResponse
    {
        Gate::authorize('publish', $raffle);

        if (! $raffle->isDraft()) {
            return to_route('company.raffles.show', [$company, $raffle]);
        }

        $charge = $raffle->activationCharges()
            ->where('status', ActivationChargeStatus::Pending)
            ->latest('id')
            ->get()
            ->first(fn (ActivationCharge $charge): bool => $charge->isPayable());

        return Inertia::render('raffles/activation', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => $raffle->only(['id', 'prize_name']),
            'fee' => $raffle->activationFeeCents() ? Raffle::formatReais($raffle->activationFeeCents()) : null,
            'paid' => $raffle->activationFeeIsPaid(),
            'charge' => $charge === null ? null : (new ActivationChargeResource($charge))->resolve(),
        ]);
    }

    /**
     * Ask for the PIX of the fee, or give back the one that is still valid, and open the payment screen.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \Illuminate\Http\Request $request
     * @param \App\Actions\Payments\StartActivationChargeAction $startCharge
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Company $company, Raffle $raffle, Request $request, StartActivationChargeAction $startCharge): RedirectResponse
    {
        Gate::authorize('publish', $raffle);

        $startCharge->handle($raffle, $request->user());

        return to_route('company.raffles.activation.show', [$company, $raffle]);
    }

    /**
     * Check the payment now instead of waiting for the notification, for the organizer who just paid, and go back to the
     * payment screen, which leaves for the raffle when it was published.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Payments\ConfirmActivationPaymentAction $confirmPayment
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function verify(Company $company, Raffle $raffle, ConfirmActivationPaymentAction $confirmPayment): RedirectResponse
    {
        Gate::authorize('publish', $raffle);

        $raffle->activationCharges()
            ->where('status', ActivationChargeStatus::Pending)
            ->whereNotNull('gateway_payment_id')
            ->each(fn (ActivationCharge $charge) => $confirmPayment->handle((string) $charge->gateway_payment_id));

        return to_route('company.raffles.activation.show', [$company, $raffle]);
    }
}
