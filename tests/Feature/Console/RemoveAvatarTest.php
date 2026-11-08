<?php

use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('removes a bad picture by username', function () {
    Storage::fake('public');
    $user = User::factory()->create(['username' => 'ئالوەند', 'avatar_path' => 'avatars/bad.webp']);
    Storage::disk('public')->put('avatars/bad.webp', 'bad');

    $this->artisan('avatar:remove', ['username' => 'ئالوەند'])->assertSuccessful();

    expect($user->refresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing('avatars/bad.webp');
});

it('fails for an unknown username', function () {
    $this->artisan('avatar:remove', ['username' => 'نەناسراو'])
        ->expectsOutput('No such user.')
        ->assertFailed();
});
