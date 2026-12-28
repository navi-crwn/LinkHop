<?php

use Illuminate\Support\Facades\Process;

/* The shell tests run in a scratch folder with stand-ins for php, composer, npm and git; nothing is downloaded. */
test('the install scripts keep what they say they keep', function (string $script) {
    $run = Process::timeout(110)->run(['bash', base_path($script)]);
    expect($run->output())->not->toContain('FAIL')->and($run->successful())->toBeTrue($run->output().$run->errorOutput());
})->with([
    'install.sh run again' => ['tests/test_install_again.sh'],
    'uninstall.sh' => ['tests/test_uninstall.sh'],
]);
