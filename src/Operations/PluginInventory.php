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

use Milpa\Attributes\PluginMetadata;
use Milpa\Plugin\Contracts\PluginRecord;
use Milpa\Plugin\Contracts\PluginRegistryInterface;

/**
 * Combine the registry with the declarations visible at the time of each read.
 *
 * @internal
 */
final readonly class PluginInventory
{
    /** @param list<class-string> $declared */
    public function __construct(
        private PluginRegistryInterface $registry,
        private array $declared,
        private ?string $root,
    ) {
    }

    /**
     * Describe the current inventory in registry and declaration order.
     *
     * @return array{plugins: list<array<string, mixed>>}
     */
    public function list(bool $enabledOnly): array
    {
        $records = $this->known();
        if ($enabledOnly) {
            $records = array_filter($records, static fn (PluginRecord $r): bool => $r->enabled);
        }

        return ['plugins' => array_map($this->describe(...), array_values($records))];
    }

    /**
     * Describe one known plugin using the same shape as the list.
     *
     * @return array<string, mixed>
     */
    public function show(string $name): array
    {
        return $this->describe($this->mustFind($name));
    }

    /** Resolve a name against the same live inventory used by list and show. */
    public function mustFind(string $name): PluginRecord
    {
        return $this->known()[$name]
            ?? throw new \RuntimeException("Plugin {$name} is not installed.");
    }

    /**
     * Lo declarado AHORA, no lo que se declaró al arrancar.
     *
     * ── POR QUÉ SE VUELVE A LEER ────────────────────────────────────────────────────────────────
     *
     * `$declared` llega en el constructor, o sea en el arranque. Mientras nada pudiera cambiar esa
     * lista dentro de un proceso, la foto y el estado vigente coincidían siempre y la diferencia era
     * invisible. Desde que existe `plugins.register` dejó de serlo — y el costo quedó medido:
     *
     * De 32 corridas delegadas (Q-P19-W), 13 se dispararon hasta agotar su techo y **12 de esas 13**
     * llamaron `plugins.verify`, que falló catorce veces con «no existe el plugin» **sobre el plugin
     * que el sub-agente acababa de registrar con éxito en el mismo turno**. Un turno del agente es UN
     * proceso: registraba, preguntaba, y el sistema le contestaba que no existía lo que él acababa de
     * crear. El bucle no era del modelo — era la respuesta correcta a una contradicción.
     *
     * Es la misma clase que Q-P20-B midió en el catálogo del agente: una foto traída una vez no
     * redirige conducta; hay que reproyectar. La doctrina ya estaba escrita; faltaba aplicarla aquí.
     *
     * ── LA UNIÓN, Y NO EL REEMPLAZO ─────────────────────────────────────────────────────────────
     *
     * Lo que arrancó sigue contando aunque alguien lo haya borrado del archivo a media corrida:
     * quitarlo de la lista no lo apaga hasta el siguiente arranque, y decir que ya no está mentiría
     * sobre lo que está corriendo AHORA. Se suman las dos, que es lo único honesto mientras una sola
     * respuesta tenga que cubrir dos preguntas —«¿está declarado?» y «¿está corriendo?»—; separarlas
     * es la deuda que el tablero conserva como `plugin-list-is-reprojected`.
     *
     * @return list<class-string>
     */
    public function declaredNow(): array
    {
        if ($this->root === null) {
            return $this->declared;
        }

        $archivo = $this->root . '/config/plugins.php';
        if (!is_file($archivo)) {
            return $this->declared;
        }

        // Un archivo de configuración cuyo único trabajo es devolver un arreglo. Si devuelve otra
        // cosa —porque su dueño le puso algo más— se conserva la foto: no saber leerlo no autoriza a
        // inventar una lista.
        $ahora = @require $archivo;
        if (!\is_array($ahora)) {
            return $this->declared;
        }

        $union = $this->declared;
        foreach ($ahora as $clase) {
            if (\is_string($clase) && !\in_array($clase, $union, true) && class_exists($clase)) {
                $union[] = $clase;
            }
        }

        return $union;
    }

    /**
     * Every plugin this host has, from both places it can have one: the store,
     * plus whatever it declares in code that the store has never heard of.
     *
     * Store records win on conflict — a record only exists because somebody
     * acted on that plugin, and that decision outranks the default.
     *
     * @return array<string, PluginRecord>
     */
    private function known(): array
    {
        $records = [];
        foreach ($this->registry->installed() as $record) {
            $records[$record->name] = $record;
        }

        foreach ($this->declaredNow() as $class) {
            $record = $this->recordFor($class);
            if ($record !== null && !isset($records[$record->name])) {
                $records[$record->name] = $record;
            }
        }

        return $records;
    }

    /**
     * The record a declared class would have: read from its `#[PluginMetadata]`,
     * enabled (declaring it is what turns it on), and sourced as `declared` so a
     * surface can tell it apart from something installed at runtime — one can be
     * removed, the other only by editing code.
     *
     * @param class-string $class
     */
    private function recordFor(string $class): ?PluginRecord
    {
        if (!class_exists($class)) {
            return null;
        }

        $attributes = (new \ReflectionClass($class))->getAttributes(PluginMetadata::class);
        if ($attributes === []) {
            return null;
        }

        $metadata = $attributes[0]->newInstance();

        return new PluginRecord(
            name: $metadata->name,
            version: $metadata->version,
            author: $metadata->author,
            site: $metadata->site,
            type: $metadata->type,
            installed: true,
            enabled: true,
            source: 'declared',
        );
    }

    /**
     * The shape every surface renders — flat, already-serialisable, and
     * deliberately without the composer ledger, which is an implementation
     * detail of how a plugin got here rather than something to show.
     *
     * @return array<string, mixed>
     */
    private function describe(PluginRecord $record): array
    {
        return [
            'name' => $record->name,
            'version' => $record->installedVersion ?? $record->version,
            'author' => $record->author,
            'site' => $record->site,
            'type' => $record->type,
            'installed' => $record->installed,
            'enabled' => $record->enabled,
            'source' => $record->source ?? 'local',
            'installedAt' => $record->installedAt?->format(\DATE_ATOM),
        ];
    }
}
