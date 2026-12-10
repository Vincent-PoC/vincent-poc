<?php

it('returns pong without authentication', function () {
    $this->getJson('/api/ping')
        ->assertOk()
        ->assertExactJsonStructure(['message', 'timestamp', 'commit'])
        ->assertJsonPath('message', 'pong')
        ->assertJsonPath('commit', null);
});

it('reports the commit of the running deploy', function () {
    config(['app.commit' => 'abc123']);

    $this->getJson('/api/ping')->assertJsonPath('commit', 'abc123');
});

it('is rate limited', function () {
    $this->getJson('/api/ping')
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', '120');
});

it('returns 429 once the per-minute limit is used up', function () {
    config(['app.api_rate_limit' => 2]);

    $this->getJson('/api/ping')->assertOk();
    $this->getJson('/api/ping')->assertOk();
    $this->getJson('/api/ping')->assertTooManyRequests();
});

it('sends a deny-all CSP', function () {
    $this->getJson('/api/ping')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
});

it('allows CORS from an allowlisted origin', function (string $origin) {
    $this->getJson('/api/ping', ['Origin' => $origin])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', $origin);
})->with([
    'localhost' => 'http://localhost:3000',
    'pages domain' => 'https://evcs.example.pages.dev',
]);

it('does not allow CORS from other origins', function () {
    $this->getJson('/api/ping', ['Origin' => 'https://evil.example.com'])
        ->assertHeaderMissing('Access-Control-Allow-Origin');
});
