<?php

/**
 * This file is part of Milpa Plugin — the GitHub-native plugin distribution
 * core of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/plugin
 */

declare(strict_types=1);

// Isolated extension subprocess worker communicating strictly via bounded NDJSON over stdin/stdout.
$entrypoint = $argv[1] ?? '';
$mode = $argv[2] ?? 'once';

$emit = static function (array $frame): void {
    $line = json_encode($frame, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    fwrite(\STDOUT, ($line !== false ? $line : '{"ok":false,"error":"encode_failed"}') . "\n");
    fflush(\STDOUT);
};

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new \ErrorException($message, 0, $severity, $file, $line);
});

try {
    if (!\is_string($entrypoint) || $entrypoint === '' || !is_file($entrypoint)) {
        $emit(['ok' => false, 'error' => 'invalid_entrypoint', 'detail' => 'Extension entrypoint not found.']);
        exit(0);
    }

    ob_start();
    $handler = require $entrypoint;
    ob_end_clean();

    if (!\is_callable($handler)) {
        $emit(['ok' => false, 'error' => 'invalid_entrypoint', 'detail' => 'Extension entrypoint must return a callable.']);
        exit(0);
    }
} catch (\Throwable $error) {
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    $emit(['ok' => false, 'error' => 'isolation_violation', 'detail' => $error->getMessage()]);
    exit(0);
}

while (($rawLine = fgets(\STDIN)) !== false) {
    $trimmed = trim($rawLine);
    if ($trimmed === '') {
        if ($mode === 'once') {
            break;
        }
        continue;
    }

    $request = json_decode($trimmed, true);
    if (!\is_array($request) || !\is_string($request['capability'] ?? null) || !\is_array($request['input'] ?? null)) {
        $emit(['ok' => false, 'error' => 'invalid_request', 'detail' => 'Malformed IPC request frame.']);
        if ($mode === 'once') {
            break;
        }
        continue;
    }

    try {
        ob_start();
        $result = $handler($request['capability'], $request['input']);
        ob_end_clean();

        if (!\is_array($result)) {
            $emit(['ok' => false, 'error' => 'invalid_reply', 'detail' => 'Extension handler must return an array payload.']);
        } else {
            $emit(['ok' => true, 'payload' => $result]);
        }
    } catch (\Throwable $error) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        $emit(['ok' => false, 'error' => 'isolation_violation', 'detail' => $error->getMessage()]);
    }

    if ($mode === 'once') {
        break;
    }
}
