<?php

declare(strict_types=1);

/*
 * Mutation sweep: weaken one guard at a time and require the suite to notice.
 *
 *     php tests/sabotage.php
 *
 * The suite and the implementation were written in one sitting, which is the
 * easiest way to write tests that assert only what the code already does. Each
 * mutation is a mistake a port would plausibly make; one that SURVIVES is a gap
 * in the suite. Each file is restored in a `finally`. The suite's output goes to
 * a file and the verdict is read from the exit code, never through a pipe.
 */

$root = dirname(__DIR__);
$src = $root.'/src/';

// [name, file, find, replace]; `find` must occur exactly once.
$mutations = [
    ['the upload reader accepts a pathname', 'FancyHttpGuard.php', 'if (! str_contains($bytes, "\0")) {', 'if (false) {'],
    ['trusts a declared length', 'Guard.php', 'if ((int) $length > $cap) {', 'if (false) {'],
    ['no bounded read', 'Guard.php', 'if (strlen($data) > $cap) {', 'if (false) {'],
    ['misses the NaN/Infinity tokens', 'Scanner.php', "if (\$this->at('NaN') || \$this->at('Infinity') || \$this->at('-Infinity')) {", 'if (false) {'],
    ['misses overflow (1e400)', 'Scanner.php', 'if (! is_finite((float) substr($t, $start, $this->i - $start))) {', 'if (false) {'],
    ['depth off by one', 'Scanner.php', "if (count(\$stack) + 1 > \$this->limits['maxDepth']) {", "if (count(\$stack) + 1 >= \$this->limits['maxDepth']) {"],
    ['counts arrays only', 'Scanner.php', "if (\$frame['count'] > \$max) {", "if (\$frame['kind'] === 'a' && \$frame['count'] > \$max) {"],
    ['trusts any inbound id', 'Http/Middleware/GuardRequests.php', "        if (\$trust) {\n", "        if (true) {\n"],
    ['echoes a deliberate 5xx message', 'Renderer.php',
        'return Envelope::make($status, $code, Sentences::serverSentence($status, $retry, $rid), $rid, $rh, $retry);',
        'return Envelope::make($status, $code, $message ?: Sentences::serverSentence($status, $retry, $rid), $rid, $rh, $retry);'],
    ['echoes a crash', 'Renderer.php',
        "        return self::crash(\$rid, \$rh);\n    }\n\n    public static function crash(",
        "        return Envelope::make(500, 'server_error', \$e->getMessage(), \$rid, \$rh);\n    }\n\n    public static function crash("],
    ['lets the app forge the request id', 'Http/Middleware/GuardRequests.php', '$response->headers->set($rh, $rid);', '$response->headers->set($rh, $rid, false);'],
    ['scans only a declared JSON type', 'Guard.php', '$json = $media === null || ', '$json = '],
    ['keeps control characters', 'Sentences.php', 'if ($cp === 0x20 || $cp <= 0x1F || ($cp >= 0x7F && $cp <= 0x9F)) {', 'if ($cp === 0x20) {'],
    ['no part-size floor', 'Settings.php', "'maxPartBytes' => max(65536, 64 * \$cells),", "'maxPartBytes' => 64 * \$cells,"],
    ['shows framework-made messages', 'Renderer.php', '$own = $previous === null || $previous instanceof AuthorizationException;', '$own = true;'],
    ['runs after TrimStrings (appended)', 'FancyHttpGuard.php', '$middleware->prepend(GuardRequests::class);', '$middleware->append(GuardRequests::class);'],
    ['shows 5xx field text from an upstream', 'Client/ErrorNormaliser.php', '$serverSide ? [] : $fields', '$fields'],
    ['answers an Inertia 422 with JSON', 'Http/Middleware/GuardRequests.php', "if (\$refusal->status === 422 && \$request->headers->has('X-Inertia')) {", 'if (false) {'],
    ['half-to-even byte rounding', 'Sentences.php', '$tenths = intdiv($n * 10 + intdiv($unit, 2), $unit);', '$tenths = (int) round($n * 10 / $unit, 0, PHP_ROUND_HALF_EVEN);'],
    ["echoes holy-sheet's text", 'Renderer.php', 'Sentences::workbook($limit), $rid, $rh, null', '$e->getMessage(), $rid, $rh, null'],
    // CC-fancy-0063: the public message length.
    ['ignores the maxMessageLength setting', 'FancyHttpGuard.php', "(int) \$limits['maxMessageLength']", '300'],
    ['no bound on the setting', 'Settings.php', 'if ($n > self::MESSAGE_LENGTH_BOUND) {', 'if (false) {'],
    ['no bound on a per-error override', 'Settings.php', 'return max(1, min($chosen, self::MESSAGE_LENGTH_BOUND));', 'return max(1, $chosen);'],
    ["ignores an item's own maxMessageLength", 'Renderer.php', "\$max = Settings::effectiveMessageLength(\$route, \$item['maxMessageLength'] ?? null);", '$max = $route;'],
    // The app's own 413 message, one mutation per rule.
    ['ignores bodyTooLargeMessage', 'Guard.php', "\$own = \$limits['bodyTooLargeMessage'] ?? null;", '$own = null;'],
    ["does not mark the app's own message", 'Guard.php', "\$extra['customMessage'] = true;", ''],
    ["sends the app's own message uncleaned", 'Guard.php', "Sentences::sanitise(\$own, (int) \$limits['maxMessageLength'])", '$own'],
    ["cuts the app's own message at a fixed 300", 'Guard.php', "Sentences::sanitise(\$own, (int) \$limits['maxMessageLength'])", 'Sentences::sanitise($own)'],
    ["fills a placeholder in the app's own message", 'Guard.php', 'Sentences::sanitise($own,', "Sentences::sanitise(str_replace('{max}', (string) \$cap, \$own),"],
    ['accepts a value that is not a string', 'Settings.php', 'if (! is_string($value)) {', 'if (false) {'],
    ['accepts a blank message', 'Settings.php', "if (Sentences::sanitise(\$value) === '') {", "if (\$value === '') {"],
    ['accepts text that is not UTF-8', 'Settings.php', "if (! mb_check_encoding(\$value, 'UTF-8')) {", 'if (false) {'],
    ['checks a routes entry only when a request arrives', 'HttpGuardServiceProvider.php', 'if (is_array($entry)) {', 'if (false) {'],
    ["drops the app's message when a route sets maxBodyBytes", 'Settings.php', "\$out[\$key] = self::positive((string) \$key, \$value);", "\$out[\$key] = self::positive((string) \$key, \$value); unset(\$out['bodyTooLargeMessage']);"],
    ["lets a route name's entry win over the route's own limits", 'Http/Middleware/GuardRequests.php', '$declared !== null =>', '$declared !== null && $byName === null =>'],
    ["shows the app's own 413 message on a scan refusal", 'Guard.php', "return Envelope::validation(\$result['items'], \$rid, \$rh);", "return isset(\$limits['bodyTooLargeMessage']) ? \$tooLarge(null) : Envelope::validation(\$result['items'], \$rid, \$rh);"],
    ["shows the app's own 413 message on a rate limit", 'FancyHttpGuard.php', '        return Renderer::render($e,', "        if (isset(\$limits['bodyTooLargeMessage'])) {\n            return Envelope::make(413, 'body_too_large', \$limits['bodyTooLargeMessage'], \$rid, \$rh)->toResponse();\n        }\n\n        return Renderer::render(\$e,"],
    // and on the client
    ['the client ignores customMessage', 'Client/ErrorNormaliser.php', '($b->customMessage ?? null) === true', 'false'],
    ['the client reads any truthy customMessage', 'Client/ErrorNormaliser.php', '($b->customMessage ?? null) === true', '(bool) ($b->customMessage ?? null)'],
    ['the client shows a custom message uncleaned', 'Client/ErrorNormaliser.php', '$customSentence = $custom ? $clean($b->message)', '$customSentence = $custom ? $b->message'],
    ['the client shows a custom message for any code', 'Client/ErrorNormaliser.php', "} elseif (\$code === 'validation_failed' && \$items > 0) {", "} elseif ((\$b->customMessage ?? null) === true) {\n            \$sentence = \$clean((string) \$serverMessage);\n        } elseif (\$code === 'validation_failed' && \$items > 0) {"],
    ['the client shows a custom message on a 5xx', 'Client/ErrorNormaliser.php', 'if ($serverSide) {', "if (\$serverSide && \$customSentence === '') {"],
];

