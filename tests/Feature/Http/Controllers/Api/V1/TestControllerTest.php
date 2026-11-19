<?php

use App\Enums\RejectReason;
use App\Enums\TestStatus;
use App\Events\LeaderboardUpdated;
use App\Exceptions\TestExpired;
use App\Models\Test;
use App\Models\User;
use App\Models\Word;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Start a test at noon for a logged-in user, then move the clock to the moment
 * they send the result, so that no time check reads the real time.
 *
 * @param  array<string, mixed>  $attributes
 */
function testFinishedAfter(float $seconds, array $attributes = [], ?User $user = null): Test
{
    Carbon::setTestNow('2026-11-05 12:00:00.000');

    $test = Test::factory()->for($user ?? User::factory())->create($attributes);

    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00.000')->addMilliseconds((int) ($seconds * 1000)));

    return $test;
}

it('creates a test with enough words for its duration and leaves the clock stopped', function (int $duration, int $wordCount) {
    $user = User::factory()->create();
    Word::factory()->count(12)->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/tests', ['duration' => $duration]);

    $response->assertCreated()
        ->assertJsonPath('data.duration', $duration)
        ->assertJsonCount($wordCount, 'data.words');
    $test = Test::query()->sole();
    expect(array_keys($response->json('data')))->toBe(['id', 'duration', 'words'])
        ->and($response->json('data.id'))->toBe($test->id)
        ->and(Str::isUlid($test->id))->toBeTrue()
        ->and($test->user_id)->toBe($user->id)
        ->and($test->duration_s)->toBe($duration)
        ->and($test->words)->toBe($response->json('data.words'))
        ->and($test->status)->toBe(TestStatus::Ready)
        ->and($test->started_at)->toBeNull();
})->with([
    '15 seconds' => [15, 75],
    '30 seconds' => [30, 150],
    '60 seconds' => [60, 300],
    '120 seconds' => [120, 600],
]);

it('takes the words from the server and ignores a start time in the request', function () {
    Word::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/tests', ['duration' => 15, 'started_at' => '2020-01-01T00:00:00+00:00', 'words' => ['ئاو']])
        ->assertCreated();

    $test = Test::query()->sole();
    expect($test->words)->not->toBe(['ئاو'])
        ->and($test->started_at)->toBeNull();
});

it('answers 503 and creates nothing when no words have been seeded', function (string $language, string $message) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', $language)->postJson('/api/v1/tests', ['duration' => 15]);

    $response->assertServiceUnavailable()->assertExactJson(['message' => $message]);
    expect(Test::query()->count())->toBe(0);
})->with([
    'English' => ['en', 'No words are available right now. Please try again later.'],
    'Kurdish by default' => ['', 'لە ئێستادا هیچ وشەیەک بەردەست نییە. تکایە دواتر هەوڵ بدەرەوە.'],
]);

it('answers 401 when a guest starts a test', function () {
    $response = $this->postJson('/api/v1/tests', ['duration' => 15]);

    $response->assertUnauthorized();
    expect(Test::query()->count())->toBe(0);
});

it('answers 422 for a duration outside the contract', function (array $body) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/api/v1/tests', $body);

    $response->assertUnprocessable()->assertJsonValidationErrors(['duration']);
    expect(Test::query()->count())->toBe(0);
})->with([
    'missing' => [[]],
    'not an allowed length' => [['duration' => 20]],
    'a string' => [['duration' => '15']],
    'text' => [['duration' => 'long']],
]);

it('explains a bad duration in Kurdish by default', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', '')->postJson('/api/v1/tests', ['duration' => 20]);

    $response->assertUnprocessable()->assertJsonPath('errors.duration', ['بەهای ماوە هەڵەیە.']);
});

