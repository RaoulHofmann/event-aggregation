<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SupabaseAuth;
use Illuminate\Console\Command;
use Throwable;

/**
 * Copies EventJunction users into Supabase Auth, keeping their passwords.
 *
 * Laravel stores bcrypt hashes, which Supabase accepts as they are, so
 * people sign in with the same password afterwards. Two-factor secrets
 * cannot be moved: people who used two-factor set it up again.
 */
class ImportUsersToSupabase extends Command
{
    protected $signature = 'eventjunction:import-users-to-supabase
        {--dry-run : List what would be imported without changing anything}';

    protected $description = 'Create Supabase Auth users for EventJunction users that are not linked yet';

    public function handle(SupabaseAuth $supabase): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun && ! $supabase->hasSecretKey()) {
            $this->error('Set SUPABASE_URL and SUPABASE_SECRET_KEY first.');

            return self::FAILURE;
        }

        $counts = ['imported' => 0, 'skipped' => 0, 'failed' => 0];
        $twoFactor = [];

        User::query()->whereNull('supabase_id')->orderBy('id')->each(function (User $user) use ($supabase, $dryRun, &$counts, &$twoFactor) {
            $hash = $user->getRawOriginal('password');
            if (filled($user->two_factor_confirmed_at ?? null)) {
                $twoFactor[] = $user->email;
            }

            if ($dryRun) {
                $this->line(sprintf('Would import #%d %s%s', $user->id, $user->email, $this->isBcrypt($hash) ? '' : ' (no usable password: they will need to reset it)'));
                $counts['imported']++;

                return;
            }

            $attributes = [
                'email' => $user->email,
                // They already confirmed their email with EventJunction, or an admin approved them.
                'email_confirm' => true,
                'user_metadata' => ['name' => $user->name, 'terms_accepted' => true],
            ];
            if ($this->isBcrypt($hash)) {
                $attributes['password_hash'] = $hash;
            }

            try {
                $response = $supabase->createUser($attributes);
            } catch (Throwable $e) {
                $this->error("#{$user->id} {$user->email}: {$e->getMessage()}");
                $counts['failed']++;

                return;
            }

            if ($response->successful() && is_string($response->json('id'))) {
                $user->forceFill(['supabase_id' => $response->json('id')])->save();
                $this->line("Imported #{$user->id} {$user->email}");
                $counts['imported']++;
            } elseif (in_array($response->json('error_code') ?? $response->json('code'), ['email_exists', 'user_already_exists'], true)) {
                // Linked automatically, by email, the first time they sign in.
                $this->warn("Skipped #{$user->id} {$user->email}: already in Supabase. It links when they sign in.");
                $counts['skipped']++;
            } else {
                $this->error("#{$user->id} {$user->email}: Supabase answered {$response->status()} ".($response->json('msg') ?? $response->json('message') ?? ''));
                $counts['failed']++;
            }
        });

        $this->newLine();
        $this->info(sprintf('%s %d, skipped %d, failed %d.', $dryRun ? 'Would import' : 'Imported', ...array_values($counts)));
        if ($twoFactor) {
            $this->warn('These users had two-factor sign-in. Ask them to set it up again under Profile:');
            foreach ($twoFactor as $email) {
                $this->line('  '.$email);
            }
        }

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function isBcrypt(?string $hash): bool
    {
        return is_string($hash) && preg_match('~^\$2[aby]\$\d{2}\$[./A-Za-z0-9]{53}$~D', $hash) === 1;
    }
}
