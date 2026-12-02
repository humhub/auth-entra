# Developer

## Tests

The Codeception unit tests run without a Microsoft Entra ID tenant: discovery, token and userinfo requests are replaced in the tests, the issuer and audience validation of `yii2-authclient` still runs.

From the `tests` folder of the module, with a [HumHub test environment](https://docs.humhub.org/docs/develop/testing):

```bash
export HUMHUB_PATH=/path/to/humhub
php $HUMHUB_PATH/protected/vendor/bin/codecept run unit
```

The test configuration (`tests/config/unit.php`) loads the module from the folder containing the module, so it does not have to be linked into `protected/modules`.
