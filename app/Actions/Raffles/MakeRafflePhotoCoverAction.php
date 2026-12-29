<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Raffles\PhotosClosed;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Support\Facades\DB;

class MakeRafflePhotoCoverAction
{
    /**
     * Make a photo the cover of its raffle, which puts it first and keeps the order of the others. It works while the raffle is a draft or
     * on sale, and a photo that is already the cover changes nothing.
     *
     * @param \App\Models\RafflePhoto $photo
     *
     * @return void
     *
     * @throws \App\Exceptions\Raffles\PhotosClosed
     */
    public function handle(RafflePhoto $photo): void
    {
        DB::transaction(function () use ($photo): void {
            $raffle = Raffle::query()->whereKey($photo->raffle_id)->lockForUpdate()->firstOrFail();

            if (! in_array($raffle->status, [RaffleStatus::Draft, RaffleStatus::Active], true)) {
                throw new PhotosClosed();
            }

            $others = array_values(array_filter($raffle->photos()->pluck('id')->all(), fn (int $id): bool => $id !== $photo->id));

            foreach ([$photo->id, ...$others] as $index => $id) {
                RafflePhoto::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });
    }
}
