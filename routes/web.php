<?php

use App\Enums\Users\InternalRole;
use App\Http\Controllers\Admin\AuditController as AdminAuditController;
use App\Http\Controllers\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Admin\CompanyStatusController as AdminCompanyStatusController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\CompanyProfileController;
use App\Http\Controllers\Companies\DashboardController;
use App\Http\Controllers\Companies\DefaultReceivingAccountController;
use App\Http\Controllers\Companies\EntryController;
use App\Http\Controllers\Companies\InvitationController;
use App\Http\Controllers\Companies\LeaveCompanyController;
use App\Http\Controllers\Companies\ReceivingAccountController;
use App\Http\Controllers\Companies\TeamController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Payments\MercadoPagoWebhookController;
use App\Http\Controllers\Raffles\ActivationController;
use App\Http\Controllers\Raffles\CancelRaffleController;
use App\Http\Controllers\Raffles\ConfirmPaymentController;
use App\Http\Controllers\Raffles\PublicRaffleController;
use App\Http\Controllers\Raffles\PublishRaffleController;
use App\Http\Controllers\Raffles\RaffleController;
use App\Http\Controllers\Raffles\RaffleDetailsController;
use App\Http\Controllers\Raffles\RaffleNumbersController;
use App\Http\Controllers\Raffles\RafflePackagesController;
use App\Http\Controllers\Raffles\RafflePhotoController;
use App\Http\Controllers\Raffles\RafflePreviewController;
use App\Http\Controllers\Raffles\RafflePrizesController;
use App\Http\Controllers\Raffles\RaffleReceivingAccountController;
use App\Http\Controllers\Raffles\RaffleReportController;
use App\Http\Controllers\Raffles\RaffleRulesController;
use App\Http\Controllers\Raffles\RaffleSalesController;
use App\Http\Controllers\Raffles\RefundPurchaseController;
use App\Http\Controllers\Raffles\RegisterRaffleResultController;
use App\Http\Controllers\Raffles\RejectPaymentController;
use App\Http\Controllers\Raffles\ReleaseReservationController;
use App\Http\Controllers\Raffles\ReservationController;
use App\Http\Controllers\Support\RaffleController as SupportRaffleController;
use App\Http\Controllers\Support\RaffleCorrectionController;
use App\Http\Controllers\Support\ReportController as SupportReportController;
use App\Http\Controllers\Tickets\PurchaseController;
use App\Http\Controllers\Tickets\PurchaseRecoveryController;
use App\Http\Controllers\Tickets\ReportPaymentController;
use App\Http\Middleware\EnsureCompanyCanOperate;
use App\Http\Middleware\EnsureUserHasInternalRole;
use App\Http\Middleware\KeepPageOutOfSearchEngines;
use App\Http\Middleware\RememberCurrentCompany;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::get('sorteio/{raffle:slug}', PublicRaffleController::class)->name('raffles.public');
Route::post('sorteio/{raffle:slug}/denuncias', [RaffleReportController::class, 'store'])
    ->middleware('throttle:reports')
    ->name('raffles.reports.store');
Route::post('sorteio/{raffle:slug}/reservas', [ReservationController::class, 'store'])
    ->middleware('throttle:reservations')
    ->name('raffles.reservations.store');

Route::get('recuperar-bilhetes', [PurchaseRecoveryController::class, 'create'])->name('purchases.recover');
Route::post('recuperar-bilhetes', [PurchaseRecoveryController::class, 'store'])
    ->middleware('throttle:purchase-recovery')
    ->name('purchases.recover.send');

Route::middleware([KeepPageOutOfSearchEngines::class, 'throttle:purchase-access'])
    ->prefix('compra/{purchase:token}')
    ->name('purchases.')
    ->group(function () {
        Route::get('/', [PurchaseController::class, 'show'])->name('show');
        Route::post('paguei', ReportPaymentController::class)->name('report-payment');
    });

