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

namespace Milpa\Plugin\Runtime;

use Milpa\Attributes\PluginMetadata;
use Milpa\Resolver\Ingest\AttributeLoader;
use Milpa\Resolver\Manifest\HostProfile;
use Milpa\Resolver\Report\ResolutionReport;
use Milpa\Resolver\Report\ResolutionStatus;
use Psr\Log\LoggerInterface;

/**
 * Decide how a graph verdict affects a fresh boot, a cached boot and proposed activation changes.
 *
 * @internal
 */
final readonly class PluginBootPolicy
{
    public function __construct(
        private PluginGraph $graph,
        private ?HostProfile $hostProfile,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Require a bootable graph and use its own sequence to order the scanned records.
     *
     * @param list<array<string, mixed>> $plugins
     *
     * @return array<int, array<string, mixed>>
     */
    public function orderForBoot(array $plugins): array
    {
        $hostProfile = $this->hostProfile ?? $this->permissiveHostProfile();
        try {
            $report = $this->graph->resolve($plugins, $hostProfile);
        } catch (\Throwable $e) {
            $this->logger->error('[Plugins] Architecture resolution failed: ' . $e->getMessage());
            throw $e instanceof \RuntimeException
                ? $e
                : new \RuntimeException('Architecture resolution failed: ' . $e->getMessage(), 0, $e);
        }

        if ($report->status === ResolutionStatus::Blocked) {
            $message = $report->firstLearnableLine()
                ?? 'the architecture graph is blocked; the resolver reported no learnable error.';
            $this->logger->error('[Plugins] Architecture graph is blocked — ' . $message);
            throw new \RuntimeException($message);
        }

        return $this->graph->orderFromReport($report, $plugins);
    }

    /**
     * Re-validate the cached plugin graph through milpa/resolver against the host profile of the
     * root `milpa.json` — the same load path `coa:inspect architecture` uses. Every cached metadata
     * array is rebuilt into a {@see PluginMetadata} record and ingested via
     * {@see AttributeLoader::fromMetadata()}; each plugin's `requires` becomes a capability
     * requirement the graph must close. Only a `blocked` verdict rejects the cache (logged with the
     * report's first learnable error: code + message + why + fix + learn link, via
     * {@see ResolutionReport::firstLearnableLine()}); `valid`, `bootable_with_warnings` and
     * `legacy_compatible` all boot. A cache too malformed to even resolve is as unbootable as a
     * blocked one, so it is rejected too — the fallback path never crashes, it rescans.
     *
     * @param array<int, array<string, mixed>> $cachedPlugins Cached metadata arrays
     *                                                        (name/version/author/site/type/provides/requires/suggests/class).
     */
    public function cachedGraphIsBootable(array $cachedPlugins): bool
    {
        $hostProfile = $this->hostProfile;
        if ($hostProfile === null) {
            // No readable hostProfile: behave exactly as before (no resolver gate). Inventing a
            // default profile here could block a boot that works today.
            return true;
        }

        try {
            $report = $this->graph->resolve($cachedPlugins, $hostProfile);
        } catch (\Throwable $e) {
            $this->logger->warning(
                '[Plugins] Cached plugin graph could not be re-validated: ' . $e->getMessage()
                . '. Falling back to a full plugin scan; the cache rebuilds after a successful boot.'
            );
            return false;
        }

        if ($report->status === ResolutionStatus::Blocked) {
            $message = $report->firstLearnableLine()
                ?? 'the architecture graph is blocked; the resolver reported no learnable error.';
            $this->logger->warning(
                '[Plugins] Cached plugin graph is blocked — ' . $message
                . ' Falling back to a full plugin scan; the cache rebuilds after a successful boot.'
            );
            return false;
        }

        return true;
    }

    /**
     * Check removal of an active plugin. Keep the recovery path open if evaluation fails.
     *
     * @param list<array<string, mixed>> $plugins
     */
    public function blockingReasonWithout(array $plugins, string $pluginName): ?string
    {
        $hostProfile = $this->hostProfile ?? $this->permissiveHostProfile();

        $remaining = array_values(array_filter(
            $plugins,
            static fn (array $p): bool => ($p['name'] ?? null) !== $pluginName,
        ));

        if (\count($remaining) === \count($plugins)) {
            return null;
        }

        try {
            $report = $this->graph->resolve($remaining, $hostProfile);
        } catch (\Throwable $e) {
            $this->logger->warning(
                '[Plugins] No se pudo comprobar si apagar ' . $pluginName . ' bloquearía el arranque: '
                . $e->getMessage() . '. Se permite el apagado.'
            );

            return null;
        }

        return $this->blockingReason($report);
    }

    /**
     * Refuse a registration if the graph would be blocked or the check cannot complete.
     *
     * @param list<array<string, mixed>> $plugins
     * @param array<string, mixed>       $metadata
     */
    public function blockingReasonWith(array $plugins, string $newPluginClass, array $metadata): ?string
    {
        $hostProfile = $this->hostProfile ?? $this->permissiveHostProfile();
        $plugins[] = $metadata;

        try {
            $report = $this->graph->resolve($plugins, $hostProfile);
        } catch (\Throwable $e) {
            $this->logger->warning(
                '[Plugins] No se pudo comprobar si registrar ' . $newPluginClass . ' bloquearía el arranque: '
                . $e->getMessage() . '. Se niega el registro por precaución.'
            );

            return 'no se pudo comprobar si el grafo cerraría con ' . $newPluginClass
                . ' (' . $e->getMessage() . '), así que no se autoriza el registro.';
        }

        return $this->blockingReason($report);
    }

    private function blockingReason(ResolutionReport $report): ?string
    {
        if ($report->status !== ResolutionStatus::Blocked) {
            return null;
        }

        return $report->firstLearnableLine()
            ?? 'el grafo de arquitectura quedaría bloqueado; el resolver no reportó un error legible.';
    }

    /**
     * The DELIBERATELY PERMISSIVE profile the fresh path resolves against when the root
     * `milpa.json` offers no readable hostProfile — the same default `milpa/runtime`'s Kernel
     * applies: no host-level demands, every legacy path allowed. With it, the gate reduces to
     * exactly what the legacy `ContractResolver::validate()` enforced (plugin `requires` closed,
     * no cycles), so a graph that booted before the swap still boots. The cache-hit gate keeps
     * its "no profile, no gate" contract instead ({@see cachedGraphIsBootable()}); the fresh
     * path cannot skip the resolution — the same resolve is what ORDERS the boot.
     */
    private function permissiveHostProfile(): HostProfile
    {
        return new HostProfile(name: 'host', version: '0.0.0', allowedLegacyContracts: ['*']);
    }
}
