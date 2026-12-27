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

namespace Milpa\Plugin\Isolation;

/**
 * Persistent warm isolated subprocess handle for low-latency repeated extension invocations over
 * bounded NDJSON IPC.
 */
final class IsolatedExtensionWorker
{
    /** @var resource|null */
    private $process;

    /** @var resource|null */
    private $stdin;

    /** @var resource|null */
    private $stdout;

    /** @var resource|null */
    private $stderr;

    private bool $closed = false;

    /**
     * @param list<string> $command command vector spawned via `proc_open`
     *
     * @internal constructed by {@see SubprocessExtensionRunner::openWorker()}
     */
    public function __construct(
        private readonly IsolationPolicy $policy,
        private readonly array $command,
        private readonly string $isolationLayer,
    ) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($this->command, $descriptors, $pipes, $this->policy->extensionRoot, ['MILPA_ISOLATED' => '1']);
        if (!\is_resource($process)) {
            throw new \RuntimeException('Failed to spawn isolated extension worker subprocess.');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $this->process = $process;
        $this->stdin = $pipes[0];
        $this->stdout = $pipes[1];
        $this->stderr = $pipes[2];
    }

    /**
     * Terminates the child worker cleanly if it was not explicitly closed.
     */
    public function __destruct()
    {
        $this->close();
    }

    /**
     * Invokes a declared capability on this warm worker with strict timeout and byte caps.
     *
     * @param array<string, mixed> $input JSON-serializable input payload
     */
    public function invoke(string $capability, array $input = []): IsolationResult
    {
        $start = hrtime(true);
        if (!$this->policy->allowsCapability($capability)) {
            return new IsolationResult(
                ok: false,
                payload: [],
                error: 'capability_not_declared',
                detail: \sprintf('Capability "%s" is not declared by this extension policy.', $capability),
                isolationLayer: $this->isolationLayer,
                durationMs: self::elapsedMs($start),
            );
        }

        if ($this->closed || !\is_resource($this->stdin) || !\is_resource($this->stdout)) {
            return new IsolationResult(
                ok: false,
                payload: [],
                error: 'worker_closed',
                detail: 'Isolated worker subprocess is already closed.',
                isolationLayer: $this->isolationLayer,
                durationMs: self::elapsedMs($start),
            );
        }

        $frame = json_encode(
            ['capability' => $capability, 'input' => $input],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        ) . "\n";

        $written = @fwrite($this->stdin, $frame);
        @fflush($this->stdin);
        if ($written !== \strlen($frame)) {
            $this->terminateAndClose();

            return new IsolationResult(
                ok: false,
                payload: [],
                error: 'ipc_write_failed',
                detail: 'Failed to deliver IPC frame to isolated worker.',
                isolationLayer: $this->isolationLayer,
                durationMs: self::elapsedMs($start),
            );
        }

        return $this->readReply($start);
    }

    /**
     * Returns the active isolation layer label (`bwrap+php` or `php-hardened`).
     */
    public function isolationLayer(): string
    {
        return $this->isolationLayer;
    }

    /**
     * Gracefully closes pipes and terminates the child subprocess.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;

        if (\is_resource($this->stdin)) {
            fclose($this->stdin);
        }
        if (\is_resource($this->stdout)) {
            fclose($this->stdout);
        }
        if (\is_resource($this->stderr)) {
            fclose($this->stderr);
        }
        $this->stdin = null;
        $this->stdout = null;
        $this->stderr = null;

        if (\is_resource($this->process)) {
            $status = proc_get_status($this->process);
            if ($status['running']) {
                @proc_terminate($this->process);
            }
            proc_close($this->process);
        }
        $this->process = null;
    }

    /**
     * Reads one bounded NDJSON reply line within `$this->policy->timeoutMs` and `$this->policy->maxOutputBytes`.
     */
    private function readReply(int $startNs): IsolationResult
    {
        $deadline = microtime(true) + ($this->policy->timeoutMs / 1000.0);
        $buffer = '';

        while (true) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0.0) {
                $this->terminateAndClose();

                return new IsolationResult(
                    ok: false,
                    payload: [],
                    error: 'timeout',
                    detail: \sprintf('Isolated extension exceeded %d ms timeout.', $this->policy->timeoutMs),
                    isolationLayer: $this->isolationLayer,
                    durationMs: self::elapsedMs($startNs),
                );
            }

