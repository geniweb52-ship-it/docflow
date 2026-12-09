<?php

it('répond sans authentification quand la base est joignable', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson(['status' => 'ok', 'database' => 'ok']);
});
