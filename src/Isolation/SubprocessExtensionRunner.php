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
 * Executes an untrusted or third-party extension inside an isolated PHP subprocess (GOV-12) in
 * either single-shot mode ({@see self::invoke()}) or persistent warm worker mode
 * ({@see self::openWorker()}).
 *
 * On Linux with functional `bwrap`, mounts the OS read-only, isolates the network namespace
 * (`--unshare-net`), mounts a fresh `/tmp`, read-only binds the extension directory, and enables
 * `--die-with-parent`, stacked on top of `php -n` with `disable_functions`, `open_basedir`,
 * `allow_url_fopen=0`, and a stripped environment. On macOS or restricted containers where `bwrap`
 * is unavailable, degrades cleanly to `php-hardened` unless `$policy->requireOsSandbox` is true.
 */
final class SubprocessExtensionRunner
{
    /** @var array<string, bool> */
    private static array $bwrapProbeCache = [];

    private readonly string $phpBinary;
    private readonly string $bwrapBinary;
    private readonly string $workerScript;

    public function __construct(
        private readonly IsolationPolicy $policy,
        ?string $phpBinary = null,
        ?string $bwrapBinary = null,
    ) {
        $this->phpBinary = $phpBinary ?? \PHP_BINARY;
        $this->bwrapBinary = $bwrapBinary ?? '/usr/bin/bwrap';
        $script = realpath(\dirname(__DIR__, 2) . '/resources/isolation-worker.php');
        if ($script === false || !is_file($script)) {
            throw new \RuntimeException('Missing shipped resources/isolation-worker.php script.');
        }
        $this->workerScript = $script;
    }

    /**
     * Runs one isolated single-shot invocation in a fresh subprocess and terminates it immediately.
     *
     * @param array<string, mixed> $input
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
                isolationLayer: 'none',
                durationMs: round((hrtime(true) - $start) / 1_000_000.0, 3),
            );
        }

        $plan = $this->resolveCommandPlan('once');
        if ($plan === null) {
            return new IsolationResult(
                ok: false,
                payload: [],
                error: 'sandbox_unavailable',
                detail: 'OS sandbox (bwrap) is required by policy but unavailable on this host.',
                isolationLayer: 'none',
                durationMs: round((hrtime(true) - $start) / 1_000_000.0, 3),
            );
        }

        $worker = new IsolatedExtensionWorker($this->policy, $plan['command'], $plan['layer']);
        try {
            return $worker->invoke($capability, $input);
        } finally {
            $worker->close();
        }
    }

    /**
     * Opens a persistent warm isolated worker subprocess for repeated sub-millisecond invocations.
     *
     * @throws \RuntimeException when `$policy->requireOsSandbox` is true and `bwrap` is unavailable
     */
    public function openWorker(): IsolatedExtensionWorker
    {
        $plan = $this->resolveCommandPlan('loop');
        if ($plan === null) {
            throw new \RuntimeException('OS sandbox (bwrap) is required by policy but unavailable on this host.');
        }

        return new IsolatedExtensionWorker($this->policy, $plan['command'], $plan['layer']);
    }

    /**
     * Probes whether the configured `bwrap` binary can launch a read-only, network-isolated child.
     */
    public function bwrapAvailable(): bool
    {
        if (\array_key_exists($this->bwrapBinary, self::$bwrapProbeCache)) {
            return self::$bwrapProbeCache[$this->bwrapBinary];
        }

        if (\PHP_OS_FAMILY !== 'Linux' || !is_executable($this->bwrapBinary)) {
            return self::$bwrapProbeCache[$this->bwrapBinary] = false;
        }

        $cmd = [$this->bwrapBinary, '--ro-bind', '/', '/', '--unshare-net', '--', $this->phpBinary, '-n', '-r', 'exit(0);'];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!\is_resource($proc)) {
            return self::$bwrapProbeCache[$this->bwrapBinary] = false;
        }

        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return self::$bwrapProbeCache[$this->bwrapBinary] = ($exitCode === 0);
    }

    /**
     * Builds the hardened command vector and layer identifier, or `null` when required OS sandbox is absent.
     *
     * @return array{command: list<string>, layer: string}|null
     */
    private function resolveCommandPlan(string $mode): ?array
    {
        $useBwrap = ($this->policy->preferOsSandbox || $this->policy->requireOsSandbox) && $this->bwrapAvailable();
        if ($this->policy->requireOsSandbox && !$useBwrap) {
            return null;
        }

        $openBasedir = $this->policy->extensionRoot . \PATH_SEPARATOR . $this->workerScript;
        $disabled = implode(',', IsolationPolicy::DISABLED_FUNCTIONS);

        $phpCmd = [
            $this->phpBinary,
            '-n',
            '-d',
            'display_errors=0',
            '-d',
            'allow_url_fopen=0',
            '-d',
            'allow_url_include=0',
            '-d',
            'open_basedir=' . $openBasedir,
            '-d',
            'disable_functions=' . $disabled,
            $this->workerScript,
            $this->policy->entrypoint,
            $mode,
        ];

        if (!$useBwrap) {
            return ['command' => $phpCmd, 'layer' => 'php-hardened'];
        }

        $bwrapCmd = [
            $this->bwrapBinary,
            '--ro-bind',
            '/',
            '/',
            '--dev',
            '/dev',
            '--tmpfs',
            '/tmp',
            '--ro-bind',
            $this->policy->extensionRoot,
            $this->policy->extensionRoot,
            '--ro-bind',
            $this->workerScript,
            $this->workerScript,
            '--unshare-net',
            '--die-with-parent',
            '--',
            ...$phpCmd,
        ];

        return ['command' => $bwrapCmd, 'layer' => 'bwrap+php'];
    }
}
