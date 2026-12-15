<?php

declare(strict_types=1);

namespace App\Modules\User\Database\Factories;

use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use Override;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<User>
     */
    #[Override]
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, CarbonInterface|string|null>
     *
     * @phpstan-return array<model-property<User>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
            'recovery_codes_regenerated_at' => null,
            'phone' => null,
            'preferred_locale' => PreferredLocale::ENGLISH->value,
            'biography' => null,
            'last_login_at' => null,
            'status' => AccountStatus::Active->value,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that an administrator suspended the account.
     */
    public function suspended(): static
    {
        return $this->state(fn (): array => [
            'status' => AccountStatus::Suspended->value,
        ]);
    }

    /**
     * Indicate that the user started enabling two-factor authentication
     * (a secret and recovery codes exist) but has not confirmed it yet.
     */
    public function twoFactorPending(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt(resolve(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(
                Collection::times(8, fn (): string => RecoveryCode::generate())->all(),
            )),
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Indicate that the user has two-factor authentication enabled and confirmed.
     */
    public function twoFactorConfirmed(): static
    {
        return $this->twoFactorPending()->state(fn (): array => [
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Attach a random seeding profile picture and cover image after creating the user.
     * Opt-in, so tests never copy seeding images unless they ask for them.
     */
    public function withImages(): static
    {
        return $this->afterCreating(function (User $user): void {
            $imagesProfile = glob(app_path(User::TEST_PROFILE_IMAGES_GLOB_PATH), GLOB_BRACE);
            $imagesCover = glob(app_path(User::TEST_COVER_IMAGES_GLOB_PATH), GLOB_BRACE);

            if (\is_array($imagesProfile) && \is_array($imagesCover) && $imagesProfile !== [] && $imagesCover !== []) {
                $randomImageProfile = $imagesProfile[array_rand($imagesProfile)];
                $randomImageCover = $imagesCover[array_rand($imagesCover)];

                $mediaAdder = $user->addMedia($randomImageProfile);
                $mediaCoverAdder = $user->addMedia($randomImageCover);

                if (app()->environment(['local', 'testing'])) {
                    $mediaAdder->preservingOriginal();
                    $mediaCoverAdder->preservingOriginal();
                }

                $mediaAdder->toMediaCollection(UserImageType::PROFILE_PICTURE->value());
                $mediaCoverAdder->toMediaCollection(UserImageType::COVER_IMAGE->value());
            }
        });
    }
}
