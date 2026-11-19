<?php

use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * Encode a picture drawn by a callback, in one of the formats GD can write.
 *
 * @param  Closure(GdImage): void  $draw
 */
function pictureBytes(string $format, int $width, int $height, ?Closure $draw = null): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 200, 200, 200));

    if ($draw !== null) {
        $draw($image);
    }

    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        default => imagejpeg($image),
    };

    return ob_get_clean();
}

/**
 * A picture full of noise, which cannot compress down to almost nothing.
 */
function noisyPictureBytes(string $format): string
{
    return pictureBytes($format, 600, 600, function (GdImage $image): void {
        foreach (range(1, 40000) as $dot) {
            imagesetpixel($image, mt_rand(0, 599), mt_rand(0, 599), mt_rand(0, 0xFFFFFF));
        }
    });
}

/**
 * An upload whose type is read from its content, as on a real request. Fake
 * uploads take their type from the file name, so they would prove nothing.
 */
function realUpload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'avatar-test');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * A real PNG signature and header that claims a size, with no pixels after it.
 */
function pngClaiming(int $width, int $height): string
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1A\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)).$chunk('IEND', '');
}

/**
 * Add the EXIF block a phone writes, right after the JPEG's first marker.
 */
function jpegWithOrientation(string $jpeg, int $orientation): string
{
    $tiff = "II*\0".pack('V', 8).pack('v', 1)."\x12\x01\x03\x00".pack('V', 1).pack('vv', $orientation, 0).pack('V', 0);
    $block = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($block) + 2).$block.substr($jpeg, 2);
}

/**
 * The stored picture of a user, decoded.
 */
function storedAvatar(User $user): GdImage
{
    return imagecreatefromstring(Storage::disk('public')->get($user->refresh()->avatar_path));
}

/**
 * The red, green and blue of one pixel.
 *
 * @return array{int, int, int}
 */
function pixelColor(GdImage $image, int $x, int $y): array
{
    $color = imagecolorat($image, $x, $y);

    return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
}

it('stores a square 256 pixel WebP and returns the user with its address', function (string $name, string $format) {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent($name, pictureBytes($format, 800, 500))], ['Accept' => 'application/json']);

    $response->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.username', $user->username)
        ->assertJsonPath('data.avatar_url', Storage::disk('public')->url($user->refresh()->avatar_path));
    expect($user->avatar_path)->toMatch('#^avatars/[A-Za-z0-9]{40}\.webp$#');
    $size = getimagesizefromstring(Storage::disk('public')->get($user->avatar_path));
    expect([$size[0], $size[1], $size[2]])->toBe([256, 256, IMAGETYPE_WEBP]);
})->with([
    'a JPG' => ['photo.jpg', 'jpeg'],
    'a JPEG name' => ['photo.jpeg', 'jpeg'],
    'a PNG' => ['photo.png', 'png'],
    'a WebP' => ['photo.webp', 'webp'],
]);

it('crops to the middle of the picture', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $bytes = pictureBytes('png', 300, 100, function (GdImage $image): void {
        imagefilledrectangle($image, 0, 0, 99, 99, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 100, 0, 199, 99, imagecolorallocate($image, 0, 255, 0));
        imagefilledrectangle($image, 200, 0, 299, 99, imagecolorallocate($image, 0, 0, 255));
    });

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('wide.png', $bytes)])->assertOk();

    [$red, $green, $blue] = pixelColor(storedAvatar($user), 128, 128);
    expect($green)->toBeGreaterThan(200)->and($red)->toBeLessThan(40)->and($blue)->toBeLessThan(40);
});

it('turns a phone photo upright using its EXIF orientation', function (int $orientation, string $redSide) {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $redOnTheLeft = pictureBytes('jpeg', 200, 200, function (GdImage $image): void {
        imagefilledrectangle($image, 0, 0, 99, 199, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 100, 0, 199, 199, imagecolorallocate($image, 0, 0, 255));
    });

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('phone.jpg', jpegWithOrientation($redOnTheLeft, $orientation))])->assertOk();

    $sample = ['left' => [30, 128], 'right' => [226, 128], 'top' => [128, 30], 'bottom' => [128, 226]][$redSide];
    expect(pixelColor(storedAvatar($user), ...$sample)[0])->toBeGreaterThan(180);
})->with([
    'upright' => [1, 'left'],
    'mirrored' => [2, 'right'],
    'upside down' => [3, 'right'],
    'turned a quarter clockwise' => [6, 'top'],
    'turned a quarter anticlockwise' => [8, 'bottom'],
]);

