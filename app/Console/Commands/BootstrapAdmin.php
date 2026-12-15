<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ProvisionTeam;
use App\Services\SupabaseAuth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class BootstrapAdmin extends Command
{
    protected $signature = 'eventjunction:bootstrap-admin';

    protected $description = 'Ensure EventJunction has a platform administrator without resetting an existing account';

    public function handle(ProvisionTeam $provisioner, SupabaseAuth $supabase): int
    {
        $createdRemoteId = null;

        try {
            return DB::transaction(function () use ($provisioner, $supabase, &$createdRemoteId) {
                DB::select("SELECT pg_advisory_xact_lock(hashtext('eventjunction.bootstrap-admin'))");
                $users = User::query()->where('is_platform_admin', true)->where('account_status', User::ACTIVE);
                if ($users->exists()) {
                    $this->info('An active platform administrator already exists.');

                    return self::SUCCESS;
                }

                $email = strtolower(trim((string) config('eventjunction.bootstrap_admin_email')));
                $password = (string) config('eventjunction.bootstrap_admin_password');
                if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || strlen($password) < 16 || strlen($password) > 72 || str_contains($password, "\0")) {
                    $this->error('Set EVENTJUNCTION_ADMIN_EMAIL and a 16–72 byte EVENTJUNCTION_ADMIN_PASSWORD before releasing a fresh database.');

                    return self::FAILURE;
                }
                if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    $this->error('The requested admin email already exists. Bootstrap will not promote or overwrite that account.');

                    return self::FAILURE;
                }

                // Sign-in runs through Supabase Auth, so the administrator is created there,
                // with the password, and linked by ID. The password is not stored in Laravel.
                if (! $supabase->hasSecretKey()) {
                    $this->error('Set SUPABASE_URL and SUPABASE_SECRET_KEY so the administrator can be created in Supabase Auth.');

                    return self::FAILURE;
                }
                $response = $supabase->createUser([
                    'email' => $email,
                    'password' => $password,
                    'email_confirm' => true,
                    'user_metadata' => ['name' => 'Administrator', 'terms_accepted' => true],
                ]);
                $remoteId = null;
                if ($response->successful() && is_string($response->json('id'))) {
                    $remoteId = $createdRemoteId = $response->json('id');
                } elseif (in_array($response->json('error_code') ?? $response->json('code'), ['email_exists', 'user_already_exists'], true)) {
                    $this->warn('This email already has a Supabase sign-in. It links on first sign-in and keeps its Supabase password.');
                } else {
                    $this->error('Supabase could not create the administrator ('.$response->status().').');

                    return self::FAILURE;
                }

                $admin = new User(['name' => 'Administrator', 'email' => $email]);
                $admin->forceFill(['is_platform_admin' => true, 'account_status' => User::ACTIVE, 'supabase_id' => $remoteId])->save();
                $provisioner->create($admin, 'Administration', true);
                $this->info('Platform administrator provisioned.');

                return self::SUCCESS;
            });
        } catch (Throwable) {
            if ($createdRemoteId) {
                // Don't leave a Supabase sign-in without an EventJunction account.
                rescue(fn () => $supabase->deleteUser($createdRemoteId), report: false);
            }
            $this->error('Administrator provisioning failed. Check the database, role permissions and Supabase settings.');

            return self::FAILURE;
        }
    }
}
