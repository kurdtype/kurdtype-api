<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Turns an uploaded picture into the square WebP that the site shows.
 *
 * The picture is decoded and drawn again from its pixels, so nothing else in
 * the upload survives: no metadata, no location, and no script hidden in it.
 */
class AvatarService
{
    /**
     * The width and height of a stored picture.
     */
    public const int SIZE = 256;

    /**
     * The most pixels an upload may have. A small file can claim a huge
     * picture, and decoding costs memory whatever the file size, so this is
     * checked from the header first. GD allocates outside PHP's memory limit,
     * and a decode at this size can use about 120 MB, so uploads are throttled
     * and only a few decode at once.
     */
    public const int MAX_PIXELS = 12_000_000;

    /**
     * How many pictures the whole server decodes at once. Each decode can use
     * about 120 MB outside PHP's memory limit, so many at once could run the
     * server out of memory.
     */
    public const int MAX_DECODES_AT_ONCE = 2;

    /**
     * Seconds an upload waits for a free decode before it is told to retry.
     */
    public int $decodeWaitSeconds = 10;

    private const int WEBP_QUALITY = 82;

    private const string JPEG_END_MARKER = "\xFF\xD9";

    /**
     * Save a new picture for the user and delete the one it replaces.
     *
     * Only a few pictures decode at once across the server. An upload that
     * cannot get a turn in time is told to try again shortly.
     *
     * @throws ValidationException
     * @throws ThrottleRequestsException when the server is busy decoding other pictures
     */
    public function replace(User $user, UploadedFile $upload): void
    {
        $path = 'avatars/'.Str::random(40).'.webp';

        $webp = Redis::funnel('avatar-decodes')
            ->limit(self::MAX_DECODES_AT_ONCE)
            ->releaseAfter(60)
            ->block($this->decodeWaitSeconds)
            ->then(
                fn (): string => $this->render($upload->getRealPath()),
                fn () => throw new ThrottleRequestsException(headers: ['Retry-After' => 5]),
            );

        if (! Storage::disk('public')->put($path, $webp)) {
            throw new RuntimeException('The profile picture could not be saved.');
        }

        $this->swap($user, $path);
    }

    /**
     * Delete the user's picture, if they have one.
     */
    public function remove(User $user): void
    {
        $this->swap($user, null);
    }

    /**
     * Point the user at a new file, then delete the old one. The row is locked
     * so that two uploads at once cannot leave a file nothing points to.
     */
    private function swap(User $user, ?string $path): void
    {
        $oldPath = DB::transaction(function () use ($user, $path): ?string {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $oldPath = $lockedUser->avatar_path;
            $lockedUser->update(['avatar_path' => $path]);

            return $oldPath;
        });

        $user->avatar_path = $path;
        $user->syncOriginalAttribute('avatar_path');

        if ($oldPath !== null) {
            Storage::disk('public')->delete($oldPath);
        }
    }

    /**
     * Crop the middle of a picture to a square, shrink it and encode it. It is
     * turned upright last, because a turn needs a second copy of the pixels.
     *
     * @return string The WebP file.
     *
     * @throws ValidationException
     */
    private function render(string $path): string
    {
        $source = $this->decode($path);
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        $avatar = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($avatar, false);
        imagesavealpha($avatar, true);
        imagecopyresampled(
            $avatar, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        $avatar = $this->turnUpright($avatar, $path);

        ob_start();
        imagewebp($avatar, null, self::WEBP_QUALITY);

        return ob_get_clean();
    }

    /**
     * Decode an upload, after checking its header. GD warns on bad data, and
     * Laravel would turn that warning into a 500, so the warnings are silenced
     * and the failure is read from the result. GD happily decodes a cut-off
     * JPEG into a grey hole, so that is caught by its missing end marker.
     *
     * @throws ValidationException
     */
    private function decode(string $path): GdImage
    {
        $header = @getimagesize($path);

        if ($header === false || ! in_array($header[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw $this->refusal('corrupt');
        }

        if ($header[0] * $header[1] > self::MAX_PIXELS) {
            throw $this->refusal('dimensions');
        }

        $bytes = (string) file_get_contents($path);

        if ($header[2] === IMAGETYPE_JPEG && ! str_contains($bytes, self::JPEG_END_MARKER)) {
            throw $this->refusal('corrupt');
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw $this->refusal('corrupt');
        }

        return $image;
    }

    /**
     * Apply a phone's EXIF orientation, which is lost with the rest of the
     * metadata. Without this, most portrait photos would lie on their side.
     * The numbers are the eight orientations EXIF defines. GD turns anticlockwise.
     */
    private function turnUpright(GdImage $image, string $path): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        [$turn, $mirror] = match ($orientation) {
            2 => [0, true],
            3 => [180, false],
            4 => [180, true],
            5 => [270, true],
            6 => [270, false],
            7 => [90, true],
            8 => [90, false],
            default => [0, false],
        };

        if ($turn !== 0) {
            $image = imagerotate($image, $turn, 0);
        }

        if ($mirror) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /**
     * The 422 for a picture that got past the file checks.
     */
    private function refusal(string $reason): ValidationException
    {
        return ValidationException::withMessages(['avatar' => __("validation.custom.avatar.{$reason}")]);
    }
}
