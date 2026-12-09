<?php

declare(strict_types=1);

it('does not start Echo on panel pages when no Pusher key is set', function (): void {
    expect(config('filament.broadcasting.echo'))->toBe([]);

    $this->get(route('filament.app.auth.login'))
        ->assertOk()
        ->assertDontSee('window.EchoFactory', false);
});

it('serves Livewire from the installed package rather than a published copy', function (): void {
    expect(public_path('vendor/livewire/manifest.json'))->not->toBeFile();

    $this->get(route('filament.app.auth.login'))
        ->assertOk()
        ->assertDontSee('/vendor/livewire/livewire', false);
});
