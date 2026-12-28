<?php

use Illuminate\Support\Facades\Process;

test('install.sh run again keeps the hub, the database and the settings of the install that is there', function () {
    $run = Process::timeout(110)->run(['bash', base_path('tests/test_install_again.sh')]);
    expect($run->output())->not->toContain('FAIL')->and($run->successful())->toBeTrue($run->output().$run->errorOutput());
});
