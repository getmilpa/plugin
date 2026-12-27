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
 * Structured outcome of invoking an extension across the isolated subprocess boundary.
 */
final readonly class IsolationResult
{
    /**
     * @param bool                 $ok             whether the isolated extension returned a valid declared payload
     * @param array<string, mixed> $payload        JSON-decoded payload when `$ok` is true
     * @param string|null          $error          machine-readable failure code when `$ok` is false
     * @param string|null          $detail         diagnostic message when `$ok` is false
     * @param string               $isolationLayer active boundary layer (`bwrap+php`, `php-hardened`, or `none`)
     * @param float                $durationMs     measured wall-clock latency in milliseconds
     */
    public function __construct(
        public bool $ok,
        public array $payload,
        public ?string $error,
        public ?string $detail,
        public string $isolationLayer,
        public float $durationMs,
    ) {
    }
}
