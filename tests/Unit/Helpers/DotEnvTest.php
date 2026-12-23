<?php

/** Copies src to a new folder, puts a .env file next to it, and returns what the framework reads. */
function readDotEnv(string $source, string $dotEnv, array $environment = []): array
{
    $root = sys_get_temp_dir() . '/framework-' . bin2hex(random_bytes(8));
    $project = dirname(__DIR__, 3);
    $files = [];
    foreach (['Helpers/HttpHelper.php', 'Helpers/StringFormatter.php', 'Models/Contract.php'] as $file) {
        $files["$source/$file"] = file_get_contents("$project/src/$file");
    }
    $files[$dotEnv] = "SONAR_URL=https://from-file.invalid\nAPI_USERNAME=file-user\nAPI_PASSWORD=file-password\n";

    try {
        foreach ($files as $path => $contents) {
            @mkdir(dirname("$root/$path"), 0700, true);
            file_put_contents("$root/$path", $contents);
        }

        $process = proc_open(
            [PHP_BINARY, "$project/tests/Support/show-environment.php", "$project/vendor/autoload.php", "$root/$source"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $environment
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);

        return json_decode($output, true) ?? throw new RuntimeException($output . $errors);
    } finally {
        foreach (array_keys($files) as $path) {
            @unlink("$root/$path");
        }
        foreach (["$source/Helpers", "$source/Models"] as $folder) {
            for (; $folder !== '.'; $folder = dirname($folder)) {
                @rmdir("$root/$folder");
            }
        }
        @rmdir($root);
    }
}

dataset('.env locations', [
    'in src' => ['src', 'src/.env'],
    'in the project that installed the framework' => [
        'vendor/sonarsoftwareinc/customer_portal_framework/src',
        '.env',
    ],
]);

it('reads its settings from a .env file', function (string $source, string $dotEnv) {
    expect(readDotEnv($source, $dotEnv))->toBe([
        'https://from-file.invalid/contract_signing/abc',
        'https://from-file.invalid',
        'file-user',
        'file-password',
    ]);
})->with('.env locations');

it('prefers settings that are already in the environment', function (string $source, string $dotEnv) {
    expect(readDotEnv($source, $dotEnv, ['SONAR_URL' => 'https://real.invalid']))->toBe([
        'https://real.invalid/contract_signing/abc',
        'https://real.invalid',
        'file-user',
        'file-password',
    ]);
})->with('.env locations');
