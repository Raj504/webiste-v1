<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class GymImage extends Model
{
    /** How many photos one gym is allowed to keep. */
    public const MAX_PER_GYM = 8;

    protected $fillable = [
        'gym_id',
        'path',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    /**
     * Which disk gym photos live on: the local "public" disk, or "r2" once
     * Cloudflare R2 is configured. One place, so the model and the controller
     * can never disagree.
     */
    public static function disk(): string
    {
        return config('filesystems.gym_images');
    }

    /**
     * Full URL the browser can load.
     */
    public function url(): string
    {
        $disk = self::disk();

        // The local disk's configured URL is APP_URL, which is often stale -
        // it does not follow the port `php artisan serve` picks, and the
        // frontend runs on a different origin. asset() uses the host of the
        // request we are answering, which is always right.
        if ($disk === 'public') {
            return asset('storage/' . $this->path);
        }

        // R2 (and any other remote disk) serves from its own domain, which is
        // the disk's configured 'url'.
        return Storage::disk($disk)->url($this->path);
    }
}