it('starts the clock on the server, ignoring a time in the request', function () {
    Carbon::setTestNow('2026-11-05 12:00:00.250');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/start", ['started_at' => '2020-01-01T00:00:00+00:00']);

    $response->assertOk()->assertExactJson(['data' => [
        'id' => $test->id,
        'started_at' => '2026-11-05T12:00:00+00:00',
    ]]);
    $test->refresh();
    expect($test->status)->toBe(TestStatus::Started)
        ->and($test->started_at->format('Y-m-d H:i:s.v'))->toBe('2026-11-05 12:00:00.250');
});

it('does not count the wait before the first typed character', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    Carbon::setTestNow('2026-11-05 12:05:00');
    $this->postJson("/api/v1/tests/{$test->id}/start")->assertOk();

    Carbon::setTestNow('2026-11-05 12:05:15');
    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.reject_reason', null);
});

it('keeps the first start time when the start is sent again', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);
    $this->postJson("/api/v1/tests/{$test->id}/start")->assertOk();

    Carbon::setTestNow('2026-11-05 12:00:10');
    $response = $this->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertOk()->assertJsonPath('data.started_at', '2026-11-05T12:00:00+00:00');
    expect($test->refresh()->started_at->toDateTimeString())->toBe('2026-11-05 12:00:00');
});

it('answers 401 when a guest starts the clock', function () {
    $test = Test::factory()->ready()->create();

    $response = $this->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertUnauthorized();
    expect($test->refresh()->status)->toBe(TestStatus::Ready);
});

it('answers 403 when someone else starts the clock', function () {
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', 'en')->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertForbidden()->assertExactJson(['message' => 'You are not allowed to do this.']);
    expect($test->refresh()->status)->toBe(TestStatus::Ready);
});

it('answers 404 when the test to start does not exist', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson('/api/v1/tests/01JC8Q2W3E4R5T6Y7V8J9K0M1A/start');

    $response->assertNotFound()->assertExactJson(['message' => 'Not found.']);
});

it('answers 409 when the test to start is already finished', function () {
    $test = Test::factory()->completed()->create(['started_at' => '2026-11-05 12:00:00']);
    Sanctum::actingAs($test->user);

    $response = $this->withHeader('Accept-Language', 'en')->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertConflict()->assertExactJson(['message' => 'This test is already finished.']);
    expect($test->refresh()->started_at->toDateTimeString())->toBe('2026-11-05 12:00:00');
});

it('answers 410 and leaves the test unstarted when its words waited over 10 minutes', function (string $language, string $message) {
    Carbon::setTestNow('2026-11-05 12:00:00.000');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    Carbon::setTestNow('2026-11-05 12:10:00.001');
    $response = $this->withHeader('Accept-Language', $language)->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertGone()->assertExactJson(['message' => $message]);
    $test->refresh();
    expect($test->status)->toBe(TestStatus::Ready)
        ->and($test->started_at)->toBeNull();
})->with([
    'English' => ['en', 'This test has expired. Please get new words.'],
    'Kurdish by default' => ['', 'کاتی ئەم تاقیکردنەوەیە بەسەرچووە. تکایە وشەی نوێ وەربگرە.'],
]);

it('does not report an expired test, because a tab left open is normal use', function () {
    Exceptions::fake();
    Carbon::setTestNow('2026-11-05 12:00:00.000');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    Carbon::setTestNow('2026-11-05 12:10:00.001');
    $this->postJson("/api/v1/tests/{$test->id}/start")->assertGone();

    Exceptions::assertNotReported(TestExpired::class);
});

it('still starts a test exactly 10 minutes after it was created', function () {
    Carbon::setTestNow('2026-11-05 12:00:00.000');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    Carbon::setTestNow('2026-11-05 12:10:00.000');
    $response = $this->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertOk();
});

it('keeps answering a repeat start of an old test that did start in time', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);
    Carbon::setTestNow('2026-11-05 12:09:00');
    $this->postJson("/api/v1/tests/{$test->id}/start")->assertOk();

    Carbon::setTestNow('2026-11-05 12:30:00');
    $response = $this->postJson("/api/v1/tests/{$test->id}/start");

    $response->assertOk()->assertJsonPath('data.started_at', '2026-11-05T12:09:00+00:00');
});

