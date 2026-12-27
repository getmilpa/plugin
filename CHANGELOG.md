# Changelog


## [0.20.1](https://github.com/getmilpa/plugin/compare/v0.20.0...v0.20.1) (2026-12-27)


### Bug Fixes

* **register:** avoid blank line between use imports in config/plugins.php ([#73](https://github.com/getmilpa/plugin/issues/73)) ([0b98374](https://github.com/getmilpa/plugin/commit/0b9837487d64fc00bb250a8e98ecc5cbb84cfcb3))

## [0.20.0](https://github.com/getmilpa/plugin/compare/v0.19.3...v0.20.0) (2026-12-27)


### Features

* **isolation:** add out-of-process subprocess extension runner (GOV-12) ([13ce7db](https://github.com/getmilpa/plugin/commit/13ce7db8141963bc40f626bd57ddab30e08b2289))

## [0.19.3](https://github.com/getmilpa/plugin/compare/v0.19.2...v0.19.3) (2026-12-16)


### Bug Fixes

* **plugin:** mark unused PluginScaffolder deprecated in favor of milpa/devtools ([#62](https://github.com/getmilpa/plugin/issues/62)) ([11d65cc](https://github.com/getmilpa/plugin/commit/11d65cc25f7961182a9731b8cf549d15042081e1))

## [0.19.2](https://github.com/getmilpa/plugin/compare/v0.19.1...v0.19.2) (2026-12-11)


### Bug Fixes

* align plugin name schema form with make what=plugin ([#59](https://github.com/getmilpa/plugin/issues/59)) ([11d7c90](https://github.com/getmilpa/plugin/commit/11d7c90160dc49f437bcfd8638c49464f9982b0c))

## [0.19.1](https://github.com/getmilpa/plugin/compare/v0.19.0...v0.19.1) (2026-10-07)


### Bug Fixes

* an example in a contract shows the form of the value, never a name ([#52](https://github.com/getmilpa/plugin/issues/52)) ([8c5cbe4](https://github.com/getmilpa/plugin/commit/8c5cbe4aa25be7a4d8f62d3a0428ccbb25cde6ce))

## [0.19.0](https://github.com/getmilpa/plugin/compare/v0.18.1...v0.19.0) (2026-09-29)


### Features

* **plugins:** a write the house cannot boot with is not written ([#49](https://github.com/getmilpa/plugin/issues/49)) ([f38307c](https://github.com/getmilpa/plugin/commit/f38307cf01af0ae4e9e3a9abbe37f487df6aaf98))

## [0.18.1](https://github.com/getmilpa/plugin/compare/v0.18.0...v0.18.1) (2026-09-29)


### Bug Fixes

* **plugins.register:** answer in English ([#47](https://github.com/getmilpa/plugin/issues/47)) ([425cf11](https://github.com/getmilpa/plugin/commit/425cf11f389b16cb8b47435b6b1d3513d24386e9))

## [0.18.0](https://github.com/getmilpa/plugin/compare/v0.17.0...v0.18.0) (2026-09-12)


### Features

* publish plugin catalogue outputs and management sources ([07ee674](https://github.com/getmilpa/plugin/commit/07ee674f7f84d1407ce81419e8996db7f2b7e57e))

## [0.17.0](https://github.com/getmilpa/plugin/compare/v0.16.0...v0.17.0) (2026-09-08)


### Features

* the manifest names the event holder, so a host reads the events without constructing the manager ([#43](https://github.com/getmilpa/plugin/issues/43)) ([3a3323f](https://github.com/getmilpa/plugin/commit/3a3323f80b63fa63b1e4d4b332e0fae58cc80cb0))

## [0.16.0](https://github.com/getmilpa/plugin/compare/v0.15.1...v0.16.0) (2026-09-08)


### Features

* the plugin runtime declares every lifecycle event it dispatches ([#41](https://github.com/getmilpa/plugin/issues/41)) ([3abcc01](https://github.com/getmilpa/plugin/commit/3abcc01424e044a98a932cd4b162ad7f86485fe2))

## [0.15.1](https://github.com/getmilpa/plugin/compare/v0.15.0...v0.15.1) (2026-09-07)


### Bug Fixes

* a guarantee that depends on the host is not a guarantee ([#39](https://github.com/getmilpa/plugin/issues/39)) ([17aeb4a](https://github.com/getmilpa/plugin/commit/17aeb4a3659c86d90b2d120933bed3f33c16aae7))

## [0.15.0](https://github.com/getmilpa/plugin/compare/v0.14.0...v0.15.0) (2026-09-07)


### Features

* the reversal falsifier — a guarantee is run and undone, not asserted ([#37](https://github.com/getmilpa/plugin/issues/37)) ([4515b2e](https://github.com/getmilpa/plugin/commit/4515b2e6d2580eac69bae1fc4f160016b2325ac9))

## [0.14.0](https://github.com/getmilpa/plugin/compare/v0.13.1...v0.14.0) (2026-09-07)


### Features

* a read says undoing does not apply, and says it in one place ([#35](https://github.com/getmilpa/plugin/issues/35)) ([6e1823d](https://github.com/getmilpa/plugin/commit/6e1823def1278d76eeddbdb7f6f73111a2f42d7d))

## [0.13.1](https://github.com/getmilpa/plugin/compare/v0.13.0...v0.13.1) (2026-08-31)


### Bug Fixes

* **runtime:** a plugin that throws in boot() is skipped, not fatal ([#33](https://github.com/getmilpa/plugin/issues/33)) ([db951ae](https://github.com/getmilpa/plugin/commit/db951ae6ff54e33d2011862a78e06c06c2b2bc62))

## [0.13.0](https://github.com/getmilpa/plugin/compare/v0.12.2...v0.13.0) (2026-08-31)


### Features

* registering a plugin fails closed if it would leave the graph open ([#31](https://github.com/getmilpa/plugin/issues/31)) ([d6ccabe](https://github.com/getmilpa/plugin/commit/d6ccabe5000a71c2ba88b0fbd586ea8bf7338505))

## [0.11.2](https://github.com/getmilpa/plugin/releases/tag/v0.11.2) (2026-08-12)

Accepts `milpa/command ^0.8`, which ships the descent field — an argument that lowers an operation's ceiling, with its reason carried in the declaration.

Widening only: no behaviour changes here. Capping the atom at `^0.7` is what stopped anything downstream from resolving a version that uses it; greenhouse `evidence/0151` measured eight packages holding that cap.

## [0.9.1](https://github.com/getmilpa/plugin/releases/tag/v0.9.1) (2026-08-04)

## [0.9.1](https://github.com/getmilpa/plugin/compare/v0.9.0...v0.9.1) (2026-08-04)


### Bug Fixes

* **deps:** admite milpa/resolver ^0.6, y no llama lo que el pin permite que falte ([01493a3](https://github.com/getmilpa/plugin/commit/01493a3646a2c6f7e23599dccd33e4e23715b17e))

## [0.9.0](https://github.com/getmilpa/plugin/releases/tag/v0.9.0) (2026-08-04)

## [0.9.0](https://github.com/getmilpa/plugin/compare/v0.8.0...v0.9.0) (2026-08-04)


### Features

* **plugins:** plugins.register — declarar un plugin andamiado, con el objeto nombrado por el humano ([eb547b2](https://github.com/getmilpa/plugin/commit/eb547b27e8aa74f26b8c275850d70a3c0979795a))

## [0.8.0](https://github.com/getmilpa/plugin/releases/tag/v0.8.0) (2026-08-02)

## [0.8.0](https://github.com/getmilpa/plugin/compare/v0.7.2...v0.8.0) (2026-08-02)


### Features

* plugins.enable and plugins.disable declare their named target ([c9bff5b](https://github.com/getmilpa/plugin/commit/c9bff5bf82290c74f3fa35d1ff582f3f31e0b4f8))

## [0.7.2](https://github.com/getmilpa/plugin/releases/tag/v0.7.2) (2026-08-01)

## [0.7.2](https://github.com/getmilpa/plugin/compare/v0.7.1...v0.7.2) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/command deja de ser una jaula de un minor ([9454eae](https://github.com/getmilpa/plugin/commit/9454eae00f40a45ddeb21945ef5e66cc2b6990f8))

## [0.7.1](https://github.com/getmilpa/plugin/releases/tag/v0.7.1) (2026-08-01)

## [0.7.1](https://github.com/getmilpa/plugin/compare/v0.7.0...v0.7.1) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/core deja de ser una jaula de un minor ([a1ee7a3](https://github.com/getmilpa/plugin/commit/a1ee7a364b8902b4ee7a3b0147c35f1cbad935c6))

## [0.7.0](https://github.com/getmilpa/plugin/releases/tag/v0.7.0) (2026-08-01)

## [0.7.0](https://github.com/getmilpa/plugin/compare/v0.6.0...v0.7.0) (2026-08-01)


### Features

* la reparacion de seguridad del apagado, y la linea base del reporte ([b0e2c65](https://github.com/getmilpa/plugin/commit/b0e2c65b4261f2566a2b33e5ce831c5da49b0cbc))


### Bug Fixes

* **deps:** el pin de milpa/core deja de ser una jaula de un minor ([f848467](https://github.com/getmilpa/plugin/commit/f848467f6c0cdf2c0eef93c26e108698fa5f4ade))

## [0.6.0](https://github.com/getmilpa/plugin/releases/tag/v0.6.0) (2026-07-31)

## [0.6.0](https://github.com/getmilpa/plugin/compare/v0.5.0...v0.6.0) (2026-07-31)


### Features

* the five operations that INSPECT plugins live here now ([7a27e4a](https://github.com/getmilpa/plugin/commit/7a27e4a82f803024be11f0e5653c8aba08d800da))

## [0.5.0](https://github.com/getmilpa/plugin/releases/tag/v0.5.0) (2026-07-31)

## [0.5.0](https://github.com/getmilpa/plugin/compare/v0.4.0...v0.5.0) (2026-07-31)


### Features

* disabling a plugin can no longer lock a host out of enabling it ([45b9603](https://github.com/getmilpa/plugin/commit/45b96030f41412267792a3551f0a614f6e299411))

## [0.4.0](https://github.com/getmilpa/plugin/releases/tag/v0.4.0) (2026-07-30)

## [0.4.0](https://github.com/getmilpa/plugin/compare/v0.3.0...v0.4.0) (2026-07-30)


### ⚠ BREAKING CHANGES

* the constraint on `milpa/command` moves from ^0.2 to ^0.3, so this package can no longer be installed alongside command 0.2.

### Features

* require milpa/command ^0.3 ([bf18c4e](https://github.com/getmilpa/plugin/commit/bf18c4efa450f19c50012de403f7252448004225))

## [0.3.0](https://github.com/getmilpa/plugin/releases/tag/v0.3.0) (2026-07-27)

## [0.3.0](https://github.com/getmilpa/plugin/compare/v0.2.0...v0.3.0) (2026-07-27)


### Features

* activación declarada en código, conmutada en runtime ([cda9605](https://github.com/getmilpa/plugin/commit/cda9605fd0b54bb44cf8c2a643ba606ffa3b7e66))
* costura PSR-18 en GitHubDownloader (78.5% -&gt; 94.3% de cobertura) ([53b0fcd](https://github.com/getmilpa/plugin/commit/53b0fcdf6e76bf7d07c4d7c52f1abf56a76c8b8c))
* gestión de plugins como operaciones — una definición, siete surfaces ([d9a83df](https://github.com/getmilpa/plugin/commit/d9a83df15a9aedcb3c71e4bbbb10546b08cc3a8a))
* publicar el sistema de plugins completo — el paquete tenía 5 de 24 clases ([39887ce](https://github.com/getmilpa/plugin/commit/39887cef272e8f5e2c6e4dce43e11615f1269caa))

## [0.2.0](https://github.com/getmilpa/plugin/releases/tag/v0.2.0) (2026-07-13)

## [0.2.0](https://github.com/getmilpa/plugin/compare/v0.1.2...v0.2.0) (2026-07-13)


### Features

* generateFromMetadata emits canonical capabilities from rich records — never invents metadata ([242ed42](https://github.com/getmilpa/plugin/commit/242ed42a79587b5624e22e861e3d068495fa380a))

## [0.11.1](https://github.com/getmilpa/plugin/compare/v0.11.0...v0.11.1) (2026-08-11)


### Bug Fixes

* require milpa/command ^0.7, the only range this package can run in ([#20](https://github.com/getmilpa/plugin/issues/20)) ([12d540c](https://github.com/getmilpa/plugin/commit/12d540cba1dabdd1515a0be7d175102869699682))

## [0.11.0](https://github.com/getmilpa/plugin/compare/v0.10.1...v0.11.0) (2026-08-09)


### Features

* **effect:** every plugin operation declares what its change is made of ([c84107c](https://github.com/getmilpa/plugin/commit/c84107c0e384d0def05e9a42df96a505b20ffe05))

## [0.10.1](https://github.com/getmilpa/plugin/compare/v0.10.0...v0.10.1) (2026-08-09)


### Bug Fixes

* **deps:** reach milpa/command ^0.7, where the ceiling grew a fifth dimension ([804d860](https://github.com/getmilpa/plugin/commit/804d860f22f566582d68bf24349c8ff991792e5f))

## [0.10.0](https://github.com/getmilpa/plugin/compare/v0.9.1...v0.10.0) (2026-08-05)


### Features

* **supply:** un claim de paquete no es una clasificación, y las 15 operaciones declaran su efecto ([60dcbf9](https://github.com/getmilpa/plugin/commit/60dcbf9117ca9634b15c5069829da3b473d68a53))

## [0.9.1](https://github.com/getmilpa/plugin/compare/v0.9.0...v0.9.1) (2026-08-04)


### Bug Fixes

* **deps:** admite milpa/resolver ^0.6, y no llama lo que el pin permite que falte ([01493a3](https://github.com/getmilpa/plugin/commit/01493a3646a2c6f7e23599dccd33e4e23715b17e))

## [0.9.0](https://github.com/getmilpa/plugin/compare/v0.8.0...v0.9.0) (2026-08-04)


### Features

* **plugins:** plugins.register — declarar un plugin andamiado, con el objeto nombrado por el humano ([eb547b2](https://github.com/getmilpa/plugin/commit/eb547b27e8aa74f26b8c275850d70a3c0979795a))

## [0.8.0](https://github.com/getmilpa/plugin/compare/v0.7.2...v0.8.0) (2026-08-02)


### Features

* plugins.enable and plugins.disable declare their named target ([c9bff5b](https://github.com/getmilpa/plugin/commit/c9bff5bf82290c74f3fa35d1ff582f3f31e0b4f8))

## [0.7.2](https://github.com/getmilpa/plugin/compare/v0.7.1...v0.7.2) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/command deja de ser una jaula de un minor ([9454eae](https://github.com/getmilpa/plugin/commit/9454eae00f40a45ddeb21945ef5e66cc2b6990f8))

## [0.7.1](https://github.com/getmilpa/plugin/compare/v0.7.0...v0.7.1) (2026-08-01)


### Bug Fixes

* **deps:** el pin de milpa/core deja de ser una jaula de un minor ([a1ee7a3](https://github.com/getmilpa/plugin/commit/a1ee7a364b8902b4ee7a3b0147c35f1cbad935c6))

## [0.7.0](https://github.com/getmilpa/plugin/compare/v0.6.0...v0.7.0) (2026-08-01)


### Features

* la reparacion de seguridad del apagado, y la linea base del reporte ([b0e2c65](https://github.com/getmilpa/plugin/commit/b0e2c65b4261f2566a2b33e5ce831c5da49b0cbc))


### Bug Fixes

* **deps:** el pin de milpa/core deja de ser una jaula de un minor ([f848467](https://github.com/getmilpa/plugin/commit/f848467f6c0cdf2c0eef93c26e108698fa5f4ade))

## [0.6.0](https://github.com/getmilpa/plugin/compare/v0.5.0...v0.6.0) (2026-07-31)


### Features

* the five operations that INSPECT plugins live here now ([7a27e4a](https://github.com/getmilpa/plugin/commit/7a27e4a82f803024be11f0e5653c8aba08d800da))

## [0.5.0](https://github.com/getmilpa/plugin/compare/v0.4.0...v0.5.0) (2026-07-31)


### Features

* disabling a plugin can no longer lock a host out of enabling it ([45b9603](https://github.com/getmilpa/plugin/commit/45b96030f41412267792a3551f0a614f6e299411))

## [0.4.0](https://github.com/getmilpa/plugin/compare/v0.3.0...v0.4.0) (2026-07-30)


### ⚠ BREAKING CHANGES

* the constraint on `milpa/command` moves from ^0.2 to ^0.3, so this package can no longer be installed alongside command 0.2.

### Features

* require milpa/command ^0.3 ([bf18c4e](https://github.com/getmilpa/plugin/commit/bf18c4efa450f19c50012de403f7252448004225))

## [0.3.0](https://github.com/getmilpa/plugin/compare/v0.2.0...v0.3.0) (2026-07-27)


### Features

* activación declarada en código, conmutada en runtime ([cda9605](https://github.com/getmilpa/plugin/commit/cda9605fd0b54bb44cf8c2a643ba606ffa3b7e66))
* costura PSR-18 en GitHubDownloader (78.5% -&gt; 94.3% de cobertura) ([53b0fcd](https://github.com/getmilpa/plugin/commit/53b0fcdf6e76bf7d07c4d7c52f1abf56a76c8b8c))
* gestión de plugins como operaciones — una definición, siete surfaces ([d9a83df](https://github.com/getmilpa/plugin/commit/d9a83df15a9aedcb3c71e4bbbb10546b08cc3a8a))
* publicar el sistema de plugins completo — el paquete tenía 5 de 24 clases ([39887ce](https://github.com/getmilpa/plugin/commit/39887cef272e8f5e2c6e4dce43e11615f1269caa))

## [0.2.0](https://github.com/getmilpa/plugin/compare/v0.1.2...v0.2.0) (2026-07-13)


### Features

* generateFromMetadata emits canonical capabilities from rich records — never invents metadata ([242ed42](https://github.com/getmilpa/plugin/commit/242ed42a79587b5624e22e861e3d068495fa380a))

## [0.1.2](https://github.com/getmilpa/plugin/compare/v0.1.1...v0.1.2) (2026-07-12)


### Bug Fixes

* receive milpa/core 0.6 — pin bump; ContractResolver deprecated in favor of milpa/resolver ([0e811a8](https://github.com/getmilpa/plugin/commit/0e811a8e248c60cf3b761476f357048148f269c9))

## [0.1.1](https://github.com/getmilpa/plugin/compare/v0.1.0...v0.1.1) (2026-07-08)


### Bug Fixes

* require milpa/core ^0.5 ([0e75cb0](https://github.com/getmilpa/plugin/commit/0e75cb01496ef051d399fade7e0ebdb744a9f448))


### Miscellaneous Chores

* release 0.1.0 ([5b35406](https://github.com/getmilpa/plugin/commit/5b354062695a76e77ef6f6ed2aefb431b663ddae))
* release 0.1.1 ([dc64fc1](https://github.com/getmilpa/plugin/commit/dc64fc1fd2904a770266972c5e4b30c2f89feb04))

## 0.1.0 (2026-07-08)


### Features

* milpa/plugin initial public release ([cdb3ffd](https://github.com/getmilpa/plugin/commit/cdb3ffdbd6f56a972ae16c9deae4b1660b5ade2f))


### Miscellaneous Chores

* release 0.1.0 ([43abc03](https://github.com/getmilpa/plugin/commit/43abc03d4c922902c9382878fbff488cc9057524))
