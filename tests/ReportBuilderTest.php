<?php

declare(strict_types=1);

use watchkeeperhq\protocol\schema\Edition;
use watchkeeperhq\protocol\schema\Environment;
use watchkeeperhq\protocol\schema\LicenceStatus;
use watchkeeperhq\protocol\schema\PackageType;
use watchkeeperhq\protocol\schema\PluginBuilder;
use watchkeeperhq\protocol\schema\ReportBuilder;
use watchkeeperhq\protocol\schema\ReportValidator;
use watchkeeperhq\protocol\schema\UpdatePackageBuilder;
use watchkeeperhq\protocol\schema\UpdateStatus;

it('builds a report with every field set, which the validator accepts unchanged', function() {
    $plugin = PluginBuilder::for('seomatic')
        ->packageName('nystudio107/craft-seomatic')
        ->version('5.1.25')
        ->enabled(true)
        ->licenceStatus(LicenceStatus::Valid)
        ->build()
    ;
    $package = UpdatePackageBuilder::for(PackageType::Cms, 'craft')
        ->packageName('craftcms/cms')
        ->currentVersion('5.12.4')
        ->latestVersion('5.12.5')
        ->releasesBehind(1)
        ->critical(true)
        ->breaking(false)
        ->abandoned(false)
        ->replacement('craftcms/cms-next')
        ->status(UpdateStatus::Eligible)
        ->build()
    ;

    $report = (new ReportBuilder('2026-12-05T12:00:00Z', '1.0.0', 3600))
        ->craftVersion('5.12.4')
        ->craftEdition(Edition::Pro)
        ->craftEnvironment(Environment::Production)
        ->craftMaintenanceMode(false)
        ->phpVersion('8.3.12')
        ->phpOpcacheEnabled(true)
        ->phpMemoryLimit('512M')
        ->phpMaxExecutionTime(120)
        ->devMode(false)
        ->allowAdminChanges(true)
        ->allowUpdates(false)
        ->securityKeySet(true)
        ->sendPoweredByHeader(false)
        ->updateCheckSucceeded(true)
        ->updatesTotal(1)
        ->criticalUpdateAvailable(true)
        ->migrationsPending(false)
        ->updatePackages([$package])
        ->plugins([$plugin])
        ->queueTotalJobs(3)
        ->queueFailedJobs(1)
        ->deprecationWarnings(7)
        ->pendingProjectConfigChanges(true)
        ->build()
    ;
    $array = $report->toArray();

    expect($array)->toBe([
        'reportVersion' => 1,
        'generatedAt' => '2026-12-05T12:00:00Z',
        'agentVersion' => '1.0.0',
        'pushInterval' => 3600,
        'craft' => ['version' => '5.12.4', 'edition' => 'pro', 'environment' => 'production', 'maintenanceMode' => false],
        'php' => ['version' => '8.3.12', 'opcacheEnabled' => true, 'memoryLimit' => '512M', 'maxExecutionTime' => 120],
        'config' => ['devMode' => false, 'allowAdminChanges' => true, 'allowUpdates' => false, 'securityKeySet' => true, 'sendPoweredByHeader' => false],
        'updates' => [
            'checkSucceeded' => true,
            'total' => 1,
            'criticalAvailable' => true,
            'migrationsPending' => false,
            'packages' => [[
                'type' => 'cms',
                'handle' => 'craft',
                'packageName' => 'craftcms/cms',
                'currentVersion' => '5.12.4',
                'latestVersion' => '5.12.5',
                'releasesBehind' => 1,
                'critical' => true,
                'breaking' => false,
                'abandoned' => false,
                'replacement' => 'craftcms/cms-next',
                'status' => 'eligible',
            ]],
        ],
        'plugins' => [['handle' => 'seomatic', 'packageName' => 'nystudio107/craft-seomatic', 'version' => '5.1.25', 'enabled' => true, 'licenceStatus' => 'valid']],
        'health' => ['queueTotalJobs' => 3, 'queueFailedJobs' => 1, 'deprecationWarnings' => 7, 'pendingProjectConfigChanges' => true],
    ])
        ->and((new ReportValidator())->validate(json_encode($array, JSON_THROW_ON_ERROR), (int) strtotime('2026-12-05T12:00:00Z'))->report->toArray())->toBe($array)
    ;
});

it('leaves every field it is not given unset', function() {
    expect((new ReportBuilder('2026-12-05T12:00:00Z', '1.0.0', 900))->build()->toArray())->toBe([
        'reportVersion' => 1,
        'generatedAt' => '2026-12-05T12:00:00Z',
        'agentVersion' => '1.0.0',
        'pushInterval' => 900,
        'craft' => ['version' => null, 'edition' => null, 'environment' => null, 'maintenanceMode' => null],
        'php' => ['version' => null, 'opcacheEnabled' => null, 'memoryLimit' => null, 'maxExecutionTime' => null],
        'config' => ['devMode' => null, 'allowAdminChanges' => null, 'allowUpdates' => null, 'securityKeySet' => null, 'sendPoweredByHeader' => null],
        'updates' => ['checkSucceeded' => null, 'total' => null, 'criticalAvailable' => null, 'migrationsPending' => null, 'packages' => []],
        'plugins' => [],
        'health' => ['queueTotalJobs' => null, 'queueFailedJobs' => null, 'deprecationWarnings' => null, 'pendingProjectConfigChanges' => null],
    ])
        ->and(PluginBuilder::for('seomatic')->build()->toArray())->toBe(['handle' => 'seomatic', 'packageName' => null, 'version' => null, 'enabled' => null, 'licenceStatus' => null])
        ->and(UpdatePackageBuilder::for(PackageType::Plugin, 'seomatic')->build()->toArray())->toBe([
            'type' => 'plugin',
            'handle' => 'seomatic',
            'packageName' => null,
            'currentVersion' => null,
            'latestVersion' => null,
            'releasesBehind' => null,
            'critical' => null,
            'breaking' => null,
            'abandoned' => null,
            'replacement' => null,
            'status' => null,
        ])
    ;
});
