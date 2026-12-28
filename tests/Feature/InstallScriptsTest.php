<?php

use Illuminate\Support\Facades\Process;

/* The shell tests run in a scratch folder with stand-ins for php, composer, npm and git; nothing is downloaded. */
test('the install scripts keep what they say they keep', function (string $script) {
    $run = Process::timeout(110)->run(['bash', base_path($script)]);
    expect($run->output())->not->toContain('FAIL')->and($run->successful())->toBeTrue($run->output().$run->errorOutput());
})->with([
    'install.sh run again' => ['tests/test_install_again.sh'],
    'update.sh' => ['tests/test_update.sh'],
    'uninstall.sh' => ['tests/test_uninstall.sh'],
]);

test('install.sh checks every PHP extension that composer.lock asks for', function () {
    $needed = collect(json_decode(file_get_contents(base_path('composer.lock')), true)['packages'])
        ->flatMap(fn (array $package) => array_keys($package['require'] ?? []))
        ->filter(fn (string $name) => str_starts_with($name, 'ext-'))->map(fn (string $name) => substr($name, 4))->unique()->sort()->values()->all();
    preg_match('/for e in ([a-z0-9_ ]+); do printf/', file_get_contents(base_path('install.sh')), $list);

    expect(array_values(array_diff($needed, explode(' ', $list[1]))))->toBe([]);
    foreach (['gd', 'zip', 'intl', 'mbstring', 'curl', 'xml'] as $package) {
        expect(file_get_contents(base_path('install.sh')))->toContain("php-$package");
    }
});

test('Laravel reads the password that the scripts write', function () {
    $file = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($file, "DB_PASSWORD=\n");
    $script = 'eval "$(sed -n \'/^cleanup_env_tmp()/p; /^set_env()/,/^}/p\' "$1")"; _ENV_TMP=""; set_env "$2" DB_PASSWORD "$3"';
    Process::run(['bash', '-c', $script, '_', base_path('install.sh'), $file, 'a\b"c$d'])->throw();

    expect(Dotenv\Dotenv::parse(file_get_contents($file)))->toBe(['DB_PASSWORD' => 'a\b"c$d']);
    unlink($file);
});

test('nothing in the scripts overwrites the letters that hold the colours', function (string $script) {
    preg_match_all('/(?:^|[;\s])(local\s+)?([BDRGYCZ])=/m', file_get_contents(base_path($script)), $found, PREG_SET_ORDER);
    // once with colour, once empty for a terminal without
    expect(count($found))->toBe(14);
})->with(['install.sh', 'update.sh', 'uninstall.sh']);
