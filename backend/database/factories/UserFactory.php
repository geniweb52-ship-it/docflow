<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public const PASSWORD = 'DocFlow-2026!';

    protected static ?string $passwordHash = null;

    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'username' => Str::lower(Str::ascii($first[0].'.'.$last)).fake()->unique()->numberBetween(1, 9999),
            'name' => "{$first} {$last}",
            'email' => fake()->unique()->safeEmail(),
            'title' => 'Agent',
            'service_id' => fn () => Service::query()->value('id') ?? Service::query()->create(['code' => 'TST', 'name' => 'Test', 'direction' => 'Test'])->id,
            'status' => User::STATUS_ACTIVE,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (User $user) {
            // Hachage calculé une seule fois : Argon2id est volontairement lent
            static::$passwordHash ??= Hash::make(self::PASSWORD);
            $user->forceFill(['password' => static::$passwordHash]);
        });
    }

    public function suspended(): static
    {
        return $this->state(['status' => User::STATUS_SUSPENDED]);
    }

    public function withMfa(string $secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'): static
    {
        return $this->afterMaking(fn (User $u) => $u->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => now()]));
    }
}
