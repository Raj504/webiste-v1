<?php

namespace App\Console\Commands;

use App\Models\GymImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Checks that gym photo storage actually works, end to end.
 *
 * Run it after setting the R2 values in .env, and again on the server after a
 * deploy. It writes one small test file, reads it back, loads it over the
 * public URL a browser would use, then deletes it. Nothing else is touched.
 *
 *   php artisan gym:check-r2
 */
class CheckR2Connection extends Command
{
    protected $signature = 'gym:check-r2';

    protected $description = 'Check that the gym photo disk is configured and working';

    /** Written into the test file so we can prove we read back our own bytes. */
    private const PROBE_CONTENTS = 'gymxpass connection check';

    /** A name nothing else uses, so a leftover file is obvious. */
    private const PROBE_PATH = 'gym-images/_connection-check.txt';

    public function handle(): int
    {
        $disk = GymImage::disk();

        $this->line('Photo disk: ' . $disk);

        if ($disk === 'public') {
            $this->warn('GYM_IMAGES_DISK is not "r2", so photos go to this server\'s own disk.');
            $this->line('Set GYM_IMAGES_DISK=r2 in .env to use Cloudflare R2.');

            return self::SUCCESS;
        }

        if (!$this->settingsLookComplete($disk)) {
            return self::FAILURE;
        }

        if (!$this->canWrite($disk)) {
            return self::FAILURE;
        }

        $readBack = $this->canReadBack($disk);
        $publicOk = $this->canLoadOverPublicUrl($disk);

        // Leave the bucket as we found it, whatever happened above.
        Storage::disk($disk)->delete(self::PROBE_PATH);
        $this->line('Cleaned up the test file.');

        if (!$readBack || !$publicOk) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All good. Gym photos will be stored on "' . $disk . '" and served from ' . config('filesystems.disks.' . $disk . '.url'));

        return self::SUCCESS;
    }

    // -- Private ---------------------------------------------------------------

    /**
     * Are all five settings filled in? We print whether each one is set, never
     * its value, so this is safe to run while someone is watching the screen.
     */
    private function settingsLookComplete(string $disk): bool
    {
        $settings = config('filesystems.disks.' . $disk);

        $required = [
            'key'      => 'R2_ACCESS_KEY_ID',
            'secret'   => 'R2_SECRET_ACCESS_KEY',
            'bucket'   => 'R2_BUCKET',
            'endpoint' => 'R2_ENDPOINT',
            'url'      => 'R2_PUBLIC_URL',
        ];

        $missing = [];

        foreach ($required as $settingName => $envName) {
            $isSet = !empty($settings[$settingName]);

            $this->line('  ' . $envName . ': ' . ($isSet ? 'set' : 'MISSING'));

            if (!$isSet) {
                $missing[] = $envName;
            }
        }

        if (!empty($missing)) {
            $this->error('Fill these in .env first: ' . implode(', ', $missing));

            return false;
        }

        // Two mistakes people make often enough to be worth naming.
        if (str_contains((string) $settings['endpoint'], (string) $settings['bucket'])) {
            $this->error('R2_ENDPOINT must not contain the bucket name. Use https://<account-id>.r2.cloudflarestorage.com');

            return false;
        }

        if (!str_starts_with((string) $settings['url'], 'http')) {
            $this->error('R2_PUBLIC_URL must start with https://');

            return false;
        }

        return true;
    }

    private function canWrite(string $disk): bool
    {
        $written = Storage::disk($disk)->put(self::PROBE_PATH, self::PROBE_CONTENTS);

        if (!$written) {
            $this->error('Could not write to the bucket. Check the keys, the bucket name, and that the token has Object Read & Write on this bucket.');

            return false;
        }

        $this->info('Write: ok');

        return true;
    }

    private function canReadBack(string $disk): bool
    {
        $contents = Storage::disk($disk)->get(self::PROBE_PATH);

        if ($contents !== self::PROBE_CONTENTS) {
            $this->error('Wrote the file but could not read it back.');

            return false;
        }

        $this->info('Read back: ok');

        return true;
    }

    /**
     * Uploads can work perfectly while photos still fail to load in a browser,
     * because public access is a separate switch on the bucket. This is the
     * check that catches that.
     */
    private function canLoadOverPublicUrl(string $disk): bool
    {
        $publicUrl = Storage::disk($disk)->url(self::PROBE_PATH);

        $this->line('Public URL: ' . $publicUrl);

        try {
            $response = Http::timeout(15)->get($publicUrl);
        } catch (\Exception $e) {
            $this->error('Could not reach the public URL: ' . $e->getMessage());

            return false;
        }

        if ($response->status() !== 200) {
            $this->error('Public URL returned HTTP ' . $response->status() . '.');
            $this->line('Enable the bucket\'s Public Development URL (or custom domain), and check R2_PUBLIC_URL matches it exactly.');

            return false;
        }

        $this->info('Public access: ok');

        return true;
    }
}
