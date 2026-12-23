<?php

use App\Models\CalendarItem;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Spatie\Activitylog\Models\Activity;

/*
 * Signing Claude in to the MCP server, the way a real MCP client does it: find the
 * sign-in details, register, have a person approve it, then swap the code it is given
 * for a token.
 */

const CLAUDE_CALLBACK = 'https://claude.ai/api/mcp/auth_callback';
const CODE_VERIFIER = 'a-code-verifier-that-is-at-least-43-characters-long';

beforeEach(function () {
    // Made once, since it is slow.
    static $keys = null;
    $keys ??= (function () {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);

        return [$private, openssl_pkey_get_details($key)['key']];
    })();

    // On one line with \n in it, the way the live site is given them.
    config([
        'passport.private_key' => str_replace("\n", '\n', $keys[0]),
        'passport.public_key' => str_replace("\n", '\n', $keys[1]),
    ]);
});

function registerClaude(object $test, string $callback = CLAUDE_CALLBACK): TestResponse
{
    return $test->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$callback]]);
}

function authorizeUrl(string $clientId): string
{
    return route('passport.authorizations.authorize', [
        'response_type' => 'code',
        'client_id' => $clientId,
        'redirect_uri' => CLAUDE_CALLBACK,
        'scope' => 'mcp:use',
        'state' => 'some-state',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', CODE_VERIFIER, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]);
}

function approveClaude(object $test, User $user, string $clientId): TestResponse
{
    $test->actingAs($user)->get(authorizeUrl($clientId))->assertOk();

    return $test->post(route('passport.authorizations.approve'), ['auth_token' => session('authToken')]);
}

function tokensFor(object $test, User $user): array
{
    $clientId = registerClaude($test)->json('client_id');
    parse_str(parse_url(approveClaude($test, $user, $clientId)->headers->get('Location'), PHP_URL_QUERY), $query);

    $tokens = $test->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => CLAUDE_CALLBACK,
        'code' => $query['code'],
        'code_verifier' => CODE_VERIFIER,
    ])->assertOk()->json();

    // The person's browser is signed in. Claude only has the token.
    auth()->forgetGuards();
    $test->flushSession();

    return [...$tokens, 'client_id' => $clientId];
}

function callDayTool(object $test, ?string $token = null): TestResponse
{
    return callTool($test, 'list-day-calendar-items', ['date' => '2026-10-21'], $token);
}

function callTool(object $test, string $name, array $arguments, ?string $token = null): TestResponse
{
    return $test->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => $name, 'arguments' => $arguments],
    ], $token === null ? [] : ['Authorization' => "Bearer {$token}"]);
}

test('a request without a valid token is refused and told where to sign in', function (?string $token) {
    callDayTool($this, $token)
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');
})->with(['no token' => [null], 'a made-up token' => ['not-a-token']]);

test('a request that does not ask for JSON is refused too, not redirected to sign in', function () {
    $this->post('/mcp')->assertUnauthorized();
});

test('being signed in to the site is not enough to use the MCP server', function () {
    $this->actingAs(User::factory()->create(), 'web');

    callDayTool($this)->assertUnauthorized();
});

test('a client can find the sign-in details', function () {
    $this->getJson('/.well-known/oauth-protected-resource/mcp')
        ->assertOk()
        ->assertJson(['resource' => url('/mcp'), 'authorization_servers' => [url('/')], 'scopes_supported' => ['mcp:use']]);

    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJson([
            'authorization_endpoint' => url('/oauth/authorize'),
            'token_endpoint' => url('/oauth/token'),
            'registration_endpoint' => url('/oauth/register'),
            'code_challenge_methods_supported' => ['S256'],
        ]);
});

test('Claude and programs on your own machine can register', function (string $callback) {
    registerClaude($this, $callback)
        ->assertCreated()
        ->assertJson(['redirect_uris' => [$callback], 'token_endpoint_auth_method' => 'none']);
})->with([CLAUDE_CALLBACK, 'http://localhost:3118/callback', 'http://127.0.0.1:3118/callback']);

