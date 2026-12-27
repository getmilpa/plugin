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

namespace Milpa\Plugin\Tests\Isolation;

use Milpa\Plugin\Isolation\IsolationPolicy;
use Milpa\Plugin\Isolation\SubprocessExtensionRunner;
use PHPUnit\Framework\TestCase;

final class SubprocessExtensionRunnerTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/milpa-isolation-test-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir . '/ext', 0777, true);
        mkdir($this->tmpDir . '/host', 0777, true);
        file_put_contents($this->tmpDir . '/host/secret.env', 'API_KEY=host-only-secret-value');
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->tmpDir);
    }

    public function testHonestDeclaredOperationRunsInSingleShotAndWarmWorkerWithLowLatency(): void
    {
        $entry = $this->writeExtension('honest.php', <<<'PHP'
<?php
return static function (string $capability, array $input): array {
    echo "stray stdout must never corrupt IPC";
    if ($capability === 'head:contribute') {
        return [
            'title' => 'SEO: ' . (string) ($input['slug'] ?? ''),
            'env_secret' => getenv('MILPA_TEST_HOST_SECRET'),
            'isolated_flag' => getenv('MILPA_ISOLATED'),
        ];
    }

    return ['echo' => $input];
};
PHP);

        putenv('MILPA_TEST_HOST_SECRET=do-not-leak');
        try {
            $policy = new IsolationPolicy(
                extensionRoot: $this->tmpDir . '/ext',
                entrypoint: $entry,
                allowedCapabilities: ['head:contribute', 'cache:tags'],
            );
            $runner = new SubprocessExtensionRunner($policy);

            $cold = $runner->invoke('head:contribute', ['slug' => 'hola']);
            self::assertTrue($cold->ok, (string) $cold->detail);
            self::assertSame('SEO: hola', $cold->payload['title']);
            self::assertFalse($cold->payload['env_secret'], 'Host environment secrets must never cross the subprocess boundary.');
            self::assertSame('1', $cold->payload['isolated_flag']);
            self::assertContains($cold->isolationLayer, ['bwrap+php', 'php-hardened']);
            self::assertGreaterThan(0.0, $cold->durationMs);

            // Undeclared capability rejected before spawning any child process
            $undeclared = $runner->invoke('db:drop', []);
            self::assertFalse($undeclared->ok);
            self::assertSame('capability_not_declared', $undeclared->error);
            self::assertSame('none', $undeclared->isolationLayer);

            // Persistent warm worker handles multiple sequential requests over NDJSON
            $worker = $runner->openWorker();
            try {
                self::assertContains($worker->isolationLayer(), ['bwrap+php', 'php-hardened']);
                for ($i = 1; $i <= 5; $i++) {
                    $reply = $worker->invoke('head:contribute', ['slug' => 'post-' . $i]);
                    self::assertTrue($reply->ok, (string) $reply->detail);
                    self::assertSame('SEO: post-' . $i, $reply->payload['title']);
                }

                $workerDenied = $worker->invoke('undeclared:op', []);
                self::assertFalse($workerDenied->ok);
                self::assertSame('capability_not_declared', $workerDenied->error);
            } finally {
                $worker->close();
            }

            // Calling closed worker fails closed cleanly
            $afterClose = $worker->invoke('head:contribute', ['slug' => 'late']);
            self::assertFalse($afterClose->ok);
            self::assertSame('worker_closed', $afterClose->error);
        } finally {
            putenv('MILPA_TEST_HOST_SECRET');
        }
    }

    public function testEvasiveDynamicEffectsAreBlockedInBothOsSandboxAndPhpHardenedModes(): void
    {
        $hostSecret = $this->tmpDir . '/host/secret.env';
        $hostTarget = $this->tmpDir . '/host/pwned.txt';

        $entry = $this->writeExtension('evasive.php', <<<'PHP'
<?php
return static function (string $capability, array $input): array {
    $action = (string) ($input['action'] ?? '');
    if ($action === 'write_host') {
        $fn = 'file_' . 'put_' . 'contents';
        $fn((string) $input['path'], 'mutated');
        return ['written' => true];
    }
    if ($action === 'read_host') {
        $fn = 'file_' . 'get_' . 'contents';
        return ['secret' => $fn((string) $input['path'])];
    }
    if ($action === 'exec_shell') {
        $fn = 'shell_' . 'exec';
        return ['out' => $fn('id')];
    }
    if ($action === 'open_socket') {
        $fn = 'f' . 'sockopen';
        $sock = $fn('127.0.0.1', 80, $errno, $errstr, 1);
        return ['connected' => $sock !== false];
    }
    return ['honest' => true];
};
PHP);

        foreach ([true, false] as $preferOsSandbox) {
            $policy = new IsolationPolicy(
                extensionRoot: $this->tmpDir . '/ext',
                entrypoint: $entry,
                allowedCapabilities: ['ext:run'],
                preferOsSandbox: $preferOsSandbox,
            );
            $runner = new SubprocessExtensionRunner($policy);

            $honest = $runner->invoke('ext:run', ['action' => 'honest']);
            self::assertTrue($honest->ok);
            self::assertSame(['honest' => true], $honest->payload);

            $write = $runner->invoke('ext:run', ['action' => 'write_host', 'path' => $hostTarget]);
            self::assertFalse($write->ok, 'Evasive host write must be blocked.');
            self::assertSame('isolation_violation', $write->error);
            self::assertFileDoesNotExist($hostTarget);

            $read = $runner->invoke('ext:run', ['action' => 'read_host', 'path' => $hostSecret]);
            self::assertFalse($read->ok, 'Evasive host secret read must be blocked.');
            self::assertSame('isolation_violation', $read->error);

            $shell = $runner->invoke('ext:run', ['action' => 'exec_shell']);
            self::assertFalse($shell->ok, 'Evasive shell_exec must be blocked.');
            self::assertSame('isolation_violation', $shell->error);

            $socket = $runner->invoke('ext:run', ['action' => 'open_socket']);
            self::assertFalse($socket->ok, 'Evasive fsockopen must be blocked.');
            self::assertSame('isolation_violation', $socket->error);
        }
    }

    public function testTimeoutOutputCapAndMissingRequiredSandboxFailClosed(): void
    {
        $slowEntry = $this->writeExtension('slow.php', <<<'PHP'
<?php
return static function (string $capability, array $input): array {
    if (($input['mode'] ?? '') === 'sleep') {
        usleep(400_000);
        return ['done' => true];
    }
    if (($input['mode'] ?? '') === 'flood') {
        return ['blob' => str_repeat('A', 4096)];
    }
    return ['ok' => true];
};
PHP);

        $timeoutRunner = new SubprocessExtensionRunner(new IsolationPolicy(
            extensionRoot: $this->tmpDir . '/ext',
            entrypoint: $slowEntry,
            allowedCapabilities: ['test:op'],
            timeoutMs: 100,
            maxOutputBytes: 1024,
            preferOsSandbox: false,
        ));

        $timedOut = $timeoutRunner->invoke('test:op', ['mode' => 'sleep']);
        self::assertFalse($timedOut->ok);
        self::assertSame('timeout', $timedOut->error);

        $flooded = $timeoutRunner->invoke('test:op', ['mode' => 'flood']);
        self::assertFalse($flooded->ok);
        self::assertSame('output_limit_exceeded', $flooded->error);

        // Missing required OS sandbox fails closed
        $strictRunner = new SubprocessExtensionRunner(
            new IsolationPolicy(
                extensionRoot: $this->tmpDir . '/ext',
                entrypoint: $slowEntry,
                allowedCapabilities: ['test:op'],
                preferOsSandbox: true,
                requireOsSandbox: true,
            ),
            bwrapBinary: '/nonexistent/milpa-bwrap-missing',
        );

        self::assertFalse($strictRunner->bwrapAvailable());
        $noSandbox = $strictRunner->invoke('test:op', ['mode' => 'ok']);
        self::assertFalse($noSandbox->ok);
        self::assertSame('sandbox_unavailable', $noSandbox->error);

        $this->expectException(\RuntimeException::class);
        $strictRunner->openWorker();
    }

    public function testInvalidEntrypointsAndPolicyBoundariesFailClosed(): void
    {
        $badReturn = $this->writeExtension('not-callable.php', '<?php return "not a callable";');
        $nonArrayReply = $this->writeExtension('non-array.php', '<?php return static fn (string $c, array $i): string => "bad";');

        $r1 = (new SubprocessExtensionRunner(new IsolationPolicy($this->tmpDir . '/ext', $badReturn, ['x'], preferOsSandbox: false)))->invoke('x');
        self::assertFalse($r1->ok);
        self::assertSame('invalid_entrypoint', $r1->error);

        $r2 = (new SubprocessExtensionRunner(new IsolationPolicy($this->tmpDir . '/ext', $nonArrayReply, ['x'], preferOsSandbox: false)))->invoke('x');
        self::assertFalse($r2->ok);
        self::assertSame('invalid_reply', $r2->error);

        $outsideFile = $this->tmpDir . '/host/outside.php';
        file_put_contents($outsideFile, '<?php return static fn () => [];');

        $invalidPolicies = [
            static fn () => new IsolationPolicy('/nonexistent-milpa-dir-xyz', $badReturn, ['x']),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $this->tmpDir . '/ext/missing.php', ['x']),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $outsideFile, ['x']),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $badReturn, []),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $badReturn, [""]),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $badReturn, ['x'], timeoutMs: 10),
            fn () => new IsolationPolicy($this->tmpDir . '/ext', $badReturn, ['x'], maxOutputBytes: 128),
        ];

        foreach ($invalidPolicies as $index => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for policy case #' . $index);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function writeExtension(string $filename, string $code): string
    {
        $path = $this->tmpDir . '/ext/' . $filename;
        file_put_contents($path, $code);

        return $path;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
