<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use ParticleAcademy\HttpGuard\Settings;
use ParticleAcademy\HttpGuard\Tests\Support\TestApp;

/*
 * `limits.bodyTooLargeMessage`: the app's own message for the guard's 413
 * (fancy-conformance SPEC 3.1). The shared rows cover the text, the precedence
 * and the refusals; these cover what only Laravel can get wrong.
 *
 * Written BEFORE the implementation; every test here failed first, except the
 * one that says there is no default.
 */

const SPLIT = 'Split the upload into smaller files and try again.';

it('has no default', function (): void {
    expect(Settings::DEFAULTS)->not->toHaveKey('bodyTooLargeMessage');
    expect(Settings::resolve())->not->toHaveKey('bodyTooLargeMessage');
    $config = require dirname(__DIR__, 2).'/config/fancy-http-guard.php';
    expect($config['limits'])->not->toHaveKey('bodyTooLargeMessage');
});

it('answers a multipart upload refused on its Content-Length', function (): void {
    $app = TestApp::make(['fancy-http-guard.limits' => ['maxBodyBytes' => 100]], function (): void {
        Route::post('/imports', fn () => 'ok')->guard(['bodyTooLargeMessage' => SPLIT]);
    });
    $request = TestApp::request('/imports', 'POST', ['content-type' => 'multipart/form-data; boundary=x', 'content-length' => '5000'], '', $stream);
    $response = TestApp::handle($app, $request);
    $body = json_decode((string) $response->getContent(), true);
    unset($body['requestId']);

    expect($response->getStatusCode())->toBe(413);
    expect($body)->toBe([
        'error' => 'body_too_large',
        'message' => SPLIT,
        'limit' => ['name' => 'maxBodyBytes', 'max' => 100, 'actual' => 5000],
        'customMessage' => true,
    ]);
});

it('refuses a callback, a Stringable and text that is not UTF-8', function (Closure $value): void {
    Settings::resolve(['bodyTooLargeMessage' => $value()]);
})->with([
    'a callback' => fn () => fn () => throw new LogicException('the callback was called'),
    'a function name in an array' => fn () => ['strtoupper'],
    'a Stringable' => fn () => str(SPLIT),
    'not UTF-8' => fn () => "Too big \xC3\x28",
])->throws(InvalidArgumentException::class, 'bodyTooLargeMessage must');

it('sends a function name as text, never calling it', function (): void {
    expect(Settings::resolve(['bodyTooLargeMessage' => 'phpinfo'])['bodyTooLargeMessage'])->toBe('phpinfo');
});

it('comes through fancyError() on the other side, cut at the client own limit', function (): void {
    TestApp::boot(TestApp::make());
    Http::fake(['*' => Http::response([
        'error' => 'body_too_large',
        'message' => SPLIT,
        'limit' => ['name' => 'maxBodyBytes', 'max' => 10485760, 'actual' => 13002342],
        'customMessage' => true,
        'requestId' => 'r-1',
    ], 413)]);
    $response = Http::post('https://up.example.test/imports');

    expect($response->fancyError()->sentence)->toBe(SPLIT);
    expect($response->fancyError(['maxMessageLength' => 10])->sentence)->toBe("Split the\u{2026}");
});
