<?php

use App\Models\Word;

it('gives a guest 100 random words by default', function () {
    Word::factory()->count(12)->create();

    $response = $this->getJson('/api/v1/words');

    $response->assertOk()->assertJsonCount(100, 'data');
});

it('gives exactly the number of words asked for, however short the list is', function (int $count) {
    Word::factory()->count(12)->create();

    $response = $this->getJson("/api/v1/words?count={$count}");

    $response->assertOk()->assertJsonCount($count, 'data');
})->with(['the smallest count' => [10], 'the largest count' => [300]]);

it('only sends words from the list, and sends each before repeating any', function () {
    $word = Word::factory()->count(12)->create()->pluck('word')->sort()->values()->all();

    $response = $this->getJson('/api/v1/words?count=12');

    expect(collect($response->json('data'))->sort()->values()->all())->toBe($word);
});

it('keeps Kurdish letters intact', function () {
    Word::factory()->create(['word' => 'کوردستان']);

    $response = $this->getJson('/api/v1/words?count=10');

    expect($response->json('data'))->toBe(array_fill(0, 10, 'کوردستان'));
});

it('answers 422 for a count outside the contract', function (mixed $count) {
    Word::factory()->create();

    $response = $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/words?'.http_build_query(['count' => $count]));

    $response->assertUnprocessable()->assertJsonValidationErrors(['count']);
})->with([
    'too few' => [9],
    'too many' => [301],
    'not a number' => ['many'],
    'a decimal' => [10.5],
]);

it('explains a bad count in English on request', function () {
    $response = $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/words?count=5');

    $response->assertUnprocessable()
        ->assertJsonPath('errors.count', ['The count field must be between 10 and 300.']);
});

it('explains a bad count in Kurdish by default', function () {
    $response = $this->withHeader('Accept-Language', '')->getJson('/api/v1/words?count=5');

    $response->assertUnprocessable()
        ->assertJsonPath('errors.count', ['خانەی ژمارەی وشەکان دەبێت لە نێوان 10 و 300 بێت.']);
});

it('answers 503 rather than hang when no words have been seeded', function (string $language, string $message) {
    $response = $this->withHeader('Accept-Language', $language)->getJson('/api/v1/words');

    $response->assertServiceUnavailable()->assertExactJson(['message' => $message]);
})->with([
    'English' => ['en', 'No words are available right now. Please try again later.'],
    'Kurdish by default' => ['', 'لە ئێستادا هیچ وشەیەک بەردەست نییە. تکایە دواتر هەوڵ بدەرەوە.'],
]);
