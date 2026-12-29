<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Raffles\PhotosClosed;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Support\Facades\DB;

class MoveRafflePhotoAction
{
    /**
     * Move a photo one place up, toward the cover, or one place down. The first photo is the cover, so moving the first one up or the last
     * one down changes nothing. Like sending a photo, it works while the raffle is a draft or on sale. The places of all the photos are
     * written again from one to the last, so they never have a gap or a repetition, even when the old ones had.
     *
     * @param \App\Models\RafflePhoto $photo
     * @param string $direction up or down
     *
     * @return void
     *
     * @throws \App\Exceptions\Raffles\PhotosClosed
     * @throws \InvalidArgumentException when the direction is not up or down
     */
    public function handle(RafflePhoto $photo, string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw new \InvalidArgumentException('A photo moves up or down.');
        }

        DB::transaction(function () use ($photo, $direction): void {
            $raffle = Raffle::query()->whereKey($photo->raffle_id)->lockForUpdate()->firstOrFail();

            if (! in_array($raffle->status, [RaffleStatus::Draft, RaffleStatus::Active], true)) {
                throw new PhotosClosed();
            }

            $order = $raffle->photos()->pluck('id')->all();
            $index = array_search($photo->id, $order, true);

            if (! is_int($index)) {
                $this->write($order);

                return;
            }

            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($order[$target])) {
                $this->write($order);

                return;
            }

            [$order[$index], $order[$target]] = [$order[$target], $order[$index]];

            $this->write($order);
        });
    }

    /**
     * Write the places of the photos, from one, in the given order.
     *
     * @param array<int, int> $order the ids of the photos
     *
     * @return void
     */
    private function write(array $order): void
    {
        foreach ($order as $index => $id) {
            RafflePhoto::query()->whereKey($id)->update(['position' => $index + 1]);
        }
    }
}
