<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return string|null
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'myCompanies' => fn (): array => $this->companiesOf($request),
            'currentCompany' => fn (): ?string => $request->route('company') instanceof Company ? $request->route('company')->slug : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * List the accounts of the signed-in person for the selector, in the order they joined, with what the selector needs to show an account
     * that cannot operate as disabled and say why. A guest has none.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<int, array{name: string, slug: string, status: string, status_label: string, status_reason: string|null, can_operate: bool}>
     */
    private function companiesOf(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $user->companies()
            ->orderBy('company_members.id')
            ->get()
            ->map(fn (Company $company): array => [
                'name' => $company->name,
                'slug' => $company->slug,
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'status_reason' => $company->status_reason,
                'can_operate' => $company->canOperate(),
            ])
            ->all();
    }
}