it('allows 20 new tests a minute per user and answers 429 after that', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    Word::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 20) as $attempt) {
        $this->postJson('/api/v1/tests', ['duration' => 15])->assertCreated();
    }

    $this->postJson('/api/v1/tests', ['duration' => 15])->assertTooManyRequests()->assertHeader('Retry-After');
});

it('allows 500 new tests a day per user', function () {
    Carbon::setTestNow('2026-11-05 00:00:00');
    Word::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 25) as $minute) {
        foreach (range(1, 20) as $attempt) {
            $this->postJson('/api/v1/tests', ['duration' => 15])->assertCreated();
        }

        Carbon::setTestNow(now()->addMinutes(1)->addSecond());
    }

    $this->postJson('/api/v1/tests', ['duration' => 15])->assertTooManyRequests()->assertHeader('Retry-After');
});

it('allows 30 starts a minute per user and answers 429 after that', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $url = '/api/v1/tests/01JC8Q2W3E4R5T6Y7V8J9K0M1A/start';
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 30) as $attempt) {
        $this->postJson($url)->assertNotFound();
    }

    $this->postJson($url)->assertTooManyRequests()->assertHeader('Retry-After');
});

it('answers 409 when the clock was never started and leaves the test open', function (string $language, string $message) {
    $test = Test::factory()->ready()->create();
    Sanctum::actingAs($test->user);

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب')]);

    $response->assertConflict()->assertExactJson(['message' => $message]);
    expect($test->refresh()->status)->toBe(TestStatus::Ready);
})->with([
    'English' => ['en', 'This test has not started yet.'],
    'Kurdish by default' => ['', 'ئەم تاقیکردنەوەیە هێشتا دەستی پێ نەکردووە.'],
]);

it('finishes a correct test and checks the WPM math, spaces included', function () {
    $user = User::factory()->create();
    $keystrokes = humanKeystrokes(str_repeat('کتێب ', 44), 30);
    $test = testFinishedAfter(30.5, ['duration_s' => 30, 'words' => array_fill(0, 44, 'کتێب')], $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => $keystrokes]);

    $response->assertOk()->assertExactJson(['data' => [
        'id' => $test->id,
        'duration' => 30,
        'status' => 'completed',
        'wpm' => 88.0,
        'raw_wpm' => 88.0,
        'accuracy' => 100.0,
        'correct_chars' => 220,
        'incorrect_chars' => 0,
        'is_personal_best' => true,
        'rank' => 1,
        'reject_reason' => null,
        'finished_at' => '2026-11-05T12:00:30+00:00',
    ]]);
    $test->refresh();
    expect($test->status)->toBe(TestStatus::Completed)
        ->and($test->wpm)->toBe(88.0)
        ->and($test->raw_wpm)->toBe(88.0)
        ->and($test->accuracy)->toBe(100.0)
        ->and($test->correct_chars)->toBe(220)
        ->and($test->incorrect_chars)->toBe(0)
        ->and($test->extra_chars)->toBe(0)
        ->and($test->missed_chars)->toBe(0)
        ->and($test->keystrokes)->toBe($keystrokes)
        ->and($test->reject_reason)->toBeNull()
        ->and($test->finished_at->format('Y-m-d H:i:s.v'))->toBe('2026-11-05 12:00:30.500');
});

it('ignores any score the browser sends', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", [
        'keystrokes' => humanKeystrokes('کتێب ئاو جوان'),
        'wpm' => 299,
        'raw_wpm' => 299,
        'accuracy' => 100,
        'status' => 'completed',
    ]);

    $response->assertOk()->assertJsonPath('data.wpm', 10.4);
    expect($test->refresh()->wpm)->toBe(10.4);
});

