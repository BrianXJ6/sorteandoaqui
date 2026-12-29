<?php

namespace App\Actions\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Raffles\PhotosClosed;
use App\Exceptions\Raffles\TooManyPhotos;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AddRafflePhotoAction
{
    /**
     * Add a photo of the prize to a raffle. Photos are not a rule of price, so they can be sent while the raffle is a draft and also while
     * it is on sale, but a raffle that closed or was cancelled does not get new ones. A raffle has at most five, and the first one sent is
     * the cover. The file goes to the default disk in a folder of the raffle, under a name the system chooses, never the one that came
     * from the visitor, and the row is saved only if the file was. The raffle row is locked so two uploads together cannot pass the limit.
     *
     * @param \App\Models\Raffle $raffle
     * @param \Illuminate\Http\UploadedFile $file a file that was already checked to be an image
     *
     * @return \App\Models\RafflePhoto
     *
     * @throws \App\Exceptions\Raffles\PhotosClosed
     * @throws \App\Exceptions\Raffles\TooManyPhotos
     */
    public function handle(Raffle $raffle, UploadedFile $file): RafflePhoto
    {
        return DB::transaction(function () use ($raffle, $file): RafflePhoto {
            $raffle = $raffle->reloadLocked();

            if (! in_array($raffle->status, [RaffleStatus::Draft, RaffleStatus::Active], true)) {
                throw new PhotosClosed();
            }

            if ($raffle->photos()->count() >= RafflePhoto::MAX_PER_RAFFLE) {
                throw new TooManyPhotos();
            }

            $path = $file->store('raffles/'.$raffle->id);

            $photo = new RafflePhoto();
            $photo->forceFill([
                'raffle_id' => $raffle->id,
                'path' => (string) $path,
                'position' => (int) $raffle->photos()->max('position') + 1,
            ])->save();

            return $photo;
        });
    }
}
