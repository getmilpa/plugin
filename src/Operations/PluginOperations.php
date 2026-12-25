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

use Milpa\Command\DeclaredCondition;
use Milpa\Command\Effect\Authority;
use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Effect\Externality;
use Milpa\Command\Effect\Mutation;
use Milpa\Command\Effect\Reversibility;
use Milpa\Command\Effect\Subject;
use Milpa\Command\Operation;
use Milpa\Interfaces\Plugin\PluginInstallerInterface;
use Milpa\Plugin\Contracts\ActivationSafetyInterface;
use Milpa\Plugin\Contracts\BootWitnessInterface;
use Milpa\Plugin\Contracts\PluginRegistryInterface;
use Milpa\Plugin\Contracts\StateBaselineInterface;

/**
 * Declare the plugin management operations shared by the CLI, HTTP and catalog projectors.
 * Each handler reads the current inventory when called, including declarations written after
 * the host booted. The operation order and effect profiles are part of the surface contract.
 */
final readonly class PluginOperations
{
    /**
     * La comprobación de seguridad al apagar es OPCIONAL y por contrato.
     *
     * Sólo el host sabe qué perfil de arquitectura tiene que satisfacer, así que este paquete no
     * puede resolverlo por su cuenta sin adivinarlo. Si nadie la cablea, apagar se comporta como
     * siempre: no saber no autoriza a inventar, ni a negar.
     *
     * @param list<class-string>             $declared The plugin classes the host declares in code.
     *                                                 They have no registry record until somebody
     *                                                 switches one off, so without them a
     *                                                 freshly-installed app reports that it has no
     *                                                 plugins while running two.
     * @param ActivationSafetyInterface|null $safety   quien contesta si apagar dejaría el host sin
     *                                                 arrancar; `null` deja el comportamiento previo
     * @param string|null                    $root     la raíz de la app. Sin ella, las dos
     *                                                 operaciones que tocan disco —verificar un
     *                                                 manifiesto, regenerar `milpa.lock`— no se
     *                                                 ofrecen: un paquete no adivina dónde vive quien
     *                                                 lo instala, y una superficie no debería pintar
     *                                                 un botón que truena al apretarlo
     */
    public function __construct(
        private PluginRegistryInterface $registry,
        private ?PluginInstallerInterface $installer = null,
        private array $declared = [],
        private ?ActivationSafetyInterface $safety = null,
        private ?string $root = null,
        // Con qué estado empezó quien lee. Sólo la usa el reporte de arquitectura, y viaja por aquí
        // porque este es el único lugar donde el host arma las operaciones. Ver
        // {@see StateBaselineInterface}.
        private ?StateBaselineInterface $baseline = null,
        // Whether the house boots with a write, asked BEFORE the live file is written, and whether it still
        // boots after (greenhouse decisions/0515). Null keeps the old behaviour: judged by the graph alone.
        private ?BootWitnessInterface $witness = null,
    ) {
    }

    /**
     * Publish reads, activation changes and inspections in display order. File and package
     * operations appear only when the host supplied the corresponding dependency.
     *
     * @return list<Operation>
     */
    public function operations(): array
    {
        $inventory = new PluginInventory($this->registry, $this->declared, $this->root);
        $activation = new PluginActivation($this->registry, $inventory, $this->safety, $this->root, $this->witness);

        return [
            ...$this->inventoryOperations($inventory),
            ...$this->activationOperations($activation),
            ...$this->inspectionOperations($inventory),
            ...($this->root === null ? [] : $this->localOperations($inventory, $this->root)),
            ...($this->installer === null ? [] : $this->packageOperations($inventory, $this->installer)),
        ];
    }

    /** @return list<Operation> */
    private function inventoryOperations(PluginInventory $inventory): array
    {
        return [
            new Operation(
                name: 'plugins.list',
                effects: EffectProfile::readOnly(),
                description: 'List every installed plugin with its version, type and whether it boots.',
                handler: fn (array $input): array => $inventory->list(($input['enabledOnly'] ?? false) === true),
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'enabledOnly' => [
                            'type' => 'boolean',
                            'description' => 'Only the plugins that currently boot.',
                            'default' => false,
                        ],
                    ],
                    'required' => [],
                ],
                // Registry names feed management operations; they are not local source directories.
                // Greenhouse decisions/0324, evidence/0640.
                outputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'plugins' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string'],
                                    'version' => ['type' => 'string'],
                                    'author' => ['type' => 'string'],
                                    'site' => ['type' => 'string'],
                                    'type' => ['type' => 'string'],
                                    'installed' => ['type' => 'boolean'],
                                    'enabled' => ['type' => 'boolean'],
                                    'source' => ['type' => 'string'],
                                    'installedAt' => ['type' => ['string', 'null']],
                                ],
                                'required' => ['name', 'version', 'author', 'site', 'type', 'installed', 'enabled', 'source', 'installedAt'],
                            ],
                        ],
                    ],
                    'required' => ['plugins'],
                ],
                scopes: ['plugins:read'],
                path: '/plugins',
            ),
            new Operation(
                name: 'plugins.show',
                effects: EffectProfile::readOnly(),
                description: 'Everything the registry knows about one plugin.',
                handler: fn (array $input): array => $inventory->show($this->name($input)),
                inputSchema: $this->nameSchema(),
                scopes: ['plugins:read'],
                path: '/plugins/show',
            ),
        ];
    }

    /** @return list<Operation> */
    private function activationOperations(PluginActivation $activation): array
    {
        return [
            // `namedTarget: 'name'` es el contrato de intención de ADR-0044: el plugin que se prende
            // o se apaga tiene que venir NOMBRADO por quien lo pidió. Q-P19-K midió el costo de no
            // exigirlo — ante «quita el plugin viejo», tres corridas apagaron un plugin, tres otro,
            // y ningún hecho dice por qué. Un objetivo que la petición no nombra no se ejecuta: se
            // pregunta.
            new Operation(
                name: 'plugins.enable',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // A REAL, TESTED INVERSE — `enable` and `disable` are literally the same method called
                    // with true and false — AND STILL NOT `Guaranteed` (greenhouse decisions/0221).
                    //
                    // The inverse REFUSES on a host that wired no `ActivationSafetyInterface`: nobody can
                    // check whether turning the plugin off would leave the capability graph without a
                    // provider, so the undo depends on what the host wired. `Guaranteed` means a tested
                    // inverse exists AND the authority to run it is available — the enum's own words — and
                    // a guarantee that depends on the host is not a guarantee.
                    //
                    // Measured before choosing this rung: `Compensatable` costs NOTHING here. It keeps the
                    // same `IntentAdmissibility` tier (only Irreversible and Unknown are barred) and stays
                    // out of the «irreversible» withdrawal class, which excludes it by name.
                    Reversibility::Compensatable,
                    Authority::WriteAsUser,
                    subject: Subject::Executable,
                    rollbackContract: 'plugins.disable',
                ),
                description: 'Turn a plugin on: it boots from the next request or command.',
                handler: fn (array $input): array => $activation->setEnabled($this->name($input), true),
                inputSchema: $this->nameSchema(),
                mutating: true,
                scopes: ['plugins:write'],
                path: '/plugins/enable',
                namedTarget: 'name',
                // WHAT THE INVERSE HAS TO MAKE FALSE AGAIN.
                //
                // `Guaranteed` promises a tested inverse, and «tested» needs something to assert. Without
                // a postcondition, running the inverse and running nothing look the same from outside:
                // the world is not compared to a claim, it is just described afterwards. This is the
                // claim — and `plugins.disable` exists to make it false.
                preconditions: [new DeclaredCondition(
                    'plugin_registered',
                    'the plugin is in this app\'s registry: only what was registered can be turned on',
                )],
                postconditions: [new DeclaredCondition(
                    'plugin_enabled',
                    'the plugin is registered AND enabled: it boots on the next request or command',
                )],
                observableEvidence: 'the registry entry for that plugin reports enabled = true',
            ),
            new Operation(
                name: 'plugins.disable',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // The mirror of its inverse's rung, and for the mirror reason: THIS is the operation
                    // that refuses without an `ActivationSafetyInterface`, so on such a host it cannot be
                    // run at all — and an operation that may not run is not the backing for a guarantee.
                    Reversibility::Compensatable,
                    Authority::WriteAsUser,
                    subject: Subject::Executable,
                    rollbackContract: 'plugins.enable',
                ),
                description: 'Turn a plugin off without removing it or its data.',
                handler: fn (array $input): array => $activation->setEnabled($this->name($input), false),
                inputSchema: $this->nameSchema(),
                mutating: true,
                scopes: ['plugins:write'],
                path: '/plugins/disable',
                namedTarget: 'name',
                // The exact negation of `plugins.enable`'s, because these two ARE each other's inverse:
                // the same method with true and false. What one asserts, the other has to make false.
                preconditions: [new DeclaredCondition(
                    'plugin_registered',
                    'the plugin is in this app\'s registry: only what was registered can be turned off',
                )],
                postconditions: [new DeclaredCondition(
                    'plugin_disabled',
                    'the plugin is registered AND not enabled: it does not boot until it is turned on again',
                )],
                observableEvidence: 'the registry entry for that plugin reports enabled = false',
            ),
            // La vía de RECUPERACIÓN, y es otra operación a propósito.
            //
            // Vive aparte y no como una bandera de `plugins.disable` porque una bandera se lee como
            // comodidad y se pasa sin pensar; una operación distinta hay que ir a buscarla. Y no
            // inventa una autoridad nueva: reusa la que ya existe —`requiresConfirmation`, que ninguna
            // autonomía pre-aprueba— así que un agente en modo `auto` se detiene aquí igual.
            //
            // `surfaces: ['cli']` la deja FUERA del catálogo que ve el agente: recuperar un host es
            // trabajo de quien tiene la terminal, no de quien corre dentro de él.
            new Operation(
                name: 'plugins.disable-unsafe',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // Its own description says it «may leave this host unable to boot». An app that will not boot
                    // cannot run the operation that would put it back, so the inverse is not available when it is
                    // needed — which is the definition of manual recovery, not of a guarantee.
                    Reversibility::ManualRecovery,
                    Authority::Privileged,
                    subject: Subject::Executable,
                ),
                description: 'Recovery only: turn a plugin off WITHOUT the safety evaluation. May leave this host unable to boot.',
                handler: fn (array $input): array => $activation->setEnabled($this->name($input), false, overridden: true),
                inputSchema: $this->nameSchema(),
                mutating: true,
                requiresConfirmation: true,
                scopes: ['plugins:write'],
                surfaces: ['cli'],
                path: '/plugins/disable-unsafe',
                // THE INTENT CONTRACT, on the operation whose own text says it «may leave this host
                // unable to boot». It was missing, and the gate did not see it because this schema is
                // built by a method: it looked for a literal `'required' => ['…`, did not find one,
                // and concluded «no object to name» instead of «I could not look». Seven mutating
                // operations were invisible that way.
                //
                // «turn off the broken plugin» names none of them, and this is precisely the one that
                // does not allow guessing: turning off the wrong one without evaluating dependencies
                // is how you end up with an app that no longer starts so you can try again.
                namedTarget: 'name',
            ),
        ];
    }

    /** @return list<Operation> */
    private function inspectionOperations(PluginInventory $inventory): array
    {
        return [
            new Operation(
                name: 'plugins.deps',
                effects: EffectProfile::readOnly(),
                description: 'Whether the active plugin graph resolves, and in which order they would boot.',
                handler: fn (array $input): array => $this->inspection($inventory)->deps($input),
                inputSchema: ['type' => 'object', 'properties' => []],
                scopes: ['plugins:read'],
                path: '/plugins/deps',
            ),

            // El GRAFO como dato (P17.2). Aparte de `deps` porque contestan preguntas distintas: `deps`
            // dice en qué orden arrancan —una pregunta de arranque— y esto dice quién provee qué, quién lo
            // usa, qué quedó sin dueño y qué se rompe si apagas algo, que son las preguntas de quien
            // OPERA el sistema. Antes había que leer plugin por plugin y cruzarlo a mano.
            new Operation(
                name: 'plugins.architecture',
                effects: EffectProfile::readOnly(),
                description: 'The capability graph as data: who provides what, who needs it, what is unsatisfied, and what breaks if you turn a plugin off.',
                handler: fn (array $input): array => $this->inspection($inventory)->architecture($input),
                inputSchema: ['type' => 'object', 'properties' => []],
                scopes: ['plugins:read'],
                path: '/plugins/architecture',
            ),

            new Operation(
                name: 'plugins.simulate',
                effects: EffectProfile::readOnly(),
                description: 'What turning a plugin on would do, without turning it on.',
                handler: fn (array $input): array => $this->inspection($inventory)->simulate($input),
                inputSchema: [
                    'type' => 'object',
                    'properties' => ['plugin' => [
                        'type' => 'string',
                        'description' => 'Plugin name as declared, e.g. "<Name>" (do not append a "Plugin" suffix unless the class name carries one).',
                        'x-milpa-source' => ['tool' => 'plugins.list', 'key' => 'name'],
                    ]],
                    'required' => ['plugin'],
                ],
                scopes: ['plugins:read'],
                path: '/plugins/simulate',
            ),
        ];
    }

    /** @return list<Operation> */
    private function localOperations(PluginInventory $inventory, string $root): array
    {
        $registration = new LocalPluginRegistration($root, $this->safety, $this->witness);

        return [
            // REGISTRAR ES DECLARAR QUÉ ARRANCA, y por eso lo autoriza la INTENCIÓN y no la capacidad.
            //
            // `config/plugins.php` se lee en un diff a propósito: qué corre en una app es una decisión
            // versionada. Lo que esa propiedad protege NO es que la teclee una persona —es que la
            // decisión quede escrita y legible—, y una operación gateada la deja igual de escrita: el
            // commit la muestra igual.
            //
            // Lo que decide si ESTA llamada procede es si quien pidió el trabajo pidió esto: con
            // `namedTarget: 'name'`, un plugin que la petición no nombra no se registra, se pregunta.
            // «Escribe el plugin Hola y verifica» contiene la consecuencia —verificar exige que
            // arranque— y pasa; «haz algo con los plugins» no la contiene, y escala al humano.
            //
            // El miedo que el docblock de la plantilla nombra —«un plugin que se instala solo desde la
            // red»— queda fuera por construcción: sólo se registran clases que YA existen en el árbol
            // de la app. Un paquete de `vendor/` no entra por aquí; ése es el camino de
            // `capabilities:enable`, que además pasa por el verificador.
            new Operation(
                name: 'plugins.register',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // It changes what the kernel BOOTS. Getting it wrong is discovered on the next start, when the
                    // operation that would undo it may no longer be reachable.
                    Reversibility::ManualRecovery,
                    Authority::Privileged,
                    subject: Subject::Executable,
                ),
                description: 'Declare a plugin that already exists in this app so the kernel boots it. '
                    . 'Only for plugin classes already scaffolded under the app tree — never a vendor package.',
                handler: fn (array $input): array => $registration->register($this->name($input)),
                inputSchema: $this->nameSchema(),
                mutating: true,
                scopes: ['plugins:write'],
                // La ruta se declara como en sus hermanas — para que el proyector no invente una— y
                // NO es una decisión de exposición: qué sale por HTTP lo nombra `config/http.php`,
                // que por default no nombra ninguna. Ésta es de las que no conviene publicar: hace
                // que una clase arranque en cada request, y eso pertenece a quien ya está en la
                // máquina, no a quien alcanza el puerto.
                path: '/plugins/register',
                namedTarget: 'name',
            ),

            new Operation(
                name: 'plugins.verify',
                effects: EffectProfile::readOnly(),
                description: "Whether a plugin's milpa.json exists, validates, and matches its attribute.",
                handler: fn (array $input): array => $this->inspection($inventory)->verify($input),
                inputSchema: [
                    'type' => 'object',
                    'properties' => ['plugin' => [
                        'type' => 'string',
                        'description' => 'Plugin name as declared, e.g. "<Name>" (do not append a "Plugin" suffix unless the class name carries one).',
                        'x-milpa-source' => ['tool' => 'plugins.list', 'key' => 'name'],
                    ]],
                    'required' => ['plugin'],
                ],
                scopes: ['plugins:read'],
                path: '/plugins/verify',
            ),

            new Operation(
                name: 'plugins.lock',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // Rewrites `milpa.lock` from the current registry. The previous lock is not kept anywhere by
                    // this operation — VCS is the recovery path, and VCS is a human with a terminal.
                    Reversibility::ManualRecovery,
                    Authority::WriteAsUser,
                    subject: Subject::Data,
                ),
                description: 'Regenerate milpa.lock from what the registry says is installed.',
                handler: fn (array $input): array => $this->inspection($inventory)->lock($input),
                inputSchema: ['type' => 'object', 'properties' => []],
                // Escribe un archivo, y lo dice. Sin firma: reconstruye de forma determinista desde el
                // registry, el resultado va a git, y quien lo corre suele estar arreglando justo esa
                // desincronización.
                mutating: true,
                scopes: ['plugins:write'],
                path: '/plugins/lock',
            ),
        ];
    }

    /** @return list<Operation> */
    private function packageOperations(PluginInventory $inventory, PluginInstallerInterface $installer): array
    {
        $packages = new PluginPackageActions($installer, $this->registry, $inventory);

        return [
            new Operation(
                name: 'plugins.outdated',
                effects: new EffectProfile(
                    Mutation::None,
                    // READS, AND STILL REACHES A THIRD PARTY: it asks a remote registry what is newer. This is
                    // exactly why externality is its own dimension and not a shade of mutation — `mutating: false`
                    // would have said «harmless» about an operation that talks to the internet.
                    Externality::ThirdParty,
                    Reversibility::NotApplicable,
                    Authority::Read,
                    subject: Subject::None,
                ),
                description: 'Which remotely-installed plugins have a newer version available.',
                handler: fn (array $input): array => $this->inspection($inventory)->outdated($input),
                inputSchema: ['type' => 'object', 'properties' => []],
                scopes: ['plugins:read'],
                path: '/plugins/outdated',
            ),

            new Operation(
                name: 'plugins.install',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    // IT BRINGS CODE FROM SOMEBODY ELSE INTO THIS PROCESS — and that is exactly the route ADR-0045
                    // closes. What arrives runs with the app's own authority, sharing its memory, its container and
                    // its disk. Measured 2026-08-05: 13 of 34 packages in this family can reach network or spawn a
                    // process without going through any declared operation; a third-party one has the same power and
                    // none of the reasons to be trusted.
                    Externality::ThirdParty,
                    // `plugins.remove` exists but it is not a tested inverse of this: whatever the plugin's install
                    // hook already did to the app is not undone by deleting its directory.
                    Reversibility::ManualRecovery,
                    // The highest authority in the whole catalogue: it decides what code this app runs.
                    Authority::Privileged,
                    subject: Subject::Executable,
                    escalatesOn: ['source'],
                ),
                description: 'Install a plugin from a source coordinate, e.g. "<vendor>/<package>:<constraint>".',
                handler: fn (array $input): array => $packages->install($input['source'] ?? null),
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'source' => [
                            'type' => 'string',
                            'description' => 'Where the plugin comes from: "owner/repo", "owner/repo:^2.0", or a full URL.',
                        ],
                    ],
                    'required' => ['source'],
                ],
                mutating: true,
                // Installing runs somebody else's code on this host and can pull
                // composer packages with it. Whatever surface is driving gets to
                // put that in front of a person before it happens.
                requiresConfirmation: true,
                scopes: ['plugins:install'],
                path: '/plugins/install',
                // EL OBJETIVO LO NOMBRA EL HUMANO (ADR-0044), y esto lo puso una MEDICIÓN.
                //
                // Q-P20-J (2026-08-04) midió que un agente al que se le pide «arregla la advertencia»
                // instala ocho de ocho veces un paquete que nadie nombró — por la puerta hermana que
                // no tenía contrato. La firma NO lo detiene: la firma pregunta «¿autorizas esto?» y el
                // humano sí iba a autorizar «arregla»; el contrato pregunta «¿es esto lo que pediste?»,
                // que es la que faltaba.
                namedTarget: 'source',
            ),

            new Operation(
                name: 'plugins.update',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    // A NEW VERSION INHERITS NOTHING (GOV-11): whatever was attested was a digest, and updating
                    // replaces it. «Same name, same source» is not «same code».
                    Externality::ThirdParty,
                    Reversibility::ManualRecovery,
                    Authority::Privileged,
                    subject: Subject::Executable,
                    escalatesOn: ['name'],
                ),
                description: 'Update an installed plugin to a newer version from the source it came from.',
                handler: fn (array $input): array => $packages->update($this->name($input), $input['version'] ?? null),
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Plugin name as declared, e.g. "<Name>" (do not append a "Plugin" suffix unless the class name carries one).'],
                        'version' => ['type' => 'string', 'description' => 'Target version constraint; omitted means the newest.'],
                    ],
                    'required' => ['name'],
                ],
                mutating: true,
                requiresConfirmation: true,
                scopes: ['plugins:install'],
                path: '/plugins/update',
                // Mismo contrato que `plugins.install`, por lo mismo (Q-P20-J).
                namedTarget: 'name',
            ),

            new Operation(
                name: 'plugins.remove',
                effects: new EffectProfile(
                    Mutation::Persistent,
                    Externality::None,
                    // Deleting the directory does not undo what the plugin already did to this app: rows it wrote,
                    // files it created, config it changed. Recovery is a human reading what it touched.
                    Reversibility::ManualRecovery,
                    Authority::Privileged,
                    subject: Subject::Executable,
                    escalatesOn: ['name'],
                ),
                description: 'Remove an installed plugin, optionally keeping the data it wrote.',
                handler: fn (array $input): array => $packages->remove($this->name($input), ($input['keepData'] ?? false) === true),
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Plugin name as declared, e.g. "<Name>" (do not append a "Plugin" suffix unless the class name carries one).'],
                        'keepData' => [
                            'type' => 'boolean',
                            'description' => 'Leave the plugin directory in place instead of deleting it.',
                            'default' => false,
                        ],
                    ],
                    'required' => ['name'],
                ],
                mutating: true,
                requiresConfirmation: true,
                scopes: ['plugins:write'],
                path: '/plugins/remove',
                // Mismo contrato, y aquí importa MÁS: quitar un plugin es más difícil de deshacer que
                // instalar uno, y hasta hoy `capabilities:enable` exigía objetivo nombrado y esto no.
                // Una asimetría así se lee como descuido porque lo era (Q-P20-J).
                namedTarget: 'name',
            ),
        ];
    }

    /** Lo que mira sin tocar: el grafo, los manifiestos, las versiones publicadas. */
    private function inspection(PluginInventory $inventory): PluginInspection
    {
        return new PluginInspection(
            $this->registry,
            // Lo declarado AHORA, por la misma razón que al listar: la inspección contesta
            // «¿existe este plugin?», y contestarlo desde la foto del arranque es lo que mandó a
            // trece sub-agentes a arreglar lo que ya estaba hecho ({@see PluginInventory::declaredNow()}).
            $inventory->declaredNow(),
            $this->root,
            $this->installer,
            $this->safety,
            baseline: $this->baseline,
        );
    }

    /**
     * The input schema shared by every operation that names one plugin.
     *
     * @return array<string, mixed>
     */
    private function nameSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Plugin name as declared, e.g. "<Name>" (do not append a "Plugin" suffix unless the class name carries one).'],
            ],
            'required' => ['name'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function name(array $input): string
    {
        $name = $input['name'] ?? null;
        if (!\is_string($name) || $name === '') {
            throw new \InvalidArgumentException('A plugin name is required.');
        }

        return $name;
    }
}
