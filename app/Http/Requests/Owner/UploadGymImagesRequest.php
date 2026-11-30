<?php

namespace App\Http\Requests\Owner;

use App\Models\GymImage;
use Illuminate\Foundation\Http\FormRequest;

class UploadGymImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'images'   => ['required', 'array', 'min:1', 'max:' . GymImage::MAX_PER_GYM],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ];
    }

    public function messages(): array
    {
        return [
            'images.required' => 'Pick at least one photo to upload.',
            'images.max'      => 'You can upload up to ' . GymImage::MAX_PER_GYM . ' photos at a time.',
            'images.*.image'  => 'Each file must be an image.',
            'images.*.mimes'  => 'Photos must be JPG, PNG or WebP.',
            'images.*.max'    => 'Each photo must be under 4MB.',
        ];
    }
}