it('keeps transparency', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $image = imagecreatetruecolor(300, 300);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('clear.png', ob_get_clean())])->assertOk();

    expect((imagecolorat(storedAvatar($user), 128, 128) >> 24) & 0x7F)->toBe(127);
});

it('keeps nothing from the original file but its pixels', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $jpeg = pictureBytes('jpeg', 300, 300);
    $withComment = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', 14).'GPS 36.19 44.'.substr($jpeg, 2);

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('photo.jpg', $withComment.'<?php system($_GET["c"]); ?>')])->assertOk();

    expect(Storage::disk('public')->get($user->refresh()->avatar_path))
        ->not->toContain('<?php')
        ->not->toContain('GPS');
});

it('replaces the old file', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('first.png', 300, 300)])->assertOk();
    $firstPath = $user->refresh()->avatar_path;

    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('second.png', 300, 300)])->assertOk();

    expect($user->refresh()->avatar_path)->not->toBe($firstPath);
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($user->avatar_path);
    expect(Storage::disk('public')->allFiles('avatars'))->toHaveCount(1);
});

it('accepts a file of exactly 2 MB and refuses one a kilobyte over', function (int $kilobytes, int $status) {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $response = $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('big.png', 300, 300)->size($kilobytes)], ['Accept' => 'application/json']);

    $response->assertStatus($status);
})->with([
    'exactly 2 MB' => [2048, 200],
    'just over' => [2049, 422],
]);

it('answers 422 and keeps the current picture when an upload is refused', function (Closure $upload, string $language, string $message) {
    Storage::fake('public');
    $user = User::factory()->create(['avatar_path' => 'avatars/current.webp']);
    Storage::disk('public')->put('avatars/current.webp', 'current');
    Sanctum::actingAs($user);

    $response = $this->post('/api/v1/me/avatar', ['avatar' => $upload()], ['Accept' => 'application/json', 'Accept-Language' => $language]);

    $response->assertUnprocessable()->assertJsonPath('errors.avatar', [$message]);
    expect($user->refresh()->avatar_path)->toBe('avatars/current.webp')
        ->and(Storage::disk('public')->allFiles('avatars'))->toBe(['avatars/current.webp']);
})->with([
    'too big' => [fn () => UploadedFile::fake()->image('big.png')->size(2049), 'en', 'The picture must not be larger than 2 MB.'],
    'too big, in Kurdish' => [fn () => UploadedFile::fake()->image('big.png')->size(2049), '', 'وێنەکە نابێت لە 2 مێگابایت زیاتر بێت.'],
    'a GIF' => [fn () => UploadedFile::fake()->image('moving.gif'), 'en', 'The picture must be a JPG, PNG or WebP.'],
    'a GIF, in Kurdish' => [fn () => UploadedFile::fake()->image('moving.gif'), '', 'وێنەکە دەبێت JPG، PNG یان WebP بێت.'],
    'a text file' => [fn () => UploadedFile::fake()->createWithContent('notes.txt', 'hello'), 'en', 'The picture must be a JPG, PNG or WebP.'],
    'text renamed to a picture' => [fn () => realUpload('photo.jpg', 'not a picture at all'), 'en', 'The picture must be a JPG, PNG or WebP.'],
    'a script renamed to a picture' => [fn () => realUpload('photo.png', '<?php echo 1;'), 'en', 'The picture must be a JPG, PNG or WebP.'],
    'a cut-off JPG' => [fn () => UploadedFile::fake()->createWithContent('cut.jpg', substr(noisyPictureBytes('jpeg'), 0, 20000)), 'en', 'This picture cannot be read. Please choose another one.'],
    'a cut-off PNG' => [fn () => UploadedFile::fake()->createWithContent('cut.png', substr(noisyPictureBytes('png'), 0, 20000)), 'en', 'This picture cannot be read. Please choose another one.'],
    'a cut-off WebP' => [fn () => UploadedFile::fake()->createWithContent('cut.webp', substr(noisyPictureBytes('webp'), 0, 20000)), 'en', 'This picture cannot be read. Please choose another one.'],
    'a corrupt picture, in Kurdish' => [fn () => UploadedFile::fake()->createWithContent('cut.png', substr(noisyPictureBytes('png'), 0, 20000)), '', 'ئەم وێنەیە ناخوێندرێتەوە. تکایە وێنەیەکی تر هەڵبژێرە.'],
    'a tiny file claiming a huge picture' => [fn () => UploadedFile::fake()->createWithContent('bomb.png', pngClaiming(30000, 30000)), 'en', 'The picture is too large. It must not have more than 12 million pixels.'],
    'a huge picture, in Kurdish' => [fn () => UploadedFile::fake()->createWithContent('bomb.png', pngClaiming(30000, 30000)), '', 'وێنەکە زۆر گەورەیە. نابێت لە 12 ملیۆن پیکسڵ زیاتر بێت.'],
    'one pixel over the limit' => [fn () => UploadedFile::fake()->createWithContent('bomb.png', pngClaiming(4001, 3000)), 'en', 'The picture is too large. It must not have more than 12 million pixels.'],
]);

