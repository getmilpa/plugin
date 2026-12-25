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

namespace Milpa\Plugin\Tests\Operations;

use Milpa\DTO\PluginInstallResult;
use Milpa\DTO\PluginRemoveResult;
use Milpa\Interfaces\Plugin\PluginInstallerInterface;
use Milpa\Plugin\Contracts\ActivationSafetyInterface;
use Milpa\Plugin\Contracts\BootWitnessInterface;
use Milpa\Plugin\Contracts\PluginRecord;
use Milpa\Plugin\Contracts\PluginRegistryInterface;
use Milpa\Plugin\Operations\LocalPluginRegistration;
use Milpa\Plugin\Operations\PluginActivation;
use Milpa\Plugin\Operations\PluginInventory;
use Milpa\Plugin\Operations\PluginPackageActions;
use Milpa\Plugin\Registry\InMemoryPluginRegistry;
use Milpa\Plugins\RuntimeInstalled\RuntimeInstalled;
use PHPUnit\Framework\TestCase;

/** Exercise the operation handlers independently of surface metadata and dispatch. */
final class PluginOperationHandlersTest extends TestCase
{
    public function testRegistryChangesOverrideDeclarationsWithoutRebuildingTheInventory(): void
    {
        $registry = new InMemoryPluginRegistry();
        $inventory = new PluginInventory($registry, [RuntimeInstalled::class], null);
        self::assertSame('declared', $inventory->show('RuntimeInstalled')['source']);
        self::assertSame([], $registry->installed());

        $registry->register($inventory->mustFind('RuntimeInstalled')->withEnabled(false));

        self::assertSame([], $inventory->list(true)['plugins']);
        self::assertSame(['RuntimeInstalled'], array_column($inventory->list(false)['plugins'], 'name'));
        self::assertFalse($inventory->show('RuntimeInstalled')['enabled']);
    }

