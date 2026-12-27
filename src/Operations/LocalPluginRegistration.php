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

/**
 * Add an existing application plugin to the declaration file after the configured boot checks.
 *
 * @internal
 */
final readonly class LocalPluginRegistration
{
    public function __construct(
        private string $root,
        private ?ActivationSafetyInterface $safety,
        private ?BootWitnessInterface $witness,
    ) {
    }

    /**
     * Agrega un plugin del árbol de esta app a `config/plugins.php`.
     *
     * ── LOS TRES CERROJOS, Y NINGUNO ES DECORATIVO ──────────────────────────────────────────────
     *
     * 1. **Sólo lo que ya existe en el árbol.** Se resuelve la clase contra `src/Plugins/<N>/<N>.php`
     *    y si el archivo no está, no se registra. Un nombre que el modelo invente no llega a la lista.
     * 2. **Nunca `vendor/`.** Un paquete de la red no entra por aquí; para eso está
     *    `capabilities:enable`, que además pasa por el verificador.
     * 3. **La forma del archivo se comprueba antes de escribir.** Si no se reconoce —porque su dueño
     *    lo reescribió— NO se adivina: se devuelve la línea exacta para agregarla a mano. Editar a
     *    ciegas el archivo que decide qué arranca es peor que no editarlo.
     *
     * @return array<string, mixed>
     */
    public function register(string $name): array
    {
        // El nombre corto basta: la convención del andamio es `src/Plugins/<N>/<N>.php` con
        // `App\Plugins\<N>\<N>`. Un FQCN se acepta y se reduce a su última parte.
        $corto = str_contains($name, '\\') ? (string) substr(strrchr($name, '\\') ?: '', 1) : $name;
        if ($corto === '' || preg_match('/^[A-Z][A-Za-z0-9]*$/', $corto) !== 1) {
            return ['ok' => false, 'error' => "«{$name}» does not look like a plugin class name"];
        }

        $archivoClase = $this->root . '/src/Plugins/' . $corto . '/' . $corto . '.php';
        if (!is_file($archivoClase)) {
            return [
                'ok' => false,
                'error' => "{$archivoClase} does not exist: only plugins already in this app's tree are registered",
                'hint' => 'scaffold it first: `make` with what=plugin, plugin=' . $corto,
            ];
        }

        $fqcn = 'App\\Plugins\\' . $corto . '\\' . $corto;
        $lista = $this->root . '/config/plugins.php';
        $contenido = is_file($lista) ? (string) file_get_contents($lista) : '';
        if ($contenido === '') {
            return ['ok' => false, 'error' => "could not read {$lista}"];
        }

        if (str_contains($contenido, $corto . '::class')) {
            // YA ESTABA NO ES UN ERROR, por lo mismo que en `capabilities`: quien pide dos veces
            // recibe que ya está, no que falló — un fallo lo manda a buscar otro camino.
            return ['ok' => true, 'plugin' => $corto, 'hint' => 'already declared — nothing to do'];
        }

        // La forma que se reconoce: un `return [` y un `];` al final. Si el archivo no la tiene, se
        // dice y se entrega la línea, en vez de inventar un lugar donde meterla.
        if (preg_match('/\n\];\s*$/', $contenido) !== 1 || !str_contains($contenido, 'return [')) {
            return [
                'ok' => false,
                'error' => "the shape of {$lista} is not one this recognises, so it is not edited blind",
                'add_by_hand' => ['use ' . $fqcn . ';', '    ' . $corto . '::class,'],
            ];
        }

        $useLine = 'use ' . $fqcn . ';';
        if (preg_match('/^(declare\(strict_types=1\);\n\n)(?=use )/m', $contenido) === 1) {
            $conUse = preg_replace(
                '/^(declare\(strict_types=1\);\n\n)(?=use )/m',
                '$1' . $useLine . "\n",
                $contenido,
                1,
            ) ?? $contenido;
        } else {
            $conUse = preg_replace(
                '/^(declare\(strict_types=1\);\n)/m',
                "$1\n" . $useLine . "\n",
                $contenido,
                1,
            ) ?? $contenido;
        }
        // Si no hubo dónde poner el `use`, el FQCN va completo en la lista: sigue siendo válido y no
        // deja el archivo a medias.
        $entrada = $conUse === $contenido ? '    \\' . $fqcn . '::class,' : '    ' . $corto . '::class,';
        $nuevo = (string) preg_replace('/\n\];\s*$/', "\n" . $entrada . "\n];\n", $conUse, 1);

        if ($nuevo === $conUse) {
            return ['ok' => false, 'error' => "could not write {$lista}", 'add_by_hand' => [$entrada]];
        }

        // EL GRAFO NUNCA SE DEJA ABIERTO POR UNA MUTACIÓN (greenhouse decisions/0178). Registrar trae los
        // `requires` de este plugin: si ninguno de los que el próximo arranque cargaría —más éste— provee
        // una capacidad que pide, el host deja de arrancar. Se juzga ANTES de escribir `config/plugins.php`,
        // para que la incoherencia se atrape en el gate y no en el siguiente boot. El apagado ya lo hacía
        // (blockingReasonWithout); ésta es su mitad faltante, y por eso el agente ya no puede brickear la app.
        $graph = function () use ($fqcn, $corto): ?string {
            $motivo = $this->safety?->blockingReasonWith($fqcn);

            return $motivo === null ? null : "Registering {$corto} would leave this host unable to boot: {$motivo} "
                . 'Install or enable a provider for that capability first. Nothing was changed.';
        };
        $refused = null;
        $written = false;
        $write = static function () use ($graph, $lista, $nuevo, &$refused, &$written): void {
            $refused = $graph();
            if ($refused === null) {
                $written = file_put_contents($lista, $nuevo) !== false;
            }
        };

        // THE HOUSE AS IT WOULD BE BOOTS FIRST (greenhouse decisions/0515) — and BEFORE the graph check, which
        // reads the class's metadata: a class missing an interface method is a compile fatal in whatever process
        // loads it, so reading it here killed this very call (measured in evidence/1049). The copy loads it in a
        // process of its own and says why; the graph check runs only on a class that booted there.
        $boot = $this->witness?->writeIfItBoots(['config/plugins.php' => $nuevo], $write, recovery: false);
        if ($boot === null) {
            $write();
            $boot = ['refused' => null, 'said' => []];
        }
        if ($boot['refused'] !== null) {
            return ['ok' => false, 'error' => $boot['refused'], ...$boot['said']];
        }
        if ($refused !== null) {
            return ['ok' => false, 'error' => $refused];
        }
        if (!$written) {
            return ['ok' => false, 'error' => "could not write {$lista}", 'add_by_hand' => [$entrada]];
        }

        return [
            'ok' => true,
            'plugin' => $corto,
            'declared_in' => 'config/plugins.php',
            ...$boot['said'],
            // QUE HAYA QUEDADO ESCRITO NO ES QUE ARRANQUE, y decirlo es la diferencia entre un
            // resultado y una promesa: el kernel lo bota en la siguiente corrida, no en ésta.
            'hint' => 'it boots from the next command or request — run `plugins.list` to see it',
        ];
    }
}