            if (!\is_resource($this->stdout)) {
                break;
            }

            $read = [$this->stdout];
            $write = null;
            $except = null;
            $sec = (int) floor($remaining);
            $usec = (int) (($remaining - $sec) * 1_000_000);
            $ready = @stream_select($read, $write, $except, $sec, $usec);

            if ($ready === false) {
                break;
            }
            if ($ready === 0) {
                continue;
            }

            $chunk = fread($this->stdout, 8192);
            if ($chunk === false || $chunk === '') {
                if (feof($this->stdout)) {
                    break;
                }
                continue;
            }

            $buffer .= $chunk;
            if (\strlen($buffer) > $this->policy->maxOutputBytes) {
                $this->terminateAndClose();

                return new IsolationResult(
                    ok: false,
                    payload: [],
                    error: 'output_limit_exceeded',
                    detail: \sprintf('Isolated extension exceeded %d-byte IPC output cap.', $this->policy->maxOutputBytes),
                    isolationLayer: $this->isolationLayer,
                    durationMs: self::elapsedMs($startNs),
                );
            }

            $newline = strpos($buffer, "\n");
            if ($newline !== false) {
                $line = trim(substr($buffer, 0, $newline));

                return self::decodeFrame($line, $this->isolationLayer, self::elapsedMs($startNs));
            }
        }

        $stderrText = \is_resource($this->stderr) ? trim((string) stream_get_contents($this->stderr)) : '';
        $this->terminateAndClose();

        return new IsolationResult(
            ok: false,
            payload: [],
            error: 'invalid_ipc_frame',
            detail: $stderrText !== '' ? $stderrText : 'Isolated worker terminated without returning a JSON frame.',
            isolationLayer: $this->isolationLayer,
            durationMs: self::elapsedMs($startNs),
        );
    }

    /**
     * Decodes and validates a single JSON reply line from the worker.
     */
    private static function decodeFrame(string $line, string $layer, float $durationMs): IsolationResult
    {
        $decoded = json_decode($line, true);
        if (!\is_array($decoded) || !\is_bool($decoded['ok'] ?? null)) {
            return new IsolationResult(
                ok: false,
                payload: [],
                error: 'invalid_ipc_frame',
                detail: 'Worker emitted malformed JSON frame.',
                isolationLayer: $layer,
                durationMs: $durationMs,
            );
        }

        if ($decoded['ok'] === true) {
            $payload = $decoded['payload'] ?? null;
            if (!\is_array($payload)) {
                return new IsolationResult(
                    ok: false,
                    payload: [],
                    error: 'invalid_ipc_frame',
                    detail: 'Worker ok frame omitted array payload.',
                    isolationLayer: $layer,
                    durationMs: $durationMs,
                );
            }

            /** @var array<string, mixed> $payload */
            return new IsolationResult(
                ok: true,
                payload: $payload,
                error: null,
                detail: null,
                isolationLayer: $layer,
                durationMs: $durationMs,
            );
        }

        return new IsolationResult(
            ok: false,
            payload: [],
            error: \is_string($decoded['error'] ?? null) ? $decoded['error'] : 'isolation_violation',
            detail: \is_string($decoded['detail'] ?? null) ? $decoded['detail'] : null,
            isolationLayer: $layer,
            durationMs: $durationMs,
        );
    }

    private function terminateAndClose(): void
    {
        if (\is_resource($this->process)) {
            @proc_terminate($this->process, 9);
        }
        $this->close();
    }

    private static function elapsedMs(int $startNs): float
    {
        return round((hrtime(true) - $startNs) / 1_000_000.0, 3);
    }
}
