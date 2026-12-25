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

use Milpa\DTO\PluginInstallResult;
use Milpa\DTO\PluginRemoveResult;
use Milpa\Interfaces\Plugin\PluginInstallerInterface;
use Milpa\Plugin\Contracts\PluginRegistryInterface;

/**
 * Run installer-backed mutations and invalidate the activation cache only after success.
 *
 * @internal
 */
final readonly class PluginPackageActions
{
    public function __construct(
        private PluginInstallerInterface $installer,
        private PluginRegistryInterface $registry,
        private PluginInventory $inventory,
    ) {
    }

    /**
     * Install a source coordinate and report its package and migration effects.
     *
     * @return array<string, mixed>
     */
    public function install(mixed $source): array
    {
        if (!\is_string($source) || $source === '') {
            throw new \InvalidArgumentException('A source is required, e.g. "<vendor>/<package>:<constraint>".');
        }

        $result = $this->installer->require($source);
        $this->afterMutation($result);

        return [
            'name' => $result->pluginName,
            'version' => $result->version,
            'source' => $result->source,
            'composerPackagesInstalled' => $result->composerPackagesInstalled,
            'migrationsExecuted' => $result->migrationsExecuted,
            // A freshly installed plugin does NOT boot until somebody enables
            // it: installing is not consenting to run it.
            'enabled' => false,
        ];
    }

    /**
     * Update a known plugin, preserving the installer’s message when already current.
     *
     * @return array<string, mixed>
     */
    public function update(string $name, mixed $version): array
    {
        $this->inventory->mustFind($name);

        $result = $this->installer->update($name, \is_string($version) && $version !== '' ? $version : null);
        $this->afterMutation($result);

        return [
            'name' => $result->pluginName,
            'version' => $result->version,
            'source' => $result->source,
            // update() reports "already at latest" as a success with a message;
            // it travels rather than being swallowed into a bare true.
            'note' => $result->error,
        ];
    }

    /**
     * Remove an installed package while protecting code declarations.
     *
     * @return array{name: string, removed: bool, dataKept: bool}
     */
    public function remove(string $name, bool $keepData): array
    {
        $record = $this->inventory->mustFind($name);

        if ($record->source === 'declared') {
            throw new \RuntimeException(
                "Plugin {$name} is declared in this app's code. Remove its line from the plugin list; "
                . 'disable it here if what you want is for it to stop running.',
            );
        }

        $result = $this->installer->remove($name, $keepData);
        $this->afterMutation($result);

        return ['name' => $name, 'removed' => true, 'dataKept' => $result->dataKept];
    }

    private function afterMutation(PluginInstallResult|PluginRemoveResult $result): void
    {
        if (!$result->success) {
            throw new \RuntimeException((string) $result->error);
        }

        $this->registry->invalidateActivationCache();
    }
}
