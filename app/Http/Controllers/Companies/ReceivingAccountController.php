<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Payments\CreateReceivingAccountAction;
use App\Actions\Payments\DeleteReceivingAccountAction;
use App\Enums\Payments\PixKeyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreReceivingAccountRequest;
use App\Models\Company;
use App\Models\ReceivingAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReceivingAccountController extends Controller
{
    /**
     * List the receiving accounts of the company, the default one first.
     *
     * @param \App\Models\Company $company
     *
     * @return \Inertia\Response
     */
    public function index(Company $company): Response
    {
        Gate::authorize('viewAny', [ReceivingAccount::class, $company]);

        return Inertia::render('receiving-accounts/index', [
            'company' => $company->only(['name', 'slug']),
            'accounts' => $company->receivingAccounts()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get()
                ->map(fn (ReceivingAccount $account): array => [
                    ...$account->only(['id', 'name', 'pix_key', 'holder_name', 'city', 'is_default']),
                    'pix_key_type_label' => $account->pix_key_type->label(),
                ])
                ->all(),
            'pixKeyTypes' => array_map(
                fn (PixKeyType $type): array => ['value' => $type->value, 'label' => $type->label()],
                PixKeyType::cases(),
            ),
        ]);
    }

    /**
     * Register a receiving account for the company.
     *
     * @param \App\Http\Requests\Companies\StoreReceivingAccountRequest $request
     * @param \App\Models\Company $company
     * @param \App\Actions\Payments\CreateReceivingAccountAction $createReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(
        StoreReceivingAccountRequest $request,
        Company $company,
        CreateReceivingAccountAction $createReceivingAccount,
    ): RedirectResponse {
        $createReceivingAccount->handle($company, $request->getDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.receiving_accounts.created')]);

        return back();
    }

    /**
     * Delete a receiving account of the company.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\ReceivingAccount $receivingAccount
     * @param \App\Actions\Payments\DeleteReceivingAccountAction $deleteReceivingAccount
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(
        Company $company,
        ReceivingAccount $receivingAccount,
        DeleteReceivingAccountAction $deleteReceivingAccount,
    ): RedirectResponse {
        Gate::authorize('delete', $receivingAccount);

        $deleteReceivingAccount->handle($receivingAccount);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('payments.receiving_accounts.deleted')]);

        return back();
    }
}
