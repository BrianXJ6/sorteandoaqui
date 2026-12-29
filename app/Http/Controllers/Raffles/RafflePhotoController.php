<?php

namespace App\Http\Controllers\Raffles;

use App\Actions\Raffles\AddRafflePhotoAction;
use App\Actions\Raffles\DeleteRafflePhotoAction;
use App\Actions\Raffles\MakeRafflePhotoCoverAction;
use App\Actions\Raffles\MoveRafflePhotoAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Raffles\MoveRafflePhotoRequest;
use App\Http\Requests\Raffles\StoreRafflePhotoRequest;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class RafflePhotoController extends Controller
{
    /**
     * Add a photo of the prize and go back to where it was sent from.
     *
     * @param \App\Http\Requests\Raffles\StoreRafflePhotoRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Actions\Raffles\AddRafflePhotoAction $addPhoto
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(StoreRafflePhotoRequest $request, Company $company, Raffle $raffle, AddRafflePhotoAction $addPhoto): RedirectResponse
    {
        $addPhoto->handle($raffle, $request->file('photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.draft_saved')]);

        return back();
    }

    /**
     * Remove a photo of the prize and go back.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\RafflePhoto $photo
     * @param \App\Actions\Raffles\DeleteRafflePhotoAction $deletePhoto
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Company $company, Raffle $raffle, RafflePhoto $photo, DeleteRafflePhotoAction $deletePhoto): RedirectResponse
    {
        Gate::authorize('update', $raffle);

        $deletePhoto->handle($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('raffles.photo_removed')]);

        return back();
    }

    /**
     * Move a photo one place up or down and go back.
     *
     * @param \App\Http\Requests\Raffles\MoveRafflePhotoRequest $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\RafflePhoto $photo
     * @param \App\Actions\Raffles\MoveRafflePhotoAction $movePhoto
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function move(MoveRafflePhotoRequest $request, Company $company, Raffle $raffle, RafflePhoto $photo, MoveRafflePhotoAction $movePhoto): RedirectResponse
    {
        $movePhoto->handle($photo, $request->validated('direction'));

        return back();
    }

    /**
     * Make a photo the cover of the raffle and go back.
     *
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Models\RafflePhoto $photo
     * @param \App\Actions\Raffles\MakeRafflePhotoCoverAction $makeCover
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function cover(Company $company, Raffle $raffle, RafflePhoto $photo, MakeRafflePhotoCoverAction $makeCover): RedirectResponse
    {
        Gate::authorize('update', $raffle);

        $makeCover->handle($photo);

        return back();
    }
}
