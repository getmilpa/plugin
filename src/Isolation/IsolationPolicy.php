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
 * Immutable isolation policy governing an out-of-process extension boundary (GOV-12).
 *
 * Locks the child PHP process to `$extensionRoot` via `open_basedir`, disables shell/process/socket
 * functions, disables remote stream wrappers, strips host environment secrets, enforces wall-clock
 * timeout and IPC byte caps, and wraps execution in Linux `bwrap --unshare-net` read-only mounts
 * whenever available (or fails closed if `$requireOsSandbox` is true).
 */
final readonly class IsolationPolicy
{
    /** @var list<string> */
    public const array DISABLED_FUNCTIONS = [
        'exec',
        'shell_exec',
        'system',
        'passthru',
        'proc_open',
        'popen',
        'pcntl_exec',
        'pcntl_fork',
        'pcntl_signal',
        'curl_exec',
        'curl_multi_exec',
        'fsockopen',
        'pfsockopen',
        'stream_socket_client',
        'stream_socket_server',
        'stream_socket_pair',
        'socket_create',
        'socket_connect',
        'socket_bind',
        'mail',
        'putenv',
        'dl',
        'ini_set',
        'ini_alter',
        'chdir',
        'chroot',
        'link',
        'symlink',
        'chmod',
        'chown',
        'chgrp',
        'posix_kill',
        'posix_setsid',
    ];

    public string $extensionRoot;
    public string $entrypoint;

    /** @var list<string> */
    public array $allowedCapabilities;

    /**
     * @param string       $extensionRoot       directory containing the extension code
     * @param string       $entrypoint          PHP entrypoint file strictly inside `$extensionRoot`
     * @param list<string> $allowedCapabilities declared capabilities this extension is permitted to handle
     * @param int          $timeoutMs           maximum wall-clock milliseconds per invocation (`>= 50`)
     * @param int          $maxOutputBytes      maximum IPC response line length in bytes (`>= 1024`)
     * @param bool         $preferOsSandbox     when true, wraps the PHP child inside Linux `bwrap` if functional
     * @param bool         $requireOsSandbox    when true, refuses to run without a verified OS sandbox
     *
     * @throws \InvalidArgumentException when paths escape `$extensionRoot`, capabilities are empty/invalid, or bounds are unsafe
     */
    public function __construct(
        string $extensionRoot,
        string $entrypoint,
        array $allowedCapabilities,
        public int $timeoutMs = 2000,
        public int $maxOutputBytes = 262144,
        public bool $preferOsSandbox = true,
        public bool $requireOsSandbox = false,
    ) {
        $resolvedRoot = realpath($extensionRoot);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new \InvalidArgumentException('Extension root directory does not exist: ' . $extensionRoot);
        }

        $resolvedEntry = realpath($entrypoint);
        if ($resolvedEntry === false || !is_file($resolvedEntry)) {
            throw new \InvalidArgumentException('Extension entrypoint file does not exist: ' . $entrypoint);
        }

        $rootPrefix = rtrim($resolvedRoot, \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolvedEntry, $rootPrefix)) {
            throw new \InvalidArgumentException('Extension entrypoint must reside strictly inside extensionRoot.');
        }

        if ($allowedCapabilities === []) {
            throw new \InvalidArgumentException('IsolationPolicy requires at least one declared capability.');
        }

        $cleanCaps = [];
        foreach ($allowedCapabilities as $capability) {
            if (preg_match('/[\x00-\x1f\x7f]/', $capability) === 1 || trim($capability) === '') {
                throw new \InvalidArgumentException('Capability name must be a non-empty printable string.');
            }
            $cleanCaps[] = trim($capability);
        }
        $cleanCaps = array_values(array_unique($cleanCaps));
        sort($cleanCaps, \SORT_STRING);

        if ($timeoutMs < 50) {
            throw new \InvalidArgumentException('IsolationPolicy timeoutMs must be at least 50.');
        }

        if ($maxOutputBytes < 1024) {
            throw new \InvalidArgumentException('IsolationPolicy maxOutputBytes must be at least 1024.');
        }

        $this->extensionRoot = $resolvedRoot;
        $this->entrypoint = $resolvedEntry;
        $this->allowedCapabilities = $cleanCaps;
    }

    /**
     * True when `$capability` is explicitly declared in this policy.
     */
    public function allowsCapability(string $capability): bool
    {
        return \in_array($capability, $this->allowedCapabilities, true);
    }
}
