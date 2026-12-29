<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use MoonShine\Crud\JsonResponse;
use MoonShine\Laravel\Http\Controllers\MethodController;
use MoonShine\Support\Attributes\AsyncMethod;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestItemResource;

uses()->group('method-controller');

mutates(MethodController::class);

class MethodStatusResource extends TestItemResource
{
    #[AsyncMethod]
    public function forbidden(): never
    {
        abort(403);
    }

    #[AsyncMethod]
    public function notFoundWithMessage(): never
    {
        abort(404, 'Order is gone');
    }

    #[AsyncMethod]
    public function tooManyRequests(): never
    {
        abort(429, 'Slow down', ['Retry-After' => '30']);
    }

    #[AsyncMethod]
    public function tooManyRequestsWithContentType(): never
    {
        abort(429, 'Slow down', ['Retry-After' => '30', 'Content-Type' => 'text/plain']);
    }

    #[AsyncMethod]
    public function conflictResponse(): never
    {
        abort(response()->json(['message' => 'Already paid'], 409, ['X-Order' => '42']));
    }

    #[AsyncMethod]
    public function deniedByGate(): void
    {
        Gate::authorize('method-status-denied');
    }

    #[AsyncMethod]
    public function deniedWithStatus(): void
    {
        Gate::authorize('method-status-hidden');
    }

    #[AsyncMethod]
    public function missingModel(): void
    {
        Item::query()->findOrFail(PHP_INT_MAX);
    }

    #[AsyncMethod]
    public function invalid(): never
    {
        throw ValidationException::withMessages(['name' => 'Name is invalid']);
    }

    #[AsyncMethod]
    public function failing(): never
    {
        throw new RuntimeException('Something broke');
    }

    #[AsyncMethod]
    public function succeeding(JsonResponse $response): JsonResponse
    {
        return $response->setData(['ok' => true]);
    }
}

beforeEach(function (): void {
    Gate::define('method-status-denied', static fn (): bool => false);
    Gate::define('method-status-hidden', static fn (): AuthResponse => AuthResponse::denyAsNotFound());

    $this->resource = app(MethodStatusResource::class);
    $this->moonshineCore->resources([$this->resource]);
});

function callAsyncMethod(string $method): Illuminate\Testing\TestResponse
{
    return asAdmin()->getJson(moonshine()->getRouter()->to('method', [
        'method' => $method,
        'resourceUri' => app(MethodStatusResource::class)->getUriKey(),
        'pageUri' => 'index-page',
    ]));
}

it('keeps the status of an http exception', function (string $method, int $status, string $message): void {
    callAsyncMethod($method)
        ->assertStatus($status)
        ->assertJson([
            'message' => $message,
            'messageType' => 'error',
        ]);
})->with([
    'abort(403) without a message' => ['forbidden', 403, 'Forbidden'],
    'abort(404) with a message' => ['notFoundWithMessage', 404, 'Order is gone'],
]);

it('keeps the headers of an http exception', function (): void {
    callAsyncMethod('tooManyRequests')
        ->assertStatus(429)
        ->assertHeader('Retry-After', '30')
        ->assertJson(['message' => 'Slow down', 'messageType' => 'error']);
});

it('keeps its own json representation when the exception carries a content type', function (): void {
    callAsyncMethod('tooManyRequestsWithContentType')
        ->assertStatus(429)
        ->assertHeader('Retry-After', '30')
        ->assertHeader('Content-Type', 'application/json')
        ->assertJson(['message' => 'Slow down', 'messageType' => 'error']);
});

it('returns an explicit laravel response as is', function (): void {
    callAsyncMethod('conflictResponse')
        ->assertStatus(409)
        ->assertHeader('X-Order', '42')
        ->assertExactJson(['message' => 'Already paid']);
});

it('returns 403 for a failed authorization', function (): void {
    callAsyncMethod('deniedByGate')
        ->assertForbidden()
        ->assertJson([
            'message' => (new AuthorizationException())->getMessage(),
            'messageType' => 'error',
        ]);
});

it('keeps the status chosen by an authorization response', function (): void {
    callAsyncMethod('deniedWithStatus')
        ->assertNotFound()
        ->assertJson(['messageType' => 'error']);
});

it('returns 404 for a missing model', function (): void {
    callAsyncMethod('missingModel')
        ->assertNotFound()
        ->assertJson(['messageType' => 'error']);
});

it('still returns 422 for a validation exception', function (): void {
    callAsyncMethod('invalid')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'Name is invalid']);
});

it('still returns 500 for other exceptions', function (): void {
    callAsyncMethod('failing')
        ->assertServerError()
        ->assertJson([
            'message' => 'Something broke',
            'messageType' => 'error',
        ]);
});

it('still returns the method response on success', function (): void {
    callAsyncMethod('succeeding')
        ->assertOk()
        ->assertJson(['ok' => true]);
});
