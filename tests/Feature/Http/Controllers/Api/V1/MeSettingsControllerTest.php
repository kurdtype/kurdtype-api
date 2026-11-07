<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * A valid body with one or more settings changed.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function settingsBody(array $changes = []): array
{
    return [...['language' => 'en', 'duration' => 60, 'theme' => 'sunset', 'font_size' => 32, 'sound' => true, 'caret' => 'block'], ...$changes];
}

it('saves the whole settings object and returns it', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->putJson('/api/v1/me/settings', settingsBody());

    $response->assertOk()->assertExactJson(['data' => settingsBody()]);
    expect($user->refresh()->settings)->toEqual(settingsBody());
    expect($this->getJson('/api/v1/me')->json('data.settings'))->toEqual(settingsBody());
});

it('accepts each end of the font size range and a false sound', function (array $changes) {
    Sanctum::actingAs(User::factory()->create());

    $this->putJson('/api/v1/me/settings', settingsBody($changes))->assertOk()->assertExactJson(['data' => settingsBody($changes)]);
})->with([
    'the smallest font' => [['font_size' => 16]],
    'the largest font' => [['font_size' => 48]],
    'sound off' => [['sound' => false]],
]);

it('ignores settings that are not in the contract', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/me/settings', settingsBody(['is_admin' => true]))->assertOk();

    expect($user->refresh()->settings)->toEqual(settingsBody());
});

it('answers 401 for a guest', function () {
    $this->putJson('/api/v1/me/settings', settingsBody())->assertUnauthorized();
});

it('answers 422 for settings outside the contract and saves nothing', function (string $field, mixed $value) {
    $user = User::factory()->create();
    $settingsBefore = $user->settings;
    Sanctum::actingAs($user);

    $response = $this->putJson('/api/v1/me/settings', settingsBody([$field => $value]));

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect($user->refresh()->settings)->toEqual($settingsBefore);
})->with([
    'a language we do not speak' => ['language', 'fr'],
    'a language that is not text' => ['language', ['ckb']],
    'a duration that does not exist' => ['duration', 20],
    'a duration sent as text' => ['duration', '30'],
    'a theme that does not exist' => ['theme', 'neon'],
    'a font too small' => ['font_size', 15],
    'a font too large' => ['font_size', 49],
    'a font size with decimals' => ['font_size', 20.5],
    'a font size sent as text' => ['font_size', '20'],
    'a sound that is a number' => ['sound', 1],
    'a sound that is text' => ['sound', 'true'],
    'a caret that does not exist' => ['caret', 'dot'],
]);

it('requires every setting', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->putJson('/api/v1/me/settings', []);

    $response->assertUnprocessable()->assertJsonValidationErrors(['language', 'duration', 'theme', 'font_size', 'sound', 'caret']);
});

it('explains bad settings in the requested language', function (string $language, array $errors) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->putJson('/api/v1/me/settings', settingsBody(['language' => 'fr', 'theme' => 'neon', 'font_size' => 99, 'sound' => 'yes', 'caret' => null]));

    $response->assertUnprocessable()->assertJsonPath('errors', $errors);
})->with([
    'English' => ['en', [
        'language' => ['The selected language is invalid.'],
        'theme' => ['The selected theme is invalid.'],
        'font_size' => ['The font size field must be between 16 and 48.'],
        'sound' => ['The sound field must be true or false.'],
        'caret' => ['The caret field is required.'],
    ]],
    'Kurdish by default' => ['', [
        'language' => ['بەهای زمان هەڵەیە.'],
        'theme' => ['بەهای ڕووکار هەڵەیە.'],
        'font_size' => ['خانەی قەبارەی فۆنت دەبێت لە نێوان 16 و 48 بێت.'],
        'sound' => ['خانەی دەنگ دەبێت ڕاست یان هەڵە بێت.'],
        'caret' => ['خانەی نیشانەی نووسین پێویستە.'],
    ]],
]);
