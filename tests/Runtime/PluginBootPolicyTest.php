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

namespace Milpa\Plugin\Tests\Runtime;

use Milpa\Plugin\Runtime\PluginBootPolicy;
use Milpa\Plugin\Runtime\PluginGraph;
use Milpa\Resolver\Manifest\HostProfile;
use Milpa\Resolver\Report\ResolutionReport;
use Milpa\Resolver\Report\ResolutionStatus;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/** Drive graph projection and the different boot decisions without a container or a scan. */
final class PluginBootPolicyTest extends TestCase
{
    private const PROVIDER = [
        'name' => 'Store',
        'version' => '1.0.0',
        'class' => 'App\\Store',
        'provides' => [['id' => 'storage', 'interface' => 'App\\Storage', 'contractVersion' => '1.1.0']],
    ];
    private const CONSUMER = [
        'name' => 'Search',
        'version' => '2.0.0',
        'class' => 'App\\Search',
        'requires' => [['id' => 'storage', 'interface' => 'App\\Storage', 'constraint' => '^1.0']],
    ];

    public function testGraphOrdersTheOriginalRecordsUsingTheResolvedCapabilities(): void
    {
        $graph = new PluginGraph(null);
        $scanned = [self::CONSUMER, self::PROVIDER];
        $report = $graph->resolve($scanned, new HostProfile('host', '1.0.0'));
        self::assertSame(ResolutionStatus::Valid, $report->status);
        self::assertSame([self::PROVIDER, self::CONSUMER], $graph->orderFromReport($report, $scanned));
    }

    public function testOrderCannotNameAnUnknownPlugin(): void
    {
        $report = new ResolutionReport(ResolutionStatus::Valid, loadOrder: [['name' => 'Other', 'version' => '1.0.0']]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("loadOrder names 'Other'");
        (new PluginGraph(null))->orderFromReport($report, [self::PROVIDER]);
    }

    public function testAReportCannotSilentlyOmitAScannedRecord(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('sequences 0 of the 1 scanned plugins');
        (new PluginGraph(null))->orderFromReport(new ResolutionReport(ResolutionStatus::Valid), [self::PROVIDER]);
    }

    public function testOnlyACacheHitSkipsValidationWithoutAProfile(): void
    {
        $policy = new PluginBootPolicy(new PluginGraph(null), null, new NullLogger());
        self::assertTrue($policy->cachedGraphIsBootable([self::CONSUMER]));
        self::assertSame([self::PROVIDER, self::CONSUMER], $policy->orderForBoot([self::CONSUMER, self::PROVIDER]));
        self::assertNull($policy->blockingReasonWithout([self::CONSUMER], 'Inactive'));
        self::assertNull($policy->blockingReasonWith([self::CONSUMER], 'App\\Store', self::PROVIDER));
        self::assertStringContainsString(
            'MILPA_CAPABILITY_MISSING',
            $policy->blockingReasonWithout([self::PROVIDER, self::CONSUMER], 'Store'),
        );
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('MILPA_CAPABILITY_MISSING');
        $policy->orderForBoot([self::CONSUMER]);
    }

    public function testAProfileCanRejectAStaleCacheAndAcceptTheRebuiltGraph(): void
    {
        $host = new HostProfile('host', '1.0.0', requiredCapabilities: ['storage']);
        $policy = new PluginBootPolicy(new PluginGraph(null), $host, new NullLogger());
        self::assertFalse($policy->cachedGraphIsBootable([]));
        self::assertTrue($policy->cachedGraphIsBootable([self::PROVIDER]));
        self::assertStringContainsString('MILPA_CAPABILITY_MISSING', $policy->blockingReasonWith([], 'App\\Search', self::CONSUMER));
    }

    public function testMalformedMetadataTriggersRescanAllowsRecoveryAndRefusesRegistration(): void
    {
        $broken = ['name' => 'Broken', 'version' => 'invalid'];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(3))->method('warning');
        $logger->expects(self::once())->method('error');
        $policy = new PluginBootPolicy(new PluginGraph(null), new HostProfile('host', '1.0.0'), $logger);

        self::assertFalse($policy->cachedGraphIsBootable([$broken]));
        self::assertNull($policy->blockingReasonWithout([$broken, self::PROVIDER], 'Store'));
        self::assertStringContainsString('App\\Broken', $policy->blockingReasonWith([], 'App\\Broken', $broken));
        try {
            $policy->orderForBoot([$broken]);
            self::fail('A fresh boot must reject malformed metadata.');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('Architecture resolution failed', $failure->getMessage());
            self::assertNotNull($failure->getPrevious());
        }
    }

    public function testInspectionAndBootAgreeOnReportsButKeepTheirOwnEmptyGraphBehaviour(): void
    {
        $inspector = new \Milpa\Plugin\Runtime\MetadataGraphResolver();
        $boot = new PluginGraph(null);
        foreach ([[self::CONSUMER], [self::PROVIDER, self::CONSUMER]] as $records) {
            self::assertSame($boot->resolve($records)->toArray(), $inspector->diagnose($records)->toArray());
        }
        self::assertSame([], $inspector->diagnose([])->metadata);
        self::assertSame('host@0.0.0', $boot->resolve([])->metadata['hostProfile']);
    }

    public function testPreloadedDistributionCapabilitiesCanCloseAnInspectedGraph(): void
    {
        $provision = new \Milpa\ValueObjects\Capability\CapabilityProvision('storage', 'App\\Storage', '1.1.0');
        $graph = new PluginGraph();

        self::assertSame(ResolutionStatus::Blocked, $graph->resolve([self::CONSUMER])->status);
        self::assertSame(ResolutionStatus::Valid, $graph->resolve([self::CONSUMER], provisions: [$provision])->status);
    }

    public function testSparseScanKeysAreReindexedToADenseListInBootOrder(): void
    {
        $graph = new PluginGraph();
        $records = [3 => self::CONSUMER, 7 => self::PROVIDER];
        $ordered = $graph->orderFromReport($graph->resolve($records), $records);
        self::assertSame([0, 1], array_keys($ordered));
        self::assertSame([self::PROVIDER, self::CONSUMER], $ordered);
    }
}
