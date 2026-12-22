<?php

namespace App\Modules\Site;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The local copy of a main site account. Its id there never changes; the name and email may. */
final class Accounts
{
    /**
     * @param  array<string, mixed>  $account
     * @return User|null null when the email belongs to an older account here and the main site has not verified it
     */
    public function sync(array $account): ?User
    {
        return DB::transaction(function () use ($account): ?User {
            $email = Str::lower((string) $account['email']);
            $user = User::query()->where('geckox_id', $account['id'])->first();
            $other = User::query()->where('email', $email)->where('id', '!=', $user->id ?? 0)->first();
            if ($user === null && $other !== null && $other->geckox_id === null) {
                if (! $account['email_verified']) {
                    return null;
                }
                $user = $other;
            } elseif ($other !== null) {
                // The main site gave this email to another account since, so the old copy lets it go.
                $other->forceFill(['email' => 'moved-'.$other->id.'@invalid.invalid', 'email_verified_at' => null])->save();
            }
            $user ??= new User(['locale' => $account['locale'] === 'en' ? 'en' : 'bn', 'digits' => $account['locale'] === 'en' ? 'en' : 'bn']);
            $user->forceFill([
                'geckox_id' => $account['id'], 'name' => mb_substr((string) $account['name'], 0, 250), 'email' => $email, 'phone' => $account['phone'] === null ? null : mb_substr((string) $account['phone'], 0, 20),
                'email_verified_at' => $account['email_verified'] ? $user->email_verified_at ?? now() : null,
                // Nobody signs in here with a password. This one is never shown to anyone.
                'password' => $user->password ?? Str::random(60),
                'admin_role' => $account['admin'] ? 'super_admin' : null,
            ])->save();

            return $user;
        });
    }
}