it('saves a rejected test with its exact reason and gives the user one general sentence', function (float $seconds, string $text, RejectReason $reason) {
    $user = User::factory()->create();
    $keystrokes = humanKeystrokes($text);
    $test = testFinishedAfter($seconds, ['words' => array_fill(0, 200, 'کتێب')], $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => $keystrokes]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.reject_reason', 'This test was not accepted because it did not pass our checks, so it does not count.')
        ->assertJsonPath('data.is_personal_best', false)
        ->assertJsonPath('data.rank', null);
    $test->refresh();
    expect($test->status)->toBe(TestStatus::Rejected)
        ->and($test->reject_reason)->toBe($reason)
        ->and($test->keystrokes)->toBe($keystrokes)
        ->and($test->finished_at)->not->toBeNull();
})->with([
    'too fast' => [12.999, 'کتێب', RejectReason::FinishedTooEarly],
    'too late' => [18.001, 'کتێب', RejectReason::FinishedTooLate],
    '400 WPM' => [15, str_repeat('کتێب ', 100), RejectReason::WpmTooHigh],
    'other words' => [15, 'جوان باران خۆر', RejectReason::WordsMismatch],
]);

it('rejects robot keystrokes', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, ['words' => array_fill(0, 10, 'کتێب')], $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => robotKeystrokes(str_repeat('کتێب ', 10))]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.reject_reason', 'This test was not accepted because it did not pass our checks, so it does not count.');
    expect($test->refresh()->reject_reason)->toBe(RejectReason::RoboticTiming);
});

it('rejects a test that stopped before its last 5 seconds', function (string $language, string $message) {
    $user = User::factory()->create();
    $keystrokes = humanKeystrokes('کتێب ئاو جوان', 9);
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', $language)
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => $keystrokes]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.reject_reason', $message);
    expect($test->refresh()->reject_reason)->toBe(RejectReason::Afk);
})->with([
    'English' => ['en', 'This test was not accepted because it did not pass our checks, so it does not count.'],
    'Kurdish by default' => ['', 'ئەم تاقیکردنەوەیە وەرنەگیرا چونکە پشکنینەکانمانی تێنەپەڕاند، بۆیە ناژمێردرێت.'],
]);

it('accepts a result at either edge of the time window', function (float $seconds) {
    $user = User::factory()->create();
    $test = testFinishedAfter($seconds, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب')]);

    $response->assertOk()->assertJsonPath('data.status', 'completed');
})->with(['the exact duration' => [15], 'three seconds later' => [18]]);

it('rejects a test with no keystrokes instead of refusing the request', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => []]);

    $response->assertOk()->assertJsonPath('data.status', 'rejected');
    expect($test->refresh()->reject_reason)->toBe(RejectReason::WordsMismatch);
});

it('explains a rejected test in Kurdish by default', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(12, user: $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', '')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب')]);

    $response->assertOk()
        ->assertJsonPath('data.reject_reason', 'ئەم تاقیکردنەوەیە وەرنەگیرا چونکە پشکنینەکانمانی تێنەپەڕاند، بۆیە ناژمێردرێت.');
});

it('finishes a test with Backspace past the last served word', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, ['words' => ['ئاو']], $user);
    Sanctum::actingAs($user);
    $keystrokes = [...humanKeystrokes('ئاو ک ن '), ['k' => 'Backspace', 't' => 14900]];

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => $keystrokes]);

    $response->assertOk()->assertJsonPath('data.correct_chars', 4);
});

it('stores only the keys that typed or erased something', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => [
        ['k' => 'Shift', 't' => 100],
        ['k' => 'ک', 't' => 200],
        ['k' => 'Backspace', 't' => 300],
        ['k' => 'ک', 't' => 400],
    ]])->assertOk();

    expect($test->refresh()->keystrokes)->toBe([
        ['k' => 'ک', 't' => 200],
        ['k' => 'Backspace', 't' => 300],
        ['k' => 'ک', 't' => 400],
    ]);
});

it('accepts the largest allowed log', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);
    $keystrokes = array_fill(0, 5000, ['k' => 'Shift', 't' => 100]);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => $keystrokes]);

    $response->assertOk();
});

