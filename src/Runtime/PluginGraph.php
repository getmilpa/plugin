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
use Milpa\Resolver\Engine\GraphResolver;
use Milpa\Resolver\Ingest\AttributeLoader;
use Milpa\Resolver\Input\ResolutionInput;
use Milpa\Resolver\Manifest\HostProfile;
use Milpa\Resolver\Report\ResolutionReport;
use Milpa\ValueObjects\Capability\CapabilityRequirement;

/**
 * Adapt plugin metadata to the architecture resolver and map the resulting order back to records.
 *
 * @internal
 */
final readonly class PluginGraph
{
    public function __construct(private ?string $hostManifestPath = null)
    {
    }

    /**
     * Resolve the same metadata for inspection, fresh boots and cache revalidation.
     * Every metadata array is rebuilt into a {@see PluginMetadata} record and ingested via
     * {@see AttributeLoader::fromMetadata()}; each plugin's `requires` becomes a capability
     * requirement the graph must close — in BOTH real shapes, a legacy bare FQCN string or a
     * canonical requirement record, via {@see CapabilityRequirement::parse()}.
     *
     * @param array<int, array<string, mixed>>                              $metadataArrays Plugin metadata arrays
     *                                                                                      (name/version/author/site/type/provides/requires/suggests/class).
     * @param list<\Milpa\ValueObjects\Capability\CapabilityProvision>|null $provisions     Preloaded by diagnostics, otherwise read from the host.
     *
     * @throws \Milpa\Resolver\Exceptions\InvalidManifestException A metadata array's name/version
     *                                                             do not form a valid manifest.
     */
    public function resolve(
        array $metadataArrays,
        ?HostProfile $hostProfile = null,
        ?array $provisions = null,
    ): ResolutionReport {
        $loader = new AttributeLoader();
        $manifests = [];
        $requirements = [];
        foreach ($metadataArrays as $record) {
            $metadata = new PluginMetadata(
                version: is_string($record['version'] ?? null) ? $record['version'] : '',
                author: is_string($record['author'] ?? null) ? $record['author'] : '',
                site: is_string($record['site'] ?? null) ? $record['site'] : '',
                name: is_string($record['name'] ?? null) ? $record['name'] : '',
                type: is_string($record['type'] ?? null) ? $record['type'] : '',
                provides: is_array($record['provides'] ?? null) ? array_values($record['provides']) : [],
                requires: is_array($record['requires'] ?? null) ? array_values($record['requires']) : [],
                suggests: is_array($record['suggests'] ?? null) ? array_values($record['suggests']) : [],
            );
            $manifests[] = $loader->fromMetadata($metadata);
            foreach ($metadata->requires as $entry) {
                // parse() dispatches both real shapes — a legacy bare FQCN string
                // (fromInterface, exactly as before) or a canonical requirement record
                // (fromArray). fromMetadata() above already taught the malformed-entry
                // lesson, so $entry is string|array here (the T1-M2 seam: a rich
                // requires record must not raw-TypeError the boot).
                $requirements[] = CapabilityRequirement::parse($entry);
            }
        }

        return (new GraphResolver())->resolve(new ResolutionInput(
            // Even without a host profile, plugins must satisfy each other's requirements.
            hostProfile: $hostProfile ?? new HostProfile(name: 'host', version: '0.0.0', allowedLegacyContracts: ['*']),
            versionManifests: $manifests,
            contractManifests: [],
            // WHAT THE INSTALLED DISTRIBUTIONS PROVIDE, at boot (P17.4).
            //
            // This was `[]`, so the boot graph only ever saw plugins. A host that declared a
            // requirement on a distribution capability —`tool.registry`, say— got MILPA_CAPABILITY_
            // MISSING **even with the package installed**, because nothing ever told the graph the
            // package was there. That made the whole capability→package recommendation unusable in
            // the one place it matters: a host could not declare what it needs from a distribution
            // without breaking its own boot.
            //
            // The vendor root is derived from the host manifest's directory: they are the same app,
            // and asking the caller for a second path is asking two questions with one answer.
            capabilityProvisions: $provisions ?? $this->installedProvisions(),
            capabilityRequirements: $requirements,
        ));
    }

    /**
     * The provisions of the installed distributions, or none when this host has no manifest to
     * locate them from.
     *
     * @return list<\Milpa\ValueObjects\Capability\CapabilityProvision>
     */
    private function installedProvisions(string $cargador = 'Milpa\\Resolver\\Ingest\\InstalledCapabilityLoader'): array
    {
        $manifiesto = $this->hostManifestPath;
        if (!is_string($manifiesto) || $manifiesto === '') {
            return [];
        }

        // La clase puede no estar: este paquete declara `milpa/resolver: ^0.5.2 || ^0.6` y sólo existe
        // en 0.6. Llamarla sin comprobar afirma una versión que el pin no exige — y con 0.5 instalado
        // reventaría en el arranque, que es donde menos se puede.
        if (!class_exists($cargador)) {
            return [];
        }

        return $cargador::fromVendor(\dirname($manifiesto) . '/vendor');
    }

    /**
     * Project the report's `loadOrder[]` — the boot sequence the SAME resolution that gated the
     * graph computed (provides -> requires, ties in scan order) — onto the scanned metadata
     * arrays, so the boot loop and the cache consume the exact arrays they always consumed, now
     * sequenced by the report.
     *
     * Defensive by contract, never silent: both sides derive from the same scanned metadata, so
     * every `loadOrder` name maps to a record — and every record appears in `loadOrder`, because
     * the only entries the resolver ever excludes are dependency-cycle members and a cycle means
     * `blocked`, already thrown at the gate. A mismatch in either direction means the boot would
     * silently skip or drop a plugin, so this throws instead.
     *
     * @param array<int, array<string, mixed>> $plugins Scanned metadata arrays, keyed-by-name unique
     *                                                  (the manager checks for duplicates when scanning).
     *
     * @return array<int, array<string, mixed>> The same arrays, in the report's boot order.
     */
    public function orderFromReport(ResolutionReport $report, array $plugins): array
    {
        $byName = [];
        foreach ($plugins as $plugin) {
            $byName[$plugin['name']] = $plugin;
        }

        $ordered = [];
        foreach ($report->loadOrder as $entry) {
            $name = $entry['name'] ?? null;
            if (!is_string($name) || !isset($byName[$name])) {
                throw new \RuntimeException(sprintf(
                    "The resolver's loadOrder names '%s', but no scanned plugin carries that name — the resolver and the host disagreed about the inputs.",
                    is_string($name) ? $name : get_debug_type($name),
                ));
            }
            $ordered[] = $byName[$name];
        }

        if (count($ordered) !== count($plugins)) {
            throw new \RuntimeException(sprintf(
                "The resolver's loadOrder sequences %d of the %d scanned plugins; a dependency cycle would have blocked the gate, so a plugin was dropped without a diagnosis — the resolver and the host disagreed about the inputs.",
                count($ordered),
                count($plugins),
            ));
        }

        return $ordered;
    }
}
