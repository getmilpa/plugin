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

namespace Milpa\Plugin\Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keep every PHP source file within the agreed physical line budget.
 *
 * @enforces source-file-size
 */
final class SourceFileSizeRatchetTest extends TestCase
{
    private const MAX_LINES = 900;

    public function testEveryPhpSourceFileFitsTheLineBudget(): void
    {
        $root = dirname(__DIR__, 2);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS),
        );
        $checked = 0;
        $violations = [];

        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();
            $lines = file($path, FILE_IGNORE_NEW_LINES);
            self::assertIsArray($lines, 'Cannot read ' . $path);
            ++$checked;
            if (count($lines) > self::MAX_LINES) {
                $violations[substr($path, strlen($root) + 1)] = count($lines);
            }
        }

        self::assertGreaterThan(0, $checked, 'Expected PHP files under src/.');
        ksort($violations);
        self::assertSame([], $violations, 'Extract a collaborator when a source file exceeds ' . self::MAX_LINES . ' lines.');
    }
}