it('answers 404 when the test does not exist', function (string $id) {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson("/api/v1/tests/{$id}/finish", ['keystrokes' => []]);

    $response->assertNotFound()->assertExactJson(['message' => 'Not found.']);
})->with([
    'an unknown id' => ['01JC8Q2W3E4R5T6Y7V8J9K0M1A'],
    'not a ULID' => ['not-a-ulid'],
]);

it('answers 403 when the test belongs to someone else', function () {
    $test = testFinishedAfter(15);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب')]);

    $response->assertForbidden()->assertExactJson(['message' => 'You are not allowed to do this.']);
    expect($test->refresh()->status)->toBe(TestStatus::Started);
});

it('answers 403 in Kurdish by default', function () {
    $test = testFinishedAfter(15);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->withHeader('Accept-Language', '')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => []]);

    $response->assertForbidden()->assertExactJson(['message' => 'ڕێگەت پێ نادرێت ئەم کارە بکەیت.']);
});

it('answers a repeat finish with the saved result and ignores its keystrokes', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);
    $url = "/api/v1/tests/{$test->id}/finish";
    $firstResult = $this->postJson($url, ['keystrokes' => humanKeystrokes('کتێب')])->assertOk()->json();
    Event::fake([LeaderboardUpdated::class]);

    $response = $this->postJson($url, ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')]);

    $response->assertOk()->assertExactJson($firstResult);
    expect($firstResult['data']['rank'])->toBe(1);
    expect($test->refresh()->correct_chars)->toBe(4);
    Event::assertNotDispatched(LeaderboardUpdated::class);
});

it('keeps a personal best on a repeat finish after a better test', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);
    $url = "/api/v1/tests/{$test->id}/finish";
    $this->postJson($url, ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')])->assertJsonPath('data.is_personal_best', true);
    $this->travel(1)->minute();
    Test::factory()->for($user)->completed(200)->create(['duration_s' => 15]);

    $response = $this->postJson($url, ['keystrokes' => []]);

    $response->assertOk()->assertJsonPath('data.is_personal_best', true);
});

it('answers a repeat finish of a rejected test with the general sentence in Kurdish by default', function () {
    $test = Test::factory()->rejected()->create(['reject_reason' => RejectReason::Afk]);
    Sanctum::actingAs($test->user);

    $response = $this->withHeader('Accept-Language', '')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => []]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.reject_reason', 'ئەم تاقیکردنەوەیە وەرنەگیرا چونکە پشکنینەکانمانی تێنەپەڕاند، بۆیە ناژمێردرێت.')
        ->assertJsonPath('data.is_personal_best', false)
        ->assertJsonPath('data.rank', null);
    expect($test->refresh()->status)->toBe(TestStatus::Rejected);
});

it('answers 401 when a guest finishes a test', function () {
    $test = Test::factory()->create();

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => []]);

    $response->assertUnauthorized();
    expect($test->refresh()->status)->toBe(TestStatus::Started);
});

it('answers 422 for a bad keystroke log and leaves the test open', function (array $body, string $field) {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", $body);

    $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect($test->refresh()->status)->toBe(TestStatus::Started);
})->with(fn (): array => [
    'missing' => [[], 'keystrokes'],
    'not a list' => [['keystrokes' => 'ئاو'], 'keystrokes'],
    'a string of spaces' => [['keystrokes' => '   '], 'keystrokes'],
    'an object' => [['keystrokes' => ['a' => ['k' => 'ئ', 't' => 1]]], 'keystrokes'],
    'too many' => [['keystrokes' => array_fill(0, 5001, ['k' => 'ئ', 't' => 1])], 'keystrokes'],
    'an item that is not a keystroke' => [['keystrokes' => ['ئ']], 'keystrokes.0'],
    'an item with extra fields' => [['keystrokes' => [['k' => 'ئ', 't' => 1, 'wpm' => 300]]], 'keystrokes.0'],
    'no key' => [['keystrokes' => [['t' => 1]]], 'keystrokes.0.k'],
    'a key that is not text' => [['keystrokes' => [['k' => 5, 't' => 1]]], 'keystrokes.0.k'],
    'an empty key' => [['keystrokes' => [['k' => '', 't' => 1]]], 'keystrokes.0.k'],
    'a key that is too long' => [['keystrokes' => [['k' => str_repeat('ئ', 33), 't' => 1]]], 'keystrokes.0.k'],
    'no time' => [['keystrokes' => [['k' => 'ئ']]], 'keystrokes.0.t'],
    'a negative time' => [['keystrokes' => [['k' => 'ئ', 't' => -1]]], 'keystrokes.0.t'],
    'a decimal time' => [['keystrokes' => [['k' => 'ئ', 't' => 1.5]]], 'keystrokes.0.t'],
    'a time sent as text' => [['keystrokes' => [['k' => 'ئ', 't' => '1']]], 'keystrokes.0.t'],
]);

