<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GymImage;
use App\Services\Blog\BlogDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pictures dropped into a blog post from the admin editor.
 *
 * The editor uploads a file here and gets back two things: the path to store
 * in the post, and an address it can show straight away. Only the path ever
 * reaches the database, so moving the files to another disk later is a
 * configuration change rather than a rewrite of every post.
 *
 * Images share the gym photo disk, so there is one GYM_IMAGES_DISK setting
 * on the server rather than two that can drift apart.
 */
class BlogImageController extends Controller
{
    /**
     * POST /admin/blog/images
     * Body: multipart with one file called "image".
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:' . BlogDocument::MAX_IMAGE_KB],
        ], [
            'image.image' => 'That file is not an image.',
            'image.mimes' => 'Pictures must be JPG, PNG or WebP.',
            'image.max'   => 'Each picture must be under 4MB.',
        ]);

        $path = $request->file('image')->store(BlogDocument::IMAGE_FOLDER, GymImage::disk());

        // store() hands back false when the disk refuses the file - wrong R2
        // keys, missing bucket, disk full. Saving a false here would put an
        // empty path in the post and that picture would 404 forever.
        if (!$path) {
            return response()->json([
                'message' => 'Could not save the picture. Please try again.',
            ], 500);
        }

        return response()->json([
            'path' => $path,
            'url'  => BlogDocument::imageUrl($path),
        ], 201);
    }
}