Route::middleware(['auth', KeepPageOutOfSearchEngines::class, 'throttle:purchase-access'])->group(function () {
    Route::get('convites/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('convites/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', EntryController::class)->name('dashboard');
    Route::get('empresas/nova', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('empresas', [CompanyController::class, 'store'])->name('companies.store');

    // Leaving is outside the check of the status on purpose: someone who is stuck in a suspended account must still be able to get out of it.
    Route::delete('empresas/{company}/sair', LeaveCompanyController::class)->name('company.leave');

    Route::middleware([EnsureCompanyCanOperate::class, RememberCurrentCompany::class])->group(function () {
        Route::get('empresas/{company}/painel', DashboardController::class)->name('company.dashboard');

        Route::get('empresas/{company}/equipe', [TeamController::class, 'index'])->name('company.team.index');
        Route::post('empresas/{company}/equipe/convites', [TeamController::class, 'invite'])->middleware('throttle:6,1')->name('company.team.invite');

        Route::scopeBindings()->group(function () {
            Route::delete('empresas/{company}/equipe/convites/{invitation}', [TeamController::class, 'revoke'])->name('company.team.revoke');
            Route::post('empresas/{company}/equipe/convites/{invitation}/reenviar', [TeamController::class, 'resend'])->middleware('throttle:6,1')->name('company.team.resend');
            Route::post('empresas/{company}/equipe/{member}/titularidade', [TeamController::class, 'transfer'])->name('company.team.transfer');
            Route::delete('empresas/{company}/equipe/{member}', [TeamController::class, 'remove'])->name('company.team.remove');
        });

        Route::get('empresas/{company}/perfil', [CompanyProfileController::class, 'edit'])->name('company.profile.edit');
        Route::patch('empresas/{company}/perfil', [CompanyProfileController::class, 'update'])->name('company.profile.update');

        Route::scopeBindings()
            ->prefix('empresas/{company}/sorteios')
            ->name('company.raffles.')
            ->group(function () {
                Route::get('novo', [RaffleDetailsController::class, 'create'])->name('create');
                Route::post('/', [RaffleDetailsController::class, 'store'])->name('store');
                Route::get('{raffle}/detalhes', [RaffleDetailsController::class, 'edit'])->name('details.edit');
                Route::patch('{raffle}/detalhes', [RaffleDetailsController::class, 'update'])->name('details.update');
                Route::post('{raffle}/fotos', [RafflePhotoController::class, 'store'])->name('photos.store');
                Route::delete('{raffle}/fotos/{photo}', [RafflePhotoController::class, 'destroy'])->name('photos.destroy');
                Route::patch('{raffle}/fotos/{photo}/mover', [RafflePhotoController::class, 'move'])->name('photos.move');
                Route::patch('{raffle}/fotos/{photo}/capa', [RafflePhotoController::class, 'cover'])->name('photos.cover');
                Route::get('{raffle}/numeros', [RaffleNumbersController::class, 'edit'])->name('numbers.edit');
                Route::patch('{raffle}/numeros', [RaffleNumbersController::class, 'update'])->name('numbers.update');
                Route::get('{raffle}/premios', [RafflePrizesController::class, 'edit'])->name('prizes.edit');
                Route::patch('{raffle}/premios', [RafflePrizesController::class, 'update'])->name('prizes.update');
                Route::get('{raffle}/pacotes', [RafflePackagesController::class, 'edit'])->name('packages.edit');
                Route::patch('{raffle}/pacotes', [RafflePackagesController::class, 'update'])->name('packages.update');
                Route::get('{raffle}/regras', [RaffleRulesController::class, 'edit'])->name('rules.edit');
                Route::patch('{raffle}/regras', [RaffleRulesController::class, 'update'])->name('rules.update');
                Route::get('{raffle}', [RaffleController::class, 'show'])->name('show');
                Route::get('{raffle}/previa', RafflePreviewController::class)->name('preview');
                Route::patch('{raffle}/recebimento', [RaffleReceivingAccountController::class, 'update'])->name('receiving-account.update');
                Route::post('{raffle}/publicar', PublishRaffleController::class)->name('publish');
                Route::get('{raffle}/ativacao', [ActivationController::class, 'show'])->name('activation.show');
                Route::post('{raffle}/ativacao', [ActivationController::class, 'store'])->name('activation.store');
                Route::post('{raffle}/ativacao/verificar', [ActivationController::class, 'verify'])->middleware('throttle:12,1')->name('activation.verify');
                Route::get('{raffle}/vendas', [RaffleSalesController::class, 'index'])->name('sales');
                Route::post('{raffle}/vendas/{purchase}/pago', ConfirmPaymentController::class)->name('sales.confirm');
                Route::post('{raffle}/vendas/{purchase}/nao-encontrei', RejectPaymentController::class)->name('sales.reject');
                Route::post('{raffle}/vendas/{purchase}/liberar', ReleaseReservationController::class)->name('sales.release');
                Route::post('{raffle}/vendas/{purchase}/estornar', RefundPurchaseController::class)->name('sales.refund');
                Route::post('{raffle}/resultado', RegisterRaffleResultController::class)->name('result');
                Route::post('{raffle}/cancelar', CancelRaffleController::class)->name('cancel');
            });

        Route::scopeBindings()
            ->prefix('empresas/{company}/recebimento')
            ->name('company.receiving-accounts.')
            ->group(function () {
                Route::get('/', [ReceivingAccountController::class, 'index'])->name('index');
                Route::post('/', [ReceivingAccountController::class, 'store'])->name('store');
                Route::patch('{receivingAccount}/padrao', DefaultReceivingAccountController::class)->name('default');
                Route::delete('{receivingAccount}', [ReceivingAccountController::class, 'destroy'])->name('destroy');
            });
    });
});

Route::middleware(['auth', 'verified', EnsureUserHasInternalRole::class.':'.InternalRole::Admin->value])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('empresas', [AdminCompanyController::class, 'index'])->name('companies.index');
        Route::patch('empresas/{managedCompany}/status', AdminCompanyStatusController::class)->name('companies.status');
        Route::get('auditoria', [AdminAuditController::class, 'index'])->name('audits.index');
        Route::get('auditoria/exportar', [AdminAuditController::class, 'export'])->middleware('throttle:6,1')->name('audits.export');
    });

Route::middleware(['auth', 'verified', EnsureUserHasInternalRole::class.':'.InternalRole::Support->value.','.InternalRole::Admin->value])
    ->prefix('suporte')
    ->name('support.')
    ->group(function () {
        Route::get('sorteios', [SupportRaffleController::class, 'index'])->name('raffles.index');
        Route::get('denuncias', [SupportReportController::class, 'index'])->name('reports.index');
        Route::post('denuncias/{report}', [SupportReportController::class, 'review'])->name('reports.review');
        Route::get('sorteios/{raffle}/corrigir', [RaffleCorrectionController::class, 'edit'])->name('raffles.correction.edit');
        Route::patch('sorteios/{raffle}/corrigir', [RaffleCorrectionController::class, 'update'])->name('raffles.correction.update');
    });

Route::post('webhooks/mercado-pago', MercadoPagoWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.mercado-pago');

require __DIR__.'/settings.php';
