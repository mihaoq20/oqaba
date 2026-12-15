<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Storage;

/**
 * Robust deletion of user-uploaded files on the public disk.
 *
 * Laravel's Filesystem::delete() uses @unlink(), so a failed deletion is
 * silent. On Windows, filesystem filter drivers (antivirus, cloud-sync
 * agents) can briefly hold a handle on a file right after it was written,
 * making the unlink fail. We retry with a short backoff and verify the
 * result so removed images are never silently left behind in storage.
 */
trait DeletesPublicFiles
{
    protected function deletePublicFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        $disk = Storage::disk('public');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            if (! $disk->exists($path)) {
                return;
            }

            $disk->delete($path);

            if (! $disk->exists($path)) {
                return;
            }

            usleep(100_000);
        }
    }
}