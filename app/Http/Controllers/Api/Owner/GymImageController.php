<?php

namespace App\Http\Controllers\Api\Owner;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\UploadGymImagesRequest;
use App\Models\GymImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Photos of the gym, managed by the owner from Gym Settings.
 *
 * Files go to whichever disk GymImage::disk() names - the local "public" disk
 * by default, or Cloudflare R2 when GYM_IMAGES_DISK=r2 is set. The database
 * only ever keeps the path, never a full URL, so the disk can change later
 * without touching a single row.
 *
 * On the local disk the files sit in storage/app/public/gym-images and are
 * served through the public/storage symlink, so `php artisan storage:link`
 * must have been run on the server or every photo 404s.
 */
class GymImageController extends Controller
{
    /**
     * GET /api/owner/gym/images
     */
    public function index(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;

        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        return ApiResponse::ok('gym_images_fetched', 'Gym photos fetched.', [
            'images'    => $this->formatImages($gym->images),
            'max_count' => GymImage::MAX_PER_GYM,
        ]);
    }

    /**
     * POST /api/owner/gym/images
     * Body: multipart with images[] (one or more files)
     */
    public function store(UploadGymImagesRequest $request): JsonResponse
    {
        $gym = $request->user()->gym;

        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        $alreadyStored = $gym->images()->count();
        $incoming      = count($request->file('images'));

        if ($alreadyStored + $incoming > GymImage::MAX_PER_GYM) {
            $remaining = GymImage::MAX_PER_GYM - $alreadyStored;

            return ApiResponse::badRequest(
                'gym_image_limit_reached',
                'You can keep up to ' . GymImage::MAX_PER_GYM . ' photos. You can add ' . $remaining . ' more.'
            );
        }

        // New photos go after the existing ones. We read the current highest
        // sort_order once instead of once per file.
        $nextSortOrder = (int) $gym->images()->max('sort_order') + 1;

        foreach ($request->file('images') as $file) {
            $path = $file->store('gym-images', GymImage::disk());

            // store() hands back false when the disk refuses the file - wrong
            // R2 keys, missing bucket, disk full. Check it: saving a false here
            // would write an empty path and that photo would 404 forever with
            // nothing in the logs to explain it. Photos saved earlier in this
            // loop stay saved; the owner retries and sees them already there.
            if (!$path) {
                return ApiResponse::serverError('Could not save the photo. Please try again.');
            }

            $gym->images()->create([
                'path'       => $path,
                'sort_order' => $nextSortOrder,
            ]);

            $nextSortOrder++;
        }

        return ApiResponse::created('gym_images_uploaded', 'Photos uploaded.', [
            'images'    => $this->formatImages($gym->images()->get()),
            'max_count' => GymImage::MAX_PER_GYM,
        ]);
    }

    /**
     * DELETE /api/owner/gym/images/{id}
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $gym = $request->user()->gym;

        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        // Scoped to this gym on purpose: an owner must not be able to delete
        // another gym's photo by guessing an id.
        $image = $gym->images()->where('id', $id)->first();

        if (!$image) {
            return ApiResponse::badRequest('gym_image_not_found', 'Photo not found.');
        }

        Storage::disk(GymImage::disk())->delete($image->path);
        $image->delete();

        return ApiResponse::ok('gym_image_deleted', 'Photo deleted.', [
            'images'    => $this->formatImages($gym->images()->get()),
            'max_count' => GymImage::MAX_PER_GYM,
        ]);
    }

    /**
     * POST /api/owner/gym/images/reorder
     * Body: { image_ids: [3, 1, 7] } — first id becomes the cover photo.
     */
    public function reorder(Request $request): JsonResponse
    {
        $gym = $request->user()->gym;

        if (!$gym) {
            return ApiResponse::badRequest('gym_not_found', 'Gym not found.');
        }

        $request->validate([
            'image_ids'   => ['required', 'array', 'min:1'],
            'image_ids.*' => ['integer'],
        ]);

        $ownedIds = $gym->images()->pluck('id')->all();
        $sentIds  = $request->input('image_ids');

        // Every id sent must belong to this gym, otherwise we ignore the
        // whole request rather than half-applying it.
        foreach ($sentIds as $sentId) {
            if (!in_array((int) $sentId, $ownedIds)) {
                return ApiResponse::badRequest('gym_image_not_found', 'One of those photos does not belong to your gym.');
            }
        }

        foreach ($sentIds as $position => $imageId) {
            $gym->images()->where('id', $imageId)->update(['sort_order' => $position]);
        }

        return ApiResponse::ok('gym_images_reordered', 'Photo order saved.', [
            'images'    => $this->formatImages($gym->images()->get()),
            'max_count' => GymImage::MAX_PER_GYM,
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function formatImages($images): array
    {
        return $images->map(fn(GymImage $image) => [
            'id'         => $image->id,
            'url'        => $image->url(),
            'sort_order' => $image->sort_order,
        ])->values()->all();
    }
}
