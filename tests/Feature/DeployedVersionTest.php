<?php

use App\Support\Deploy\DeployedVersion;

afterEach(function () {
    DeployedVersion::usePath(null);
});

it('toont de gedeployde versie onderaan de aanmeldpagina', function () {
    $file = tempnam(sys_get_temp_dir(), 'wpver');
    file_put_contents($file, "f0a05488e1234567890abcdef1234567890abcde 2026-12-04 07:52\n");
    DeployedVersion::usePath($file);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('wp-deployed-version', false)
        ->assertSee('f0a0548 · 2026-12-04 07:52');

    unlink($file);
});

it('toont geen versie zonder versiebestand', function () {
    DeployedVersion::usePath(sys_get_temp_dir().'/bestaat-niet-'.uniqid().'.txt');

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('wp-deployed-version', false);
});

it('negeert een onleesbaar versiebestand', function () {
    $file = tempnam(sys_get_temp_dir(), 'wpver');
    file_put_contents($file, "<script>alert(1)</script>\n");
    DeployedVersion::usePath($file);

    expect(DeployedVersion::label())->toBeNull();

    unlink($file);
});