it('tries to decode a picture of exactly the pixel limit', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $response = $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->createWithContent('limit.png', pngClaiming(4000, 3000))], ['Accept' => 'application/json']);

    $response->assertUnprocessable()->assertJsonPath('errors.avatar', ['This picture cannot be read. Please choose another one.']);
});

it('requires a file', function (array $body, string $language, string $message) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->post('/api/v1/me/avatar', $body, ['Accept' => 'application/json', 'Accept-Language' => $language]);

    $response->assertUnprocessable()->assertJsonPath('errors.avatar', [$message]);
})->with([
    'nothing, in English' => [[], 'en', 'The picture field is required.'],
    'nothing, in Kurdish' => [[], '', 'خانەی وێنە پێویستە.'],
    'text, in English' => [['avatar' => 'photo.jpg'], 'en', 'The picture field must be a file.'],
    'text, in Kurdish' => [['avatar' => 'photo.jpg'], '', 'خانەی وێنە دەبێت فایل بێت.'],
]);

it('answers 422 for a body too big for PHP to read, in the requested language', function (string $language, string $message) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->call('POST', '/api/v1/me/avatar', server: ['CONTENT_LENGTH' => (string) (1024 ** 3), 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => $language]);

    $response->assertUnprocessable()->assertExactJson(['message' => $message, 'errors' => ['avatar' => [$message]]]);
})->with([
    'English' => ['en', 'The picture must not be larger than 2 MB.'],
    'Kurdish' => ['ckb', 'وێنەکە نابێت لە 2 مێگابایت زیاتر بێت.'],
]);

it('answers 401 when a guest uploads', function () {
    $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('photo.png')], ['Accept' => 'application/json'])->assertUnauthorized();
});

it('removes the picture and its file', function () {
    Storage::fake('public');
    $user = User::factory()->create(['avatar_path' => 'avatars/current.webp']);
    Storage::disk('public')->put('avatars/current.webp', 'current');
    Sanctum::actingAs($user);

    $response = $this->deleteJson('/api/v1/me/avatar');

    $response->assertNoContent();
    expect($user->refresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing('avatars/current.webp');
    $this->getJson('/api/v1/me')->assertJsonPath('data.avatar_url', null);
});

it('answers 204 when there is no picture to remove', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->deleteJson('/api/v1/me/avatar')->assertNoContent();
});

it('answers 401 when a guest removes a picture', function () {
    $this->deleteJson('/api/v1/me/avatar')->assertUnauthorized();
});

it('allows 5 uploads a minute per user and answers 429 after that', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/me/avatar')->assertUnprocessable();
    }

    $this->postJson('/api/v1/me/avatar')->assertTooManyRequests()->assertHeader('Retry-After');
});

it('asks the person to retry when two other pictures are being decoded', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $avatars = app(AvatarService::class);
    $avatars->decodeWaitSeconds = 0;
    app()->instance(AvatarService::class, $avatars);
    Redis::set('avatar-decodes1', 'busy');
    Redis::set('avatar-decodes2', 'busy');

    $response = $this->post('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 300, 300)], ['Accept' => 'application/json']);

    $response->assertTooManyRequests()->assertHeader('Retry-After', 5);
    expect($user->refresh()->avatar_path)->toBeNull();
});
