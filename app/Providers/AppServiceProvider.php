<?php

namespace App\Providers;

use App\Models\Passkey;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Scope;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Set before Passport adds its routes. Only signing in through the browser
        // is offered, not typing a code in from another device.
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePassport();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Passkeys::usePasskeyModel(Passkey::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure how MCP clients such as Claude are approved and signed in.
     */
    protected function configurePassport(): void
    {
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'See your calendar items, categories, sub-categories and flags, and add, change and delete calendar items']);

        // Claude gives up on renewing a token after 30 seconds, and the live site can
        // take longer than that to start up from zero. A renewal it gave up on still
        // uses up the refresh token, which would disconnect it, so renew rarely.
        Passport::tokensExpireIn(now()->addDays(90));
        Passport::refreshTokensExpireIn(now()->addDays(180));

        Passport::authorizationView(
            /** @param array{client: Client, user: User, scopes: array<int, Scope>, request: Request, authToken: string} $parameters */
            fn (array $parameters): Response => Inertia::render('auth/Authorize', [
                'client' => $parameters['client']->only(['id', 'name']),
                'redirectHost' => parse_url($parameters['request']->string('redirect_uri', $parameters['client']->redirect_uris[0])->value(), PHP_URL_HOST),
                'email' => $parameters['user']->email,
                'scopes' => array_map(fn (Scope $scope): string => $scope->description, $parameters['scopes']),
                'authToken' => $parameters['authToken'],
            ])->toResponse($parameters['request']),
        );
    }
}
