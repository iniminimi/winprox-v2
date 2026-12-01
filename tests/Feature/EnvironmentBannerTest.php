<?php

it('toont de testomgeving-balk en [TEST] in de tabtitel op staging', function () {
    $this->app['env'] = 'staging';

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('wp-env-banner', false)
        ->assertSee(__('common.env_banner.staging'))
        ->assertSee('<title>[TEST] ', false);
});

it('toont geen testomgeving-balk op productie', function () {
    $this->app['env'] = 'production';

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('wp-env-banner', false)
        ->assertDontSee('[TEST]', false);
});
