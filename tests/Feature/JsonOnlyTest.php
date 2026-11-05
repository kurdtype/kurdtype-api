<?php

it('returns 404 at the root because the API serves no web pages', function () {
    $response = $this->getJson('/');

    $response->assertNotFound();
});
