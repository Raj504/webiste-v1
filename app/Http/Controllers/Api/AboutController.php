<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\AboutSection;
use Illuminate\Http\JsonResponse;

/**
 * The prose on the About page, for the website to read.
 *
 * Read-only and public: it is the same writing anybody can see at /about.
 * The designed parts of that page live in the frontend, so this only sends
 * the sections somebody wrote in the admin panel.
 */
class AboutController extends Controller
{
    /**
     * GET /api/about
     */
    public function index(): JsonResponse
    {
        $sections = AboutSection::inOrder();

        $list = [];
        foreach ($sections as $section) {
            $list[] = [
                'heading' => $section->heading,
                // The editor's document, not HTML. The website builds its
                // own markup from it, so a section cannot put markup on the
                // page even if somebody pastes some in.
                'body' => $section->bodyDocument(),
            ];
        }

        return ApiResponse::ok('about_sections_fetched', 'About sections fetched.', [
            'sections' => $list,
        ]);
    }
}
