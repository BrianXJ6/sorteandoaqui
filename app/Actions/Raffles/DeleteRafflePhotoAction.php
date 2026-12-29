<?php

namespace App\Actions\Raffles;

use App\Models\RafflePhoto;
use Illuminate\Support\Facades\Storage;

class DeleteRafflePhotoAction
{
    /**
     * Remove a photo: the row and the file. A file that is already gone does not stop the row from going, so a photo that was lost never
     * stays on the screen.
     *
     * @param \App\Models\RafflePhoto $photo
     *
     * @return void
     */
    public function handle(RafflePhoto $photo): void
    {
        Storage::delete($photo->path);

        $photo->delete();
    }
}