$suite = static function () use ($root): int {
    $log = tempnam(sys_get_temp_dir(), 'sabotage');
    $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/vendor/bin/pest').' --stop-on-failure > '.escapeshellarg($log).' 2>&1';
    $cwd = getcwd();
    chdir($root);
    exec($cmd, $out, $code);
    chdir($cwd);
    @unlink($log);

    return $code;
};

if ($suite() !== 0) {
    fwrite(STDERR, "The unmutated suite fails; fix that before reading any mutation result.\n");
    exit(1);
}

$survived = [];
foreach ($mutations as [$name, $file, $find, $replace]) {
    $path = $src.$file;
    $original = (string) file_get_contents($path);
    $normal = str_replace("\r\n", "\n", $original);
    if (substr_count($normal, $find) !== 1) {
        echo "STALE    {$name}: the text occurs ".substr_count($normal, $find)." times in {$file}\n";
        $survived[] = $name;

        continue;
    }
    try {
        file_put_contents($path, str_replace($find, $replace, $normal));
        $code = $suite();
    } finally {
        file_put_contents($path, $original);
    }
    echo ($code !== 0 ? 'caught  ' : 'SURVIVED')." {$name}\n";
    if ($code === 0) {
        $survived[] = $name;
    }
}

echo "\n".(count($mutations) - count($survived)).' of '.count($mutations)." mutations caught\n";
exit($survived === [] ? 0 : 1);
