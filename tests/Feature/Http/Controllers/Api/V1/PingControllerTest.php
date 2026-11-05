<?php

it('returns the status ok body from the contract without a token', function () {
    $response = $this->getJson('/api/v1/ping');

    $response->assertOk()->assertExactJson(['status' => 'ok']);
});
