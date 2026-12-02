<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

/*
 * Bootstraps the test runner: chains into the HumHub core test bootstrap so
 * the module's tests share the same Yii application + fixtures pipeline as
 * the core suite. Mirrors the pattern used by humhub/calendar et al.
 */

$testRoot = dirname(__DIR__);

\Codeception\Configuration::append(['test_root' => $testRoot]);
codecept_debug('Module root: ' . $testRoot);

$humhubPath = getenv('HUMHUB_PATH');
if ($humhubPath === false) {
    $moduleConfig = require $testRoot . '/config/test.php';
    if (isset($moduleConfig['humhub_root'])) {
        $humhubPath = $moduleConfig['humhub_root'];
    } else {
        $humhubPath = dirname(__DIR__, 5);
    }
}

\Codeception\Configuration::append(['humhub_root' => $humhubPath]);
codecept_debug('HumHub Root: ' . $humhubPath);

$globalConfig = require $humhubPath . '/protected/humhub/tests/codeception/_loadConfig.php';
require $globalConfig['humhub_root'] . '/protected/humhub/tests/codeception/_bootstrap.php';

/*
 * Register the module's namespace alias. The module is loaded at runtime via a
 * module autoload path, not symlinked under `protected/modules/`, so the test
 * runner never gets a `@humhub/modules/scim` alias and cannot resolve the
 * `humhub\modules\scim\*` classes on its own. `dirname($testRoot)` is the
 * module root regardless of where the module is checked out, so this also
 * holds in CI (where the module does live under the core tree).
 */
Yii::setAlias('@humhub/modules/scim', dirname($testRoot));