test('a client on another site cannot register', function (string $callback) {
    registerClaude($this, $callback)
        ->assertBadRequest()
        ->assertJson(['error' => 'invalid_redirect_uri']);

    expect(Client::count())->toBe(0);
})->with(['https://example.com/callback', 'https://claude.ai.example.com/callback']);

test('approving access goes through the usual sign-in first', function () {
    $user = User::factory()->create();
    $url = authorizeUrl(registerClaude($this)->json('client_id'));

    $this->get($url)->assertRedirect(route('login'));

    $location = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->headers->get('Location');

    // Back to the same approval page, with its details in another order.
    parse_str(parse_url($url, PHP_URL_QUERY), $asked);
    parse_str(parse_url($location, PHP_URL_QUERY), $returned);
    expect($location)->toStartWith(route('passport.authorizations.authorize').'?')
        ->and($returned)->toEqualCanonicalizing($asked)
        ->and($returned)->toHaveKeys(array_keys($asked));
});

test('the approval page says who is asking, for what, and where it sends you', function () {
    $user = User::factory()->create();
    $clientId = registerClaude($this)->json('client_id');

    $this->actingAs($user)->get(authorizeUrl($clientId))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/Authorize')
            ->where('client', ['id' => $clientId, 'name' => 'Claude'])
            ->where('redirectHost', 'claude.ai')
            ->where('email', $user->email)
            ->where('scopes', ['See your calendar items, categories, sub-categories and flags, and add, change and delete calendar items'])
            ->where('authToken', session('authToken')));
});

test('cancelling sends you back to Claude without access', function () {
    $clientId = registerClaude($this)->json('client_id');
    $this->actingAs(User::factory()->create())->get(authorizeUrl($clientId));

    $location = $this->delete(route('passport.authorizations.deny'), ['auth_token' => session('authToken')])->headers->get('Location');

    expect($location)->toStartWith(CLAUDE_CALLBACK)
        ->toContain('error=access_denied')
        ->not->toContain('code=');
});

test('the approval page leaves for Claude with a full page visit', function () {
    $clientId = registerClaude($this)->json('client_id');
    $this->actingAs(User::factory()->create())->get(authorizeUrl($clientId));

    $response = $this->withHeader('X-Inertia', 'true')
        ->post(route('passport.authorizations.approve'), ['auth_token' => session('authToken')])
        ->assertConflict();

    expect($response->headers->get('X-Inertia-Location'))->toStartWith(CLAUDE_CALLBACK.'?code=');
});

test('once approved, the token reaches only that user\'s calendar items', function () {
    $user = User::factory()->create();
    CalendarItem::factory()->for($user)->between('2026-10-21 09:00', '2026-10-21 10:00')->create(['title' => 'Mine']);
    CalendarItem::factory()->for(User::factory())->between('2026-10-21 09:00', '2026-10-21 10:00')->create(['title' => 'Someone else\'s']);

    callDayTool($this, tokensFor($this, $user)['access_token'])
        ->assertOk()
        ->assertJsonCount(1, 'result.structuredContent.calendarItems')
        ->assertJsonPath('result.structuredContent.calendarItems.0.title', 'Mine');
});

test('a change made with the token is logged as made by its user', function () {
    $user = User::factory()->create();
    $calendarItem = CalendarItem::factory()->for($user)->create(['title' => 'Check-up']);

    callTool($this, 'change-calendar-item', ['id' => $calendarItem->id, 'title' => 'Dentist'], tokensFor($this, $user)['access_token'])
        ->assertOk()
        ->assertJsonPath('result.structuredContent.calendarItem.title', 'Dentist');

    $activity = Activity::query()->whereMorphedTo('subject', $calendarItem)->latest('id')->firstOrFail();
    expect($activity->event)->toBe('updated')
        ->and($activity->causer->is($user))->toBeTrue();
});

test('a token lasts 90 days, and can be renewed', function () {
    $tokens = tokensFor($this, User::factory()->create());

    expect($tokens['expires_in'])->toEqualWithDelta(90 * 24 * 60 * 60, 60);

    $renewed = $this->post('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $tokens['client_id'],
        'refresh_token' => $tokens['refresh_token'],
    ])->assertOk()->json('access_token');

    callDayTool($this, $renewed)->assertOk();
});
