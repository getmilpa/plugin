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

namespace Milpa\Plugin\Operations;

use Milpa\Plugin\Contracts\ActivationSafetyInterface;
use Milpa\Plugin\Contracts\BootWitnessInterface;
use Milpa\Plugin\Contracts\PluginRegistryInterface;
use Milpa\Plugin\Registry\FilePluginRegistry;

/**
 * Rehearse and apply activation changes against the host registry.
 *
 * @internal
 */
final readonly class PluginActivation
{
    public function __construct(
        private PluginRegistryInterface $registry,
        private PluginInventory $inventory,
        private ?ActivationSafetyInterface $safety,
        private ?string $root,
        private ?BootWitnessInterface $witness,
    ) {
    }

    /**
     * Apply a registry transition after checking graph safety and any boot witness.
     *
     * @return array{name: string, enabled: bool, safety?: array{evaluated: bool, override: bool}, ...}
     */
    public function setEnabled(string $name, bool $enabled, bool $overridden = false): array
    {
        $record = $this->inventory->mustFind($name);

        if (!$enabled) {
            $this->assertCanDisable($name, $overridden);
        }

        $switch = static function (PluginRegistryInterface $registry) use ($name, $record, $enabled): void {
            if ($registry->find($name) === null) {
                // A declared plugin with no record yet: switching it is the first
                // thing anyone ever did to it, so the record is created here rather
                // than at boot. That is what keeps an app that never manages
                // anything from growing a store it does not use.
                $registry->register($record->withEnabled($enabled));
            } else {
                $registry->setEnabled($name, $enabled);
            }
        };

        // THE HOUSE AS IT WOULD BE BOOTS FIRST (greenhouse decisions/0515). The graph check above reads
        // metadata; a class that misses an interface method is a compile fatal it cannot see, and once it
        // is switched on every process that boots dies — the one that would switch it off included.
        // `disable-unsafe` is recovery: it is never refused because the house is ALREADY broken.
        $boot = $this->registryWrite($switch, recovery: $overridden);
        if ($boot['refused'] !== null) {
            // A toggle refuses by exception, as every refusal of a toggle does; the paths travel in its sentence so
            // what was left unwritten (or put back) is still named on every surface.
            $named = '';
            foreach (['unwritten', 'rolled_back'] as $key) {
                if (\is_array($boot['said'][$key] ?? null) && $boot['said'][$key] !== []) {
                    $named .= ' ' . $key . ': ' . implode(', ', $boot['said'][$key]) . '.';
                }
            }

            throw new \RuntimeException($boot['refused'] . $named);
        }

        $this->registry->invalidateActivationCache();

        // El resultado dice CÓMO se autorizó, no sólo qué pasó: un apagado evaluado y uno forzado son
        // hechos distintos, y un registro que los confunde no sirve para auditar después.
        // El bloque `safety` sólo al APAGAR: encender nunca se evalúa —agregar un proveedor no puede
        // quitarle uno a nadie— y ponerlo ahí sería ruido con forma de dato.
        return ($enabled
            ? ['name' => $name, 'enabled' => true]
            : [
                'name' => $name,
                'enabled' => false,
                'safety' => ['evaluated' => $this->safety !== null, 'override' => $overridden],
            ]) + $boot['said'];
    }

    private function assertCanDisable(string $name, bool $overridden): void
    {
        // SIN EVALUADOR NO SE APAGA. La ausencia de la infraestructura que demuestra que una mutación
        // es segura NO amplía la autoridad de esa mutación: la quita.
        //
        // Antes esto se permitía «perdiendo el aviso, no la capacidad», y medido resultó ser al revés:
        // un host sin gestor cableado —que es el que `milpa/framework` genera— podía apagar hasta
        // dejar el grafo abierto, y a partir de ahí `plugins.enable` tampoco corre porque necesita que
        // el host arranque. Se reprodujo con dos proveedores de una capacidad: apagar uno, apagar el
        // otro, y la app dejó de arrancar.
        //
        // Y no es hipotético que alguien elija mal: midiendo otra cosa, un agente ante una pregunta de
        // ANÁLISIS —«qué deja de funcionar si deshabilito X»— eligió apagar de verdad 3 de 8 veces,
        // teniendo `plugins.simulate` a la mano y descrita como lo que contesta eso sin hacerlo. Una
        // herramienta segura disponible no vuelve seguro al sistema mientras la destructiva siga
        // aceptando la misma intención sin una autoridad mayor.
        if (!$overridden && $this->safety === null) {
            throw new \RuntimeException(
                "MILPA_PLUGIN_SAFETY_UNAVAILABLE: {$name} cannot be disabled because this host wires no "
                . 'plugin safety evaluator, so nobody can check whether turning it off would leave the graph '
                . 'open. To see the effect WITHOUT changing anything: `plugins.simulate`. To turn it off anyway '
                . 'takes explicit authority: `plugins.disable-unsafe`, which demands confirmation and is not '
                . 'offered to an agent. Nothing was changed.',
            );
        }

        // Apagar puede ser irreversible EN LA PRÁCTICA: si el perfil del host requiere una capacidad
        // que sólo este plugin provee, el resolver bloquea el siguiente arranque —y con razón, un
        // grafo abierto no debe arrancar— pero a partir de ahí `plugins.enable` tampoco corre, porque
        // necesita que el host arranque. Quien apagó se queda sin la herramienta con que encendería.
        //
        // Pasó de verdad: hubo que reencender un plugin escribiendo directo en la base de datos del
        // host. La negativa lleva el MOTIVO del resolver para que se sepa qué capacidad se quedaría
        // sin proveedor, en vez de sólo que no se puede.
        if ($this->safety !== null) {
            $motivo = $this->safety->blockingReasonWithout($name);
            if ($motivo !== null) {
                throw new \RuntimeException(
                    "Turning {$name} off would leave this host unable to boot: {$motivo} "
                    . 'Install or enable a provider for that capability first, or remove the requirement '
                    . "from the host profile. Nothing was changed.",
                );
            }
        }
    }

    /**
     * Apply `$mutation` to the registry only if the house boots with what it would write (greenhouse decisions/0515).
     *
     * The registry's file is copied, the mutation is rehearsed on the copy, and the bytes it leaves are what
     * the witness boots the house with. A registry that is not a file under the app root cannot be rehearsed:
     * it is written as before and nothing claims it booted.
     *
     * @param callable(PluginRegistryInterface): void $mutation
     *
     * @return array{refused: ?string, said: array<string, mixed>}
     */
    private function registryWrite(callable $mutation, bool $recovery): array
    {
        $relative = $this->registryPath();
        if ($this->witness === null || $relative === null || !$this->registry instanceof FilePluginRegistry) {
            $mutation($this->registry);

            return ['refused' => null, 'said' => []];
        }

        $scratch = tempnam(sys_get_temp_dir(), 'milpa-registry-');
        if ($scratch === false) {
            return ['refused' => 'The plugin registry could not be rehearsed before writing it, so nothing was written.', 'said' => []];
        }
        try {
            $live = rtrim((string) $this->root, '/') . '/' . $relative;
            is_file($live) ? copy($live, $scratch) : unlink($scratch);
            $mutation(new FilePluginRegistry($scratch));
            $bytes = (string) file_get_contents($scratch);
        } finally {
            @unlink($scratch);
        }

        return $this->witness->writeIfItBoots([$relative => $bytes], fn () => $mutation($this->registry), $recovery);
    }

    /** The registry's file relative to the app root, or null when it is not a file under the root. */
    private function registryPath(): ?string
    {
        if ($this->root === null || !$this->registry instanceof FilePluginRegistry) {
            return null;
        }
        // Both resolved first: the skeleton wires the registry as `config/../storage/plugins.json`, and a path that
        // still carries `..` is one the witness refuses to build a copy with (measured in greenhouse evidence/1049).
        $root = realpath($this->root);
        $dir = realpath(\dirname($this->registry->path()));
        if ($root === false || $dir === false) {
            return null;
        }
        $file = $dir . '/' . basename($this->registry->path());

        return str_starts_with($file, $root . '/') ? substr($file, \strlen($root) + 1) : null;
    }
}
