<?php

namespace App\Sandbox;

use App\Models\User;
use App\Sandbox\Seeders\InitializedSandboxSeeder;
use App\Sandbox\Seeders\PreInitSandboxSeeder;
use InvalidArgumentException;

class SandboxSeederRegistry
{
    /**
     * @return array<int, array{key: string, name: string, description: string}>
     */
    public function options(): array
    {
        return [
            [
                'key' => 'pre_init',
                'name' => __('sandbox.seeds.pre_init.name'),
                'description' => __('sandbox.seeds.pre_init.description'),
            ],
            [
                'key' => 'initialized',
                'name' => __('sandbox.seeds.initialized.name'),
                'description' => __('sandbox.seeds.initialized.description'),
            ],
        ];
    }

    public function has(string $seedType): bool
    {
        return collect($this->options())
            ->contains(fn (array $option): bool => $option['key'] === $seedType);
    }

    public function run(string $seedType, User $user): void
    {
        match ($seedType) {
            'pre_init' => app(PreInitSandboxSeeder::class)->run($user),
            'initialized' => app(InitializedSandboxSeeder::class)->run($user),
            default => throw new InvalidArgumentException('Unknown sandbox seed type.'),
        };
    }
}
