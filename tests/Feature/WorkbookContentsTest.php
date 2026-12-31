<?php

declare(strict_types=1);

use HolySheet\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use ParticleAcademy\HttpGuard\FancyHttpGuard;
use ParticleAcademy\HttpGuard\GuardState;
use ParticleAcademy\HttpGuard\Sentences;
use ParticleAcademy\HttpGuard\Settings;
use ParticleAcademy\HttpGuard\Tests\Support\TestApp;
use ParticleAcademy\HttpGuard\ValidationFailed;

function workbookUploadBytes(): string
{
    return Agent::toBytes(['sheets' => [['name' => 'Upload', 'cells' => ['A1' => 'Made-up data']]]]);
}

function readUploadedWorkbook(string $input, string $entry): array
{
    return $entry === 'direct'
        ? FancyHttpGuard::readWorkbook($input, field: 'attachment')
        : (new GuardState('test-request', Settings::resolve([])))->readWorkbook($input, 'attachment');
}

function expectUnreadableWorkbook(callable $read): void
{
    $caught = null;
    try {
        $read();
    } catch (ValidationFailed $e) {
        $caught = $e;
    }
    expect($caught)->toBeInstanceOf(ValidationFailed::class);
    expect($caught->errors)->toBe([[
        'error' => 'workbook_unreadable',
        'message' => Sentences::UNREADABLE_WORKBOOK,
        'field' => 'attachment',
    ]]);
}

it('accepts actual uploaded workbook bytes through either entrypoint', function (string $entry): void {
    $bytes = workbookUploadBytes();
    expect(str_contains($bytes, "\0"))->toBeTrue();
    $read = readUploadedWorkbook($bytes, $entry);
    expect($read['sheets'][0]['name'])->toBe('Upload')
        ->and($read['sheets'][0]['cells']['A1']['value'])->toBe('Made-up data')
        ->and(Agent::validate($read))->toBe([]);
})->with(['direct', 'request state']);

it('does not treat uploaded text as a workbook pathname', function (string $entry, string $kind): void {
    $dir = sys_get_temp_dir().'/workbook-contents-'.bin2hex(random_bytes(8));
    mkdir($dir);
    mkdir($dir.'/nested');
    $path = $dir.'/sample.xlsx';
    file_put_contents($path, workbookUploadBytes());
    $before = file_get_contents($path);
    $cwd = getcwd();
    try {
        chdir($kind === 'parent relative' ? $dir.'/nested' : $dir);
        $input = match ($kind) {
            'absolute' => $path,
            'relative' => 'sample.xlsx',
            'parent relative' => '../sample.xlsx',
        };
        expectUnreadableWorkbook(fn () => readUploadedWorkbook($input, $entry));
        expect(file_get_contents($path))->toBe($before);
    } finally {
        chdir($cwd);
        unlink($path);
        rmdir($dir.'/nested');
        rmdir($dir);
    }
})->with(['direct', 'request state'])->with(['absolute', 'relative', 'parent relative']);

final class WorkbookUploadFtpProbe
{
    public mixed $context;
    public static int $calls = 0;

    public function url_stat(string $path, int $flags): false
    {
        self::$calls++;

        return false;
    }
}

it('does not probe a stream pathname supplied as upload contents', function (string $entry): void {
    $hadFtp = in_array('ftp', stream_get_wrappers(), true);
    if ($hadFtp) {
        stream_wrapper_unregister('ftp');
    }
    stream_wrapper_register('ftp', WorkbookUploadFtpProbe::class);
    WorkbookUploadFtpProbe::$calls = 0;
    try {
        expectUnreadableWorkbook(fn () => readUploadedWorkbook('ftp://example.com/sample.xlsx', $entry));
        expect(WorkbookUploadFtpProbe::$calls)->toBe(0);
    } finally {
        stream_wrapper_unregister('ftp');
        if ($hadFtp) {
            stream_wrapper_restore('ftp');
        }
    }
})->with(['direct', 'request state']);

it('still refuses malformed binary contents with the same field and sentence', function (string $entry): void {
    expectUnreadableWorkbook(fn () => readUploadedWorkbook("not a workbook\0", $entry));
})->with(['direct', 'request state']);

it('returns the normal validation envelope through the real upload route', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'workbook-contents-');
    file_put_contents($path, workbookUploadBytes());
    try {
        $routes = function (): void {
            Route::post('/api/workbook', function (Request $request) {
                $state = $request->attributes->get('fancy_guard');
                $read = $state->readWorkbook($request->getContent(), 'attachment');

                return response()->json(['name' => $read['sheets'][0]['name']]);
            });
        };
        foreach ([workbookUploadBytes(), $path] as $index => $input) {
            $app = TestApp::make([], $routes);
            $request = TestApp::request('/api/workbook', 'POST', ['content-type' => 'application/octet-stream', 'accept' => 'application/json'], $input);
            $response = TestApp::handle($app, $request);
            $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            if ($index === 0) {
                expect($response->getStatusCode())->toBe(200)->and($body['name'])->toBe('Upload');
            } else {
                expect($response->getStatusCode())->toBe(422)
                    ->and($body['errors'])->toBe([['error' => 'workbook_unreadable', 'message' => Sentences::UNREADABLE_WORKBOOK, 'field' => 'attachment']])
                    ->and($response->headers->get('X-Request-Id'))->toBeString();
            }
        }
    } finally {
        unlink($path);
    }
});
