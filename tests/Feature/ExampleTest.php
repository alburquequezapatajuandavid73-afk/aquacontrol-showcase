<?php

it('redirects the public entry to authentication', function () {
    $this->get('/')
        ->assertRedirect(route('login'));
});
