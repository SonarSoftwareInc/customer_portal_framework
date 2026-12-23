<?php

/*
 * Prints what the framework reads from a .env file. DotEnvTest runs it in a process of its own, with a copy of src.
 *
 * Arguments: the autoloader, and the copy of src to load the framework from.
 */

use SonarSoftware\CustomerPortalFramework\Helpers\HttpHelper;
use SonarSoftware\CustomerPortalFramework\Models\Contract;

[, $autoloader, $source] = $argv;
(require $autoloader)->setPsr4('SonarSoftware\\CustomerPortalFramework\\', $source);

$link = (new Contract(['unique_link_key' => 'abc']))->generateSignatureLink();
new HttpHelper();

echo json_encode([$link, getenv('SONAR_URL'), getenv('API_USERNAME'), getenv('API_PASSWORD')]);