    public function testRecoveryStillHonoursAnAvailableEvaluatorAndDoesNotWriteARefusedRecord(): void
    {
        $registry = new InMemoryPluginRegistry();
        $inventory = new PluginInventory($registry, [RuntimeInstalled::class], null);
        $safety = $this->createMock(ActivationSafetyInterface::class);
        $safety->expects(self::once())->method('blockingReasonWithout')->with('RuntimeInstalled')->willReturn('last provider');
        $activation = new PluginActivation($registry, $inventory, $safety, null, null);

        try {
            $activation->setEnabled('RuntimeInstalled', false, overridden: true);
            self::fail('A blocked graph must refuse the change.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('last provider', $error->getMessage());
        }
        self::assertNull($registry->find('RuntimeInstalled'));
        self::assertTrue($inventory->mustFind('RuntimeInstalled')->enabled);
    }

    public function testFirstChangeCreatesOneRecordAndLaterChangesReuseIt(): void
    {
        $registry = new InMemoryPluginRegistry();
        $inventory = new PluginInventory($registry, [RuntimeInstalled::class], null);
        $activation = new PluginActivation($registry, $inventory, null, null, null);
        $disabled = $activation->setEnabled('RuntimeInstalled', false, overridden: true);
        self::assertSame(['evaluated' => false, 'override' => true], $disabled['safety']);
        self::assertSame([], $registry->enabledNames());
        $activation->setEnabled('RuntimeInstalled', true);
        self::assertSame(['RuntimeInstalled'], $registry->enabledNames());
        self::assertCount(1, $registry->installed());
    }

    public function testLocalRegistrationRehearsesTheProposedFileBeforeWritingIt(): void
    {
        $root = $this->localPluginRoot();
        $file = $root . '/config/plugins.php';

        try {
            $initial = "<?php\nreturn [\n];\n";
            file_put_contents($file, $initial);
            $witness = $this->createMock(BootWitnessInterface::class);
            $witness->expects(self::once())->method('writeIfItBoots')->willReturnCallback(
                static function (array $writes, callable $commit, bool $recovery) use ($file, $initial): array {
                    self::assertFalse($recovery);
                    self::assertSame($initial, file_get_contents($file));
                    self::assertStringContainsString('\\App\\Plugins\\Report\\Report::class', $writes['config/plugins.php']);

                    return ['refused' => 'cannot boot', 'said' => ['unwritten' => ['config/plugins.php']]];
                },
            );
            $registration = new LocalPluginRegistration($root, null, $witness);
            $answer = $registration->register('Report');
            self::assertFalse($answer['ok']);
            self::assertSame(['config/plugins.php'], $answer['unwritten']);
            self::assertSame($initial, file_get_contents($file));
        } finally {
            $this->removeLocalPlugin($root);
        }
    }

    public function testPackageActionsInvalidateTheCacheOncePerSuccessfulMutation(): void
    {
        $record = new PluginRecord('Report', '1.0.0', 'Org', '', 'Service', true, false, 'remote');
        $registry = $this->createMock(PluginRegistryInterface::class);
        $registry->method('installed')->willReturn([$record]);
        $registry->expects(self::exactly(3))->method('invalidateActivationCache');
        $installer = $this->createMock(PluginInstallerInterface::class);
        $installer->expects(self::once())->method('require')->with('org/report')->willReturn(
            new PluginInstallResult(true, 'Report', '1.0.0', 'org/report'),
        );
        $installer->expects(self::once())->method('update')->with('Report', null)->willReturn(
            new PluginInstallResult(true, 'Report', '1.0.0', 'org/report', error: 'current'),
        );
        $installer->expects(self::once())->method('remove')->with('Report', true)->willReturn(
            new PluginRemoveResult(true, 'Report', true),
        );

        $packages = new PluginPackageActions($installer, $registry, new PluginInventory($registry, [], null));
        self::assertFalse($packages->install('org/report')['enabled']);
        self::assertSame('current', $packages->update('Report', '')['note']);
        self::assertTrue($packages->remove('Report', true)['dataKept']);
    }

    public function testAFailedInstallationKeepsTheActivationCache(): void
    {
        $registry = $this->createMock(PluginRegistryInterface::class);
        $registry->expects(self::never())->method('invalidateActivationCache');
        $installer = $this->createStub(PluginInstallerInterface::class);
        $installer->method('require')->willReturn(new PluginInstallResult(false, 'Report', '', '', error: 'offline'));
        $packages = new PluginPackageActions($installer, $registry, new PluginInventory($registry, [], null));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('offline');
        $packages->install('org/report');
    }

    public function testLiveDeclarationsKeepTheBootSetAndOnlyAddLoadableClassesOnce(): void
    {
        $root = sys_get_temp_dir() . '/inventory-' . bin2hex(random_bytes(8));
        $file = $root . '/config/plugins.php';
        mkdir(\dirname($file), 0700, true);
        $inventory = new PluginInventory(new InMemoryPluginRegistry(), [RuntimeInstalled::class], $root);

        try {
            $entries = [false, 'Missing\\Plugin', \stdClass::class, RuntimeInstalled::class, \stdClass::class];
            file_put_contents($file, '<?php return ' . var_export($entries, true) . ';');
            self::assertSame([RuntimeInstalled::class, \stdClass::class], $inventory->declaredNow());
            self::assertSame(['RuntimeInstalled'], array_column($inventory->list(false)['plugins'], 'name'));
            file_put_contents($file, '<?php return false;');
            self::assertSame([RuntimeInstalled::class], $inventory->declaredNow());
        } finally {
            unlink($file);
            rmdir(\dirname($file));
            rmdir($root);
        }
    }

    public function testRegistrationCannotReportSuccessUnlessTheConfigurationWasWritten(): void
    {
        $root = $this->localPluginRoot();
        $file = $root . '/config/plugins.php';

        try {
            $witness = $this->createMock(BootWitnessInterface::class);
            // A witness that returns a positive result without invoking the write callback.
            $witness->expects(self::once())->method('writeIfItBoots')->willReturn(['refused' => null, 'said' => []]);
            $registration = new LocalPluginRegistration($root, null, $witness);

            $missing = $registration->register('Report');
            self::assertFalse($missing['ok']);
            self::assertStringContainsString('could not read', $missing['error']);
            self::assertFileDoesNotExist($file);

            $initial = "<?php\nreturn [\n];\n";
            file_put_contents($file, $initial);
            $unwritten = $registration->register('Report');
            self::assertFalse($unwritten['ok']);
            self::assertStringContainsString('could not write', $unwritten['error']);
            self::assertSame(['    \\App\\Plugins\\Report\\Report::class,'], $unwritten['add_by_hand']);
            self::assertSame($initial, file_get_contents($file));
        } finally {
            $this->removeLocalPlugin($root);
        }
    }

    private function localPluginRoot(): string
    {
        $root = sys_get_temp_dir() . '/registration-' . bin2hex(random_bytes(8));
        mkdir($root . '/config', 0700, true);
        mkdir($root . '/src/Plugins/Report', 0700, true);
        file_put_contents($root . '/src/Plugins/Report/Report.php', "<?php\n");

        return $root;
    }

    private function removeLocalPlugin(string $root): void
    {
        unlink($root . '/src/Plugins/Report/Report.php');
        if (is_file($root . '/config/plugins.php')) {
            unlink($root . '/config/plugins.php');
        }
        foreach (['src/Plugins/Report', 'src/Plugins', 'src', 'config', ''] as $directory) {
            rmdir($root . '/' . $directory);
        }
    }
}