it('refuses an oversized log without checking every entry in it', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', 'en')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => array_fill(0, 5001, 'not a keystroke')]);

    $response->assertUnprocessable()->assertExactJson([
        'message' => 'The keystrokes field must not have more than 5000 items.',
        'errors' => ['keystrokes' => ['The keystrokes field must not have more than 5000 items.']],
    ]);
});

it('answers 422 rather than 500 for a list key that is not valid text', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish?keystrokes%5B%FF%5D=a", []);

    $response->assertUnprocessable()->assertJsonValidationErrors(['keystrokes']);
    expect($test->refresh()->status)->toBe(TestStatus::Started);
});

it('explains a bad keystroke log in Kurdish by default', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->withHeader('Accept-Language', '')
        ->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => [['k' => 'ئ', 't' => -1]]]);

    $response->assertUnprocessable()
        ->assertJsonPath('errors', ['keystrokes.0.t' => ['خانەی کاتی کلیل نابێت لە 0 کەمتر بێت.']]);
});

it('allows 10 finishes a minute per user and answers 429 after that', function () {
    Carbon::setTestNow('2026-11-05 12:00:00');
    $user = User::factory()->create();
    $url = '/api/v1/tests/01JC8Q2W3E4R5T6Y7V8J9K0M1A/finish';
    Sanctum::actingAs($user);

    foreach (range(1, 10) as $attempt) {
        $this->postJson($url, ['keystrokes' => []])->assertNotFound();
    }

    $this->postJson($url, ['keystrokes' => []])->assertTooManyRequests()->assertHeader('Retry-After');

    Sanctum::actingAs(User::factory()->create());
    $this->postJson($url, ['keystrokes' => []])->assertNotFound();

    Sanctum::actingAs($user);
    Carbon::setTestNow('2026-11-05 12:01:01');
    $this->postJson($url, ['keystrokes' => []])->assertNotFound();
});

it('marks the first completed test as a personal best', function () {
    $user = User::factory()->create();
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')]);

    $response->assertJsonPath('data.is_personal_best', true);
});

it('compares a test with the best so far for its duration', function (float $bestSoFar, bool $isPersonalBest) {
    $user = User::factory()->create();
    Test::factory()->for($user)->completed($bestSoFar)->create(['duration_s' => 15]);
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')]);

    $response->assertJsonPath('data.wpm', 10.4)->assertJsonPath('data.is_personal_best', $isPersonalBest);
})->with([
    'beats it' => [10.39, true],
    'ties with it' => [10.4, false],
    'falls short of it' => [10.41, false],
]);

it('ignores scores that are not the user\'s completed tests for this duration', function () {
    $user = User::factory()->create();
    Test::factory()->for($user)->rejected(250)->create(['duration_s' => 15]);
    Test::factory()->for($user)->completed(250)->create(['duration_s' => 30]);
    Test::factory()->completed(250)->create(['duration_s' => 15]);
    $test = testFinishedAfter(15, user: $user);
    Sanctum::actingAs($user);

    $response = $this->postJson("/api/v1/tests/{$test->id}/finish", ['keystrokes' => humanKeystrokes('کتێب ئاو جوان')]);

    $response->assertJsonPath('data.is_personal_best', true);
});
