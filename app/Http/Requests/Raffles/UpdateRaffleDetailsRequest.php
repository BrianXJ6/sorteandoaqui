<?php

namespace App\Http\Requests\Raffles;

class UpdateRaffleDetailsRequest extends StoreRaffleRequest
{
    /**
     * Determine whether the user can change the raffle of the route.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('raffle'));
    }
}
